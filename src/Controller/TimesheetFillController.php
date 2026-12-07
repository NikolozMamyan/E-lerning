<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\TimesheetRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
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
        EntityManagerInterface $em,
    ): Response {
        $timesheet = $repository->findOneByToken($token);
        $error = null;

        if ($timesheet !== null && $request->isMethod('POST') && $timesheet->getStatus() === 'pending') {
            if (!$this->isCsrfTokenValid('timesheet_fill', (string) $request->request->get('_token'))) {
                $error = 'The form has expired. Please reload the page and try again.';
            } else {
                $hours = $request->request->all('hours');
                $activities = $request->request->all('activity');
                $comment = trim((string) $request->request->get('comment', ''));
                $entries = [];

                foreach ($timesheet->getDays() as $day) {
                    $key = $day->format('Y-m-d');
                    $rawHours = str_replace(',', '.', trim((string) ($hours[$key] ?? '')));
                    $activity = trim((string) ($activities[$key] ?? ''));

                    if ($rawHours === '' && $activity === '') {
                        continue;
                    }
                    if ($rawHours !== '' && (!is_numeric($rawHours) || (float) $rawHours < 0 || (float) $rawHours > 24)) {
                        $error = sprintf('Hours for %s must be between 0 and 24.', $day->format('d/m/Y'));
                        break;
                    }

                    $entries[] = [
                        'date' => $key,
                        'hours' => round((float) $rawHours, 2),
                        'activity' => mb_substr($activity, 0, 255),
                    ];
                }

                if ($error === null && $entries === []) {
                    $error = 'Please fill in at least one day before submitting.';
                }

                if ($error === null) {
                    $timesheet->submit($entries, $comment !== '' ? mb_substr($comment, 0, 2000) : null);
                    $em->flush();

                    return $this->redirectToRoute('timesheet_fill', ['token' => $token]);
                }
            }
        }

        $response = $this->render('timesheet/fill.html.twig', [
            'timesheet' => $timesheet,
            'token' => $token,
            'error' => $error,
            'old' => $request->isMethod('POST') ? $request->request->all() : [],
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
