<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Repository\TimesheetEmployeeRepository;
use App\Repository\TimesheetRequestRepository;
use App\Service\TimesheetReportBuilder;
use App\Service\TimesheetPdfGenerator;
use App\Service\TimesheetRequestSender;
use App\Service\TimesheetSubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/admin/timesheets', name: 'admin_timesheet_')]
#[IsGranted('ROLE_ADMIN')]
final class TimesheetController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $httpRequest,
        TimesheetEmployeeRepository $employeeRepository,
        TimesheetRequestRepository $requestRepository,
        TimesheetReportBuilder $reports,
    ): Response {
        $month = $this->readMonth($httpRequest);
        $requests = $requestRepository->findLatest(null, $month);
        $stats = ['pending' => 0, 'submitted' => 0, 'expired' => 0, 'hours' => 0.0];
        $details = [];
        $submittedMonths = [];

        foreach ($requests as $request) {
            ++$stats[$request->getStatus()];
            $stats['hours'] += $request->getTotalHours();

            if ($request->isSubmitted()) {
                $submittedMonths[$request->getPeriodStart()->format('Y-m')] = true;
                $details[$request->getId()] = $reports->build($request);
                $details[$request->getId()]['downloadUrl'] = $this->generateUrl('admin_timesheet_download', ['id' => $request->getId()]);
            }
        }

        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Luxembourg'));

        return $this->render('admin/timesheet/index.html.twig', [
            'employees' => $employeeRepository->findAllOrdered(),
            'requests' => $requests,
            'stats' => $stats,
            'details' => $details,
            'defaultMonth' => $today->modify('first day of this month'),
            'linkValidityDays' => TimesheetRequestSender::LINK_VALIDITY_DAYS,
            'activityLabels' => TimesheetSubmissionService::ACTIVITIES,
            'selectedMonth' => $month,
            'availableMonths' => $requestRepository->findAvailableMonths(),
            'submittedMonths' => array_keys($submittedMonths),
        ]);
    }

    #[Route('/requests/{id}/download', name: 'download', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function download(TimesheetRequest $timesheetRequest, TimesheetPdfGenerator $pdf): Response
    {
        if (!$timesheetRequest->isSubmitted()) {
            throw $this->createNotFoundException('Only submitted timesheets can be downloaded.');
        }

        return $this->pdfResponse($pdf->individual($timesheetRequest));
    }

    #[Route('/download', name: 'download_bundle', methods: ['GET'])]
    public function downloadBundle(Request $request, TimesheetRequestRepository $repository, TimesheetPdfGenerator $pdf): Response
    {
        $month = $this->readMonth($request);
        try {
            $document = $pdf->bundle($repository->findLatest(null, $month), $month);
        } catch (\DomainException $exception) {
            throw $this->createNotFoundException($exception->getMessage());
        }

        return $this->pdfResponse($document);
    }

    private function readMonth(Request $request): ?\DateTimeImmutable
    {
        $value = $request->query->getString('month');
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D', $value)) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Select a valid month.');
        }

        return \DateTimeImmutable::createFromFormat('!Y-m', $value);
    }

    /** @param array{content: string, filename: string} $document */
    private function pdfResponse(array $document): Response
    {
        $response = new Response($document['content'], Response::HTTP_OK, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $document['filename']));

        return $response;
    }

    #[Route('/employees', name: 'employee_new', methods: ['POST'])]
    public function createEmployee(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('timesheet_employee', (string) $request->request->get('_token'))) {
            return $this->expired();
        }

        $employee = $this->hydrate(new TimesheetEmployee(), $request);
        if ($this->isValid($employee)) {
            $this->em->persist($employee);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s has been added.', $employee->getFullName()));
        }

        return $this->redirectToRoute('admin_timesheet_index');
    }

    #[Route('/employees/{id}/edit', name: 'employee_edit', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function editEmployee(TimesheetEmployee $employee, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('timesheet_employee', (string) $request->request->get('_token'))) {
            return $this->expired();
        }

        $this->hydrate($employee, $request);
        if ($this->isValid($employee)) {
            $this->em->flush();
            $this->addFlash('success', sprintf('%s has been updated.', $employee->getFullName()));
        } else {
            $this->em->refresh($employee);
        }

        return $this->redirectToRoute('admin_timesheet_index');
    }

    #[Route('/employees/{id}/delete', name: 'employee_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteEmployee(TimesheetEmployee $employee, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('timesheet_employee_delete_' . $employee->getId(), (string) $request->request->get('_token'))) {
            return $this->expired();
        }

        $name = $employee->getFullName();
        $this->em->remove($employee);
        $this->em->flush();
        $this->addFlash('success', sprintf('%s and their timesheets have been deleted.', $name));

        return $this->redirectToRoute('admin_timesheet_index');
    }

    #[Route('/send', name: 'send', methods: ['POST'])]
    public function send(
        Request $request,
        TimesheetEmployeeRepository $employeeRepository,
        TimesheetRequestSender $sender,
    ): Response {
        if (!$this->isCsrfTokenValid('timesheet_send', (string) $request->request->get('_token'))) {
            return $this->expired();
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $request->request->all('employee_ids')),
            static fn (int $id): bool => $id > 0
        )));
        $monthValue = (string) $request->request->get('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $monthValue)
            ? \DateTimeImmutable::createFromFormat('!Y-m', $monthValue)
            : false;
        $message = trim((string) $request->request->get('message', ''));

        $error = match (true) {
            $ids === [] => 'Select at least one employee.',
            !$month => 'Select a valid month.',
            mb_strlen($message) > 5000 => 'The message must not exceed 5,000 characters.',
            default => null,
        };

        if ($error !== null) {
            $this->addFlash('error', $error);

            return $this->redirectToRoute('admin_timesheet_index');
        }

        $employees = $employeeRepository->findBy(['id' => $ids]);
        $result = $sender->send($employees, $month, $message !== '' ? $message : null);

        if ($result['sent'] > 0) {
            $this->addFlash('success', sprintf('%d timesheet request(s) sent.', $result['sent']));
        }
        if ($result['failed'] > 0) {
            $this->addFlash('error', sprintf('%d request(s) could not be sent. Check the email server configuration and application logs.', $result['failed']));
        }

        return $this->redirectToRoute('admin_timesheet_index');
    }

    #[Route('/requests/{id}/delete', name: 'request_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteRequest(TimesheetRequest $timesheetRequest, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('timesheet_request_delete_' . $timesheetRequest->getId(), (string) $request->request->get('_token'))) {
            return $this->expired();
        }

        $this->em->remove($timesheetRequest);
        $this->em->flush();
        $this->addFlash('success', 'The timesheet has been deleted.');

        return $this->redirectToRoute('admin_timesheet_index');
    }

    private function hydrate(TimesheetEmployee $employee, Request $request): TimesheetEmployee
    {
        return $employee
            ->setFirstName((string) $request->request->get('first_name', ''))
            ->setLastName((string) $request->request->get('last_name', ''))
            ->setEmail((string) $request->request->get('email', ''))
            ->setPosition((string) $request->request->get('position', ''));
    }

    private function isValid(TimesheetEmployee $employee): bool
    {
        $violations = $this->validator->validate($employee);
        foreach ($violations as $violation) {
            $this->addFlash('error', (string) $violation->getMessage());
        }

        return count($violations) === 0;
    }

    private function expired(): Response
    {
        $this->addFlash('error', 'The form has expired. Please try again.');

        return $this->redirectToRoute('admin_timesheet_index');
    }
}
