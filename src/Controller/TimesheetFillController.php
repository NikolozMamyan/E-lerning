<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\TimesheetRequestRepository;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\TimesheetSubmissionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public page reached from the personal link sent by email: no login required.
 */
final class TimesheetFillController extends AbstractController
{
    #[Route('/timesheet/{token}', name: 'timesheet_fill', methods: ['GET', 'POST'], requirements: ['token' => '[a-f0-9]{64}'])]
    public function fill(
        string $token,
        Request $request,
        TimesheetRequestRepository $repository,
        TimesheetSubmissionService $submissionService,
        LuxembourgPublicHolidayCalendar $holidayCalendar,
    ): Response {
        $timesheet = $repository->findOneByToken($token);
        $error = null;

        if ($timesheet !== null && $request->isMethod('POST') && $timesheet->getStatus() === 'pending') {
            if (!$this->isCsrfTokenValid('timesheet_fill', (string) $request->request->get('_token'))) {
                $error = 'The form has expired. Please reload the page and try again.';
            } else {
                try {
                    $submissionService->submit($timesheet, $request->request->all('duration'), $request->request->all('activity'));
                    return $this->redirectToRoute('timesheet_fill', ['token' => $token]);
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }

        $response = $this->render('timesheet/fill.html.twig', [
            'timesheet' => $timesheet,
            'token' => $token,
            'error' => $error,
            'old' => $request->isMethod('POST') ? $request->request->all() : [],
            'activities' => TimesheetSubmissionService::ACTIVITIES,
            'durations' => TimesheetSubmissionService::DURATIONS,
            'holidays' => $timesheet ? $holidayCalendar->forPeriod($timesheet->getPeriodStart(), $timesheet->getPeriodEnd()) : [],
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        if ($timesheet === null) {
            $response->setStatusCode(Response::HTTP_NOT_FOUND);
        }

        return $response;
    }
}
