<?php

declare(strict_types=1);

namespace App\Tests\Template;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\MailerService;
use App\Service\TimesheetSubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

final class TimesheetSubmissionEmailTest extends KernelTestCase
{
    public function testNotificationContainsTheEmployeeMonthLocalSubmissionTimeAndAdminLink(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $request = Request::create('https://learning.example.test/timesheet/'.str_repeat('a', 64));
        $container->get(RequestStack::class)->push($request);
        $container->get(RouterInterface::class)->getContext()->fromRequest($request);
        $employee = (new TimesheetEmployee())->setFirstName('Alex <Admin>')->setLastName('Example')->setEmail('alex@example.test');
        $timesheet = new TimesheetRequest(
            $employee,
            str_repeat('a', 64),
            new \DateTimeImmutable('2026-12-01'),
            new \DateTimeImmutable('2026-12-31'),
            new \DateTimeImmutable('+14 days'),
        );
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush')->willReturnCallback(static function () use ($timesheet): void {
            (new \ReflectionProperty(TimesheetRequest::class, 'submittedAt'))->setValue(
                $timesheet,
                new \DateTimeImmutable('2026-12-07 23:30:00', new \DateTimeZone('UTC')),
            );
        });
        $captured = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (RawMessage $message) use (&$captured): void {
            $captured = $message;
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $service = new TimesheetSubmissionService(
            $em,
            new LuxembourgPublicHolidayCalendar(),
            new MailerService($mailer, $container->get(Environment::class)),
            $logger,
        );

        $service->submit($timesheet, ['2026-12-01' => 'full'], []);

        self::assertInstanceOf(Email::class, $captured);
        self::assertCount(1, $captured->getTo());
        self::assertSame('pruffin@les-consultants.lu', $captured->getTo()[0]->getAddress());
        self::assertStringContainsString('Alex <Admin> Example', $captured->getSubject());
        self::assertStringContainsString('December 2026', $captured->getSubject());
        $html = $captured->getHtmlBody();
        self::assertStringContainsString('Alex &lt;Admin&gt; Example', $html);
        self::assertStringNotContainsString('<Admin>', $html);
        self::assertStringContainsString('alex@example.test', $html);
        self::assertStringContainsString('December 2026', $html);
        self::assertStringContainsString('08/12/2026 00:30', $html);
        self::assertStringContainsString('Luxembourg time', $html);
        self::assertStringContainsString('href="https://learning.example.test/admin/timesheets"', $html);
        self::assertStringContainsString('View timesheets', $html);
    }
}
