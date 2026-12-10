<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TimesheetRequest;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Environment;

final class TimesheetPdfGenerator
{
    public function __construct(
        private readonly TimesheetReportBuilder $reports,
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%/assets/images/logo.png')] private readonly string $logoPath,
    ) {
    }

    /** @return array{content: string, filename: string} */
    public function individual(TimesheetRequest $request): array
    {
        if (!$request->isSubmitted()) {
            throw new \DomainException('Only submitted timesheets can be downloaded.');
        }
        $name = (new AsciiSlugger())->slug($request->getEmployee()->getFullName())->lower()->toString();

        return [
            'content' => $this->render([['sheet' => $this->reports->build($request)]], 'Timesheet'),
            'filename' => sprintf('timesheet-%s-%s-%d.pdf', $request->getPeriodStart()->format('Y-m'), $name !== '' ? $name : 'employee', $request->getId()),
        ];
    }

    /**
     * @param list<TimesheetRequest> $requests
     * @return array{content: string, filename: string}
     */
    public function bundle(array $requests, ?\DateTimeImmutable $month = null): array
    {
        $months = $this->reports->byMonth($requests);
        if ($months === []) {
            throw new \DomainException('No submitted timesheets are available for this period.');
        }
        $sections = [];
        foreach ($months as $group) {
            $sections[] = ['summary' => $group['summary']];
            foreach ($group['sheets'] as $sheet) {
                $sections[] = ['sheet' => $sheet];
            }
        }

        return [
            'content' => $this->render($sections, 'Timesheets and monthly recap'),
            'filename' => 'timesheets-'.($month?->format('Y-m') ?? 'all-months').'.pdf',
        ];
    }

    private function render(array $sections, string $title): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->twig->render('pdf/timesheets.html.twig', [
            'sections' => $sections,
            'title' => $title,
            'activityLabels' => TimesheetSubmissionService::ACTIVITIES,
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents($this->logoPath)),
        ]), 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return $pdf->output();
    }
}
