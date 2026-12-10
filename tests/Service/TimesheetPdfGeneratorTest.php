<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Service\TimesheetPdfGenerator;
use App\Service\TimesheetReportBuilder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class TimesheetPdfGeneratorTest extends KernelTestCase
{
    public function testIndividualPdfAndItsTemplateContainTheCalendarLogoAndClientSignatureArea(): void
    {
        self::bootKernel();
        $request = $this->request();
        $builder = self::getContainer()->get(TimesheetReportBuilder::class);
        $html = self::getContainer()->get(Environment::class)->render('pdf/timesheets.html.twig', [
            'title' => 'Timesheet', 'sections' => [['sheet' => $builder->build($request)]],
            'activityLabels' => \App\Service\TimesheetSubmissionService::ACTIVITIES,
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(dirname(__DIR__, 2).'/assets/images/logo.png')),
        ]);

        self::assertStringContainsString('Élodie &lt;Example&gt;', $html);
        self::assertStringContainsString('Half day', $html);
        self::assertStringContainsString('4.00 h', $html);
        self::assertStringContainsString('Client signature:', $html);
        self::assertStringContainsString('class="ts-report-calendar__grid"', $html);
        self::assertStringContainsString('src="data:image/png;base64,', $html);
        self::assertStringNotContainsString('optional', $html);
        $document = self::getContainer()->get(TimesheetPdfGenerator::class)->individual($request);
        self::assertStringStartsWith('%PDF-', $document['content']);
        self::assertMatchesRegularExpression('~/Subtype\s*/Image\b~', $document['content']);
        self::assertSame('timesheet-2026-12-elodie-example-42.pdf', $document['filename']);
    }

    public function testCombinedPdfContainsTheMonthlyRecapAndAllSubmittedTimesheets(): void
    {
        self::bootKernel();
        $request = $this->request();
        $document = self::getContainer()->get(TimesheetPdfGenerator::class)->bundle([$request], new \DateTimeImmutable('2026-12-01'));

        self::assertStringStartsWith('%PDF-', $document['content']);
        self::assertSame('timesheets-2026-12.pdf', $document['filename']);
        self::assertGreaterThanOrEqual(2, preg_match_all('~/Type\s*/Page\b~', $document['content']));
    }

    public function testPendingSheetsCannotBeExported(): void
    {
        self::bootKernel();
        $this->expectException(\DomainException::class);

        self::getContainer()->get(TimesheetPdfGenerator::class)->individual($this->request(false));
    }

    public function testNoSubmittedSheetsProducesNoEmptyReport(): void
    {
        self::bootKernel();
        $this->expectException(\DomainException::class);

        self::getContainer()->get(TimesheetPdfGenerator::class)->bundle([$this->request(false)]);
    }

    private function request(bool $submitted = true): TimesheetRequest
    {
        $employee = (new TimesheetEmployee())->setFirstName('Élodie')->setLastName('<Example>')->setEmail('elodie@example.test');
        $request = new TimesheetRequest($employee, str_repeat('a', 64), new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2030-01-01'));
        (new \ReflectionProperty(TimesheetRequest::class, 'id'))->setValue($request, 42);
        if ($submitted) {
            $request->submit([['date' => '2026-12-01', 'activity' => 'work', 'hours' => 4.0, 'days' => 0.5]], null);
        }

        return $request;
    }
}
