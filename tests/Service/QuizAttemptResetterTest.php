<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Course;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Service\MailerService;
use App\Service\QuizAttemptResetter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;

final class QuizAttemptResetterTest extends TestCase
{
    public function testRemovesFailedAttempt(): void
    {
        $attempt = (new QuizAttempt())->setPassed(false);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())
            ->method('remove')
            ->with($attempt);
        $entityManager->expects(self::once())
            ->method('flush');
        $mailerService = $this->createMock(MailerService::class);
        $mailerService->expects(self::never())->method('send');

        $resetter = new QuizAttemptResetter($entityManager, $mailerService, $this->createMock(LoggerInterface::class));

        self::assertFalse($resetter->resetFailedAttempt($attempt));
    }

    public function testSendsEmailOnlyAfterTheAttemptIsReset(): void
    {
        $user = (new User())->setUsername('Alice')->setEmail('alice@example.com');
        $course = (new Course())->setTitle('Compliance');
        $attempt = (new QuizAttempt())->setPassed(false)->setUser($user)->setCourse($course);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($attempt);
        $flushed = false;
        $entityManager->expects(self::once())->method('flush')->willReturnCallback(
            static function () use (&$flushed): void {
                $flushed = true;
            },
        );
        $mailerService = $this->createMock(MailerService::class);
        $mailerService->expects(self::once())->method('send')
            ->with(
                'alice@example.com',
                'Une nouvelle tentative est débloquée pour votre quiz',
                'emails/quiz_attempt_unlocked.html.twig',
                ['user' => $user, 'course' => $course],
            )
            ->willReturnCallback(static function () use (&$flushed): void {
                self::assertTrue($flushed);
            });
        $resetter = new QuizAttemptResetter($entityManager, $mailerService, $this->createMock(LoggerInterface::class));

        self::assertTrue($resetter->resetFailedAttempt($attempt));
    }

    public function testEmailFailureDoesNotPreventReset(): void
    {
        $user = (new User())->setEmail('alice@example.com');
        $course = (new Course())->setTitle('Compliance');
        $attempt = (new QuizAttempt())->setPassed(false)->setUser($user)->setCourse($course);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($attempt);
        $entityManager->expects(self::once())->method('flush');
        $exception = new TransportException('SMTP unavailable');
        $mailerService = $this->createMock(MailerService::class);
        $mailerService->expects(self::once())->method('send')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')
            ->with('Unable to send the quiz attempt unlock email.', [
                'userId' => $user->getId(),
                'courseId' => $course->getId(),
                'exception' => $exception,
            ]);
        $resetter = new QuizAttemptResetter($entityManager, $mailerService, $logger);

        self::assertFalse($resetter->resetFailedAttempt($attempt));
    }

    public function testDoesNotSendEmailWhenResetFails(): void
    {
        $attempt = (new QuizAttempt())
            ->setPassed(false)
            ->setUser((new User())->setEmail('alice@example.com'))
            ->setCourse((new Course())->setTitle('Compliance'));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($attempt);
        $exception = new \RuntimeException('Database unavailable');
        $entityManager->expects(self::once())->method('flush')->willThrowException($exception);
        $mailerService = $this->createMock(MailerService::class);
        $mailerService->expects(self::never())->method('send');
        $resetter = new QuizAttemptResetter($entityManager, $mailerService, $this->createMock(LoggerInterface::class));

        $this->expectExceptionObject($exception);

        $resetter->resetFailedAttempt($attempt);
    }

    public function testRefusesToRemovePassedAttempt(): void
    {
        $attempt = (new QuizAttempt())->setPassed(true);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('flush');
        $mailerService = $this->createMock(MailerService::class);
        $mailerService->expects(self::never())->method('send');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Une tentative réussie ne peut pas être réinitialisée.');

        (new QuizAttemptResetter($entityManager, $mailerService, $this->createMock(LoggerInterface::class)))
            ->resetFailedAttempt($attempt);
    }
}
