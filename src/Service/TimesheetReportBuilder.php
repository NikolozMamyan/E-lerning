<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TimesheetRequest;

final class TimesheetReportBuilder
{
    public function __construct(private readonly LuxembourgPublicHolidayCalendar $holidayCalendar)
    {
    }

    public function build(TimesheetRequest $request): array
    {
        $entries = $request->getEntries();
        usort($entries, static fn (array $left, array $right): int => strcmp($left['date'], $right['date']));
        $worked = $leave = $sick = 0.0;
        foreach ($entries as $entry) {
            $days = $entry['days'] ?? 1.0;
            if ($entry['hours'] > 0) {
                $worked += $days;
            } elseif (($entry['activity'] ?? '') === 'leave') {
                $leave += $days;
            } elseif (($entry['activity'] ?? '') === 'sick') {
                $sick += $days;
            }
        }
        $holidays = $this->holidayCalendar->forPeriod($request->getPeriodStart(), $request->getPeriodEnd());
        $entriesByDate = array_column($entries, null, 'date');
        $calendar = array_fill(0, (int) $request->getPeriodStart()->format('N') - 1, null);
        foreach ($request->getDays() as $day) {
            $date = $day->format('Y-m-d');
            $calendar[] = [
                'date' => $date,
                'weekend' => (int) $day->format('N') >= 6,
                'holiday' => $holidays[$date] ?? null,
                'entry' => $entriesByDate[$date] ?? null,
            ];
        }

        return [
            'id' => $request->getId(),
            'name' => $request->getEmployee()->getFullName(),
            'email' => $request->getEmployee()->getEmail(),
            'initials' => $request->getEmployee()->getInitials(),
            'position' => $request->getEmployee()->getPosition(),
            'start' => $request->getPeriodStart()->format('Y-m-d'),
            'end' => $request->getPeriodEnd()->format('Y-m-d'),
            'submittedAt' => $request->getSubmittedAt()?->setTimezone(new \DateTimeZone('Europe/Luxembourg'))->format('d/m/Y H:i'),
            'total' => $request->getTotalHours(),
            'workedDays' => $worked,
            'leaveDays' => $leave,
            'sickDays' => $sick,
            'average' => $worked > 0 ? $request->getTotalHours() / $worked : 0.0,
            'entries' => $entries,
            'comment' => $request->getComment(),
            'holidays' => $holidays,
            'calendar' => array_chunk($calendar, 7),
        ];
    }

    /** @param list<TimesheetRequest> $requests */
    public function byMonth(array $requests): array
    {
        $groups = [];
        foreach ($requests as $request) {
            if (!$request->isSubmitted()) {
                continue;
            }
            $month = $request->getPeriodStart()->format('Y-m');
            $groups[$month][] = $request;
        }
        krsort($groups);
        $months = [];
        foreach ($groups as $month => $submissions) {
            $latest = [];
            $sheets = [];
            foreach ($submissions as $submission) {
                $sheets[] = $this->build($submission);
                $email = $submission->getEmployee()->getEmail();
                $previous = $latest[$email] ?? null;
                if ($previous === null || [$submission->getSubmittedAt(), $submission->getId()] > [$previous->getSubmittedAt(), $previous->getId()]) {
                    $latest[$email] = $submission;
                }
            }
            $rows = array_map($this->build(...), array_values($latest));
            usort($rows, static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
            $months[] = [
                'sheets' => $sheets,
                'summary' => [
                    'month' => $month.'-01',
                    'rows' => $rows,
                    'submissionCount' => count($sheets),
                    'total' => array_sum(array_column($rows, 'total')),
                    'workedDays' => array_sum(array_column($rows, 'workedDays')),
                    'leaveDays' => array_sum(array_column($rows, 'leaveDays')),
                    'sickDays' => array_sum(array_column($rows, 'sickDays')),
                ],
            ];
        }

        return $months;
    }
}
