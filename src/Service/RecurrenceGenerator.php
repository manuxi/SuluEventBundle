<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Service;

use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Entity\EventRecurrence;

class RecurrenceGenerator
{
    /**
     * At most this many occurrences are returned for one call.
     */
    private const MAX_OCCURRENCES = 500;

    /**
     * Safety net against endless loops (e.g. a range far behind the start of a daily series).
     */
    private const MAX_STEPS = 100000;

    /**
     * Generate the occurrence dates of a recurring event that lie within the range.
     *
     * The rhythm always starts at the start date of the event, with its time of day: a weekly series that started on a
     * Monday keeps its Mondays, whatever the range is. With end type "count", the occurrences before the range count
     * as well (the series has n dates in total). Weekly with weekdays: in every week of the rhythm (interval) each
     * selected weekday is an occurrence, from the start date on. Monthly and yearly skip months without the day of the
     * start (the 31st, 29 February), as in RFC 5545.
     *
     * @param EventDimensionContent $unlocalizedDimensionContent Unlocalized dimension content containing startDate
     *
     * @return array<\DateTimeImmutable>
     */
    public function generateOccurrences(
        EventRecurrence $recurrence,
        EventDimensionContent $unlocalizedDimensionContent,
        \DateTimeInterface $rangeStart,
        \DateTimeInterface $rangeEnd,
    ): array {
        if (!$recurrence->getIsRecurring()) {
            return [];
        }

        $startDate = $unlocalizedDimensionContent->getStartDate();
        if (!$startDate) {
            return [];
        }

        $start = \DateTimeImmutable::createFromInterface($startDate);
        $interval = \max(1, (int) ($recurrence->getInterval() ?? 1));
        $count = 'count' === $recurrence->getEndType() && $recurrence->getCount() ? $recurrence->getCount() : null;
        $until = 'until' === $recurrence->getEndType() ? $recurrence->getUntil()?->format('Y-m-d') : null;

        $candidates = match ($recurrence->getFrequency()) {
            'daily' => $this->steps($start, $interval, 'day'),
            'weekly' => $this->weeks($start, $interval, $this->weekdays($recurrence)),
            'monthly' => $this->steps($start, $interval, 'month'),
            'yearly' => $this->steps($start, $interval, 'year'),
            default => null,
        };
        if (null === $candidates) {
            return [];
        }

        $occurrences = [];
        $number = 0;
        foreach ($candidates as $date) {
            if ($date > $rangeEnd || (null !== $until && $date->format('Y-m-d') > $until) || (null !== $count && $number >= $count)) {
                break;
            }

            ++$number;

            if ($date >= $rangeStart) {
                $occurrences[] = $date;
                if (\count($occurrences) >= self::MAX_OCCURRENCES) {
                    break;
                }
            }
        }

        return $occurrences;
    }

    /**
     * Every interval-th day, week, month or year from the start; dates that do not exist in a month (31st,
     * 29 February) are skipped instead of moving into the next month.
     *
     * @return \Generator<\DateTimeImmutable>
     */
    private function steps(\DateTimeImmutable $start, int $interval, string $unit): \Generator
    {
        $day = $start->format('d');
        for ($step = 0; $step < self::MAX_STEPS; ++$step) {
            $date = $start->modify(\sprintf('+%d %s', $step * $interval, $unit));
            if (\in_array($unit, ['month', 'year'], true) && $date->format('d') !== $day) {
                continue;
            }

            yield $date;
        }
    }

    /**
     * Weekly: in every interval-th week (counted from the week of the start) the selected weekdays, in their order
     * within the week; without weekdays the weekday of the start.
     *
     * @param list<int> $weekdays 1 = Monday ... 7 = Sunday
     *
     * @return \Generator<\DateTimeImmutable>
     */
    private function weeks(\DateTimeImmutable $start, int $interval, array $weekdays): \Generator
    {
        if ([] === $weekdays) {
            yield from $this->steps($start, $interval, 'week');

            return;
        }

        $monday = $start->modify(\sprintf('-%d day', (int) $start->format('N') - 1));
        for ($week = 0; $week < self::MAX_STEPS; ++$week) {
            $weekStart = $monday->modify(\sprintf('+%d week', $week * $interval));
            foreach ($weekdays as $weekday) {
                $date = $weekStart->modify(\sprintf('+%d day', $weekday - 1));
                if ($date >= $start) {
                    yield $date;
                }
            }
        }
    }

    /**
     * @return list<int> the selected weekdays, sorted, 1 = Monday ... 7 = Sunday
     */
    private function weekdays(EventRecurrence $recurrence): array
    {
        $weekdays = \array_values(\array_unique(\array_filter(
            \array_map('intval', $recurrence->getByWeekday()),
            static fn (int $day) => $day >= 1 && $day <= 7,
        )));
        \sort($weekdays);

        return $weekdays;
    }
}
