<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\TimesheetController;
use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\TimesheetPdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TimesheetDownloadTest extends WebTestCase
{
    public function testAnonymousVisitorsCannotDownloadAnyReport(): void
    {
        $client = self::createClient();
        foreach (['/admin/timesheets/download', '/admin/timesheets/download?month=2026-12', '/admin/timesheets/requests/42/download'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/login');
        }
    }

    public function testEmployeeCannotAccessAdminExports(): void
    {
        $client = self::createClient();
        $this->authenticate($client, 'ROLE_EMPLOYEE');
        $client->request('GET', '/admin/timesheets/download');

        self::assertResponseStatusCodeSame(403);
    }

    /** @dataProvider invalidMonths */
    public function testMalformedMonthFiltersAreRejectedBeforeQueryingTimesheets(string $url): void
    {
        $client = self::createClient();
        $this->authenticate($client, 'ROLE_ADMIN');
        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(400);
    }

    public static function invalidMonths(): array
    {
        return [
            'invalid month number' => ['/admin/timesheets?month=2026-13'],
            'invalid export value' => ['/admin/timesheets/download?month=December'],
            'array instead of month' => ['/admin/timesheets/download?month[]=2026-12'],
        ];
    }

    public function testSubmittedSheetDownloadHasPrivateAttachmentHeadersWithoutDatabaseWrites(): void
    {
        self::bootKernel();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $em->expects(self::never())->method('persist');
        $controller = new TimesheetController($em, $this->createMock(ValidatorInterface::class));
        $response = $controller->download($this->request(true), self::getContainer()->get(TimesheetPdfGenerator::class));

        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function testPendingSheetsReturnNotFoundInsteadOfAPdf(): void
    {
        self::bootKernel();
        $controller = new TimesheetController($this->createMock(EntityManagerInterface::class), $this->createMock(ValidatorInterface::class));
        $this->expectException(NotFoundHttpException::class);

        $controller->download($this->request(false), self::getContainer()->get(TimesheetPdfGenerator::class));
    }

    private function authenticate($client, string $role): void
    {
        $user = (new User())->setUsername('Test user')->setEmail('user@example.test')->setRoles([$role]);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 100000);
        $users = $this->createMock(UserRepository::class);
        $users->method('find')->willReturn($user);
        $users->method('findOneBy')->willReturn($user);
        self::getContainer()->set(UserRepository::class, $users);
        $client->loginUser($user);
    }

    private function request(bool $submitted): TimesheetRequest
    {
        $employee = (new TimesheetEmployee())->setFirstName('Alex')->setLastName('Example')->setEmail('alex@example.test');
        $request = new TimesheetRequest($employee, str_repeat('a', 64), new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2030-01-01'));
        (new \ReflectionProperty(TimesheetRequest::class, 'id'))->setValue($request, 42);
        if ($submitted) $request->submit([['date' => '2026-12-01', 'activity' => 'work', 'hours' => 8.0, 'days' => 1.0]], null);

        return $request;
    }
}
