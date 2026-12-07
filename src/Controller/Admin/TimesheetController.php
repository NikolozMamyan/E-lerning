<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Repository\TimesheetEmployeeRepository;
use App\Repository\TimesheetRequestRepository;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\TimesheetRequestSender;
use App\Service\TimesheetSubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
        TimesheetEmployeeRepository $employeeRepository,
        TimesheetRequestRepository $requestRepository,
        LuxembourgPublicHolidayCalendar $holidayCalendar,
    ): Response {
        $requests = $requestRepository->findLatest();
        $stats = ['pending' => 0, 'submitted' => 0, 'expired' => 0, 'hours' => 0.0];
        $details = [];

        foreach ($requests as $request) {
            ++$stats[$request->getStatus()];
            $stats['hours'] += $request->getTotalHours();

            if ($request->isSubmitted()) {
                $details[$request->getId()] = [
                    'name' => $request->getEmployee()->getFullName(),
                    'initials' => $request->getEmployee()->getInitials(),
                    'start' => $request->getPeriodStart()->format('Y-m-d'),
                    'end' => $request->getPeriodEnd()->format('Y-m-d'),
                    'submittedAt' => $request->getSubmittedAt()?->format('d/m/Y H:i'),
                    'total' => $request->getTotalHours(),
                    'entries' => $request->getEntries(),
                    'comment' => $request->getComment(),
                    'holidays' => $holidayCalendar->forPeriod($request->getPeriodStart(), $request->getPeriodEnd()),
                ];
            }
        }

        $today = new \DateTimeImmutable('today');

        return $this->render('admin/timesheet/index.html.twig', [
            'employees' => $employeeRepository->findAllOrdered(),
            'requests' => $requests,
            'stats' => $stats,
            'details' => (object) $details,
            'defaultMonth' => $today->modify('first day of this month'),
            'linkValidityDays' => TimesheetRequestSender::LINK_VALIDITY_DAYS,
            'activityLabels' => TimesheetSubmissionService::ACTIVITIES,
        ]);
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
