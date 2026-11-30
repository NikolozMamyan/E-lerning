<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\QuizAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class QuizAttemptResetter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerService $mailerService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return bool Indique si l'e-mail de déblocage a été envoyé. */
    public function resetFailedAttempt(QuizAttempt $attempt): bool
    {
        if ($attempt->isPassed()) {
            throw new \DomainException('Une tentative réussie ne peut pas être réinitialisée.');
        }

        $user = $attempt->getUser();
        $course = $attempt->getCourse();

        $this->entityManager->remove($attempt);
        $this->entityManager->flush();

        if ($user === null || $course === null || !$user->getEmail()) {
            return false;
        }

        try {
            $this->mailerService->send(
                $user->getEmail(),
                'Une nouvelle tentative est débloquée pour votre quiz',
                'emails/quiz_attempt_unlocked.html.twig',
                ['user' => $user, 'course' => $course],
            );

            return true;
        } catch (\Throwable $exception) {
            $this->logger->error('Unable to send the quiz attempt unlock email.', [
                'userId' => $user->getId(),
                'courseId' => $course->getId(),
                'exception' => $exception,
            ]);

            return false;
        }
    }
}
