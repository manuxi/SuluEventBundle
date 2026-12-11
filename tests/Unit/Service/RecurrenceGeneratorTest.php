<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Service;

use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Entity\EventRecurrence;
use Manuxi\SuluEventBundle\Service\RecurrenceGenerator;
use PHPUnit\Framework\TestCase;

class RecurrenceGeneratorTest extends TestCase
{
    private RecurrenceGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new RecurrenceGenerator();
    }

    public function testGenerateOccurrencesNotRecurring(): void
    {
        $recurrence = $this->createMock(EventRecurrence::class);
        $recurrence->method('getIsRecurring')->willReturn(false);

        $dimensionContent = $this->createMock(EventDimensionContent::class);

        $occurrences = $this->generator->generateOccurrences(
            $recurrence,
            $dimensionContent,
            new \DateTimeImmutable('2023-01-01'),
            new \DateTimeImmutable('2023-12-31')
        );

        $this->assertEmpty($occurrences);
    }

    public function testGenerateOccurrencesDaily(): void
    {
        $recurrence = new EventRecurrence($this->createMock(Event::class));
        $recurrence->setIsRecurring(true);
        $recurrence->setFrequency('daily');
        $recurrence->setInterval(1);

        $unlocalizedDimensionContent = $this->createMock(EventDimensionContent::class);
        $unlocalizedDimensionContent->method('getStartDate')->willReturn(new \DateTimeImmutable('2023-01-01 10:00:00'));

        $occurrences = $this->generator->generateOccurrences(
            $recurrence,
            $unlocalizedDimensionContent,
            new \DateTime('2023-01-01'),
            new \DateTime('2023-01-05 23:59:59')
        );

        $this->assertCount(5, $occurrences);
        $this->assertEquals('2023-01-01', $occurrences[0]->format('Y-m-d'));
        $this->assertEquals('2023-01-02', $occurrences[1]->format('Y-m-d'));
    }

    public function testGenerateOccurrencesWeeklyWithWeekdays(): void
    {
        $recurrence = new EventRecurrence($this->createMock(Event::class));
        $recurrence->setIsRecurring(true);
        $recurrence->setFrequency('weekly');
        $recurrence->setInterval(1);
        $recurrence->setByWeekday([1]); // Monday only, matching the start date
        // End after one week
        $recurrence->setEndType('until');
        $recurrence->setUntil(new \DateTime('2023-01-15'));

        // Start on a Monday
        $startDate = new \DateTimeImmutable('2023-01-02 10:00:00');
        $dimensionContent = $this->createMock(EventDimensionContent::class);
        $dimensionContent->method('getStartDate')->willReturn($startDate);

        $occurrences = $this->generator->generateOccurrences(
            $recurrence,
            $dimensionContent,
            new \DateTime('2023-01-02'),
            new \DateTime('2023-01-09 23:59:59')
        );

        // Should find Jan 2 and Jan 9 (if within range)
        // Range 2-9.
        // Jan 2 matches Mon.
        // Jan 9 matches Mon.
        $this->assertCount(2, $occurrences);
        $this->assertEquals('2023-01-02', $occurrences[0]->format('Y-m-d')); // Mon
        $this->assertEquals('2023-01-09', $occurrences[1]->format('Y-m-d')); // Mon
    }

    /**
     * @param list<int> $byWeekday
     */
    private function recurrence(string $frequency, int $interval = 1, array $byWeekday = [], string $endType = 'never', ?int $count = null, ?string $until = null): EventRecurrence
    {
        $recurrence = new EventRecurrence($this->createMock(Event::class));
        $recurrence->setIsRecurring(true);
        $recurrence->setFrequency($frequency);
        $recurrence->setInterval($interval);
        $recurrence->setByWeekday($byWeekday);
        $recurrence->setEndType($endType);
        $recurrence->setCount($count);
        $recurrence->setUntil(null !== $until ? new \DateTime($until) : null);

        return $recurrence;
    }

    /**
     * @return list<string> the occurrences as "Y-m-d H:i"
     */
    private function generate(EventRecurrence $recurrence, string $start, string $rangeStart, string $rangeEnd): array
    {
        $dimensionContent = $this->createMock(EventDimensionContent::class);
        $dimensionContent->method('getStartDate')->willReturn(new \DateTimeImmutable($start));

        return \array_map(
            static fn (\DateTimeInterface $date) => $date->format('Y-m-d H:i'),
            $this->generator->generateOccurrences($recurrence, $dimensionContent, new \DateTimeImmutable($rangeStart), new \DateTimeImmutable($rangeEnd)),
        );
    }

    public function testWeeklyWithSeveralWeekdaysGeneratesEveryWeekday(): void
    {
        // Monday, Wednesday and Friday from Monday 2 January 2023
        $occurrences = $this->generate($this->recurrence('weekly', 1, [5, 1, 3]), '2023-01-02 18:30', '2023-01-01', '2023-01-15');

        $this->assertSame([
            '2023-01-02 18:30', '2023-01-04 18:30', '2023-01-06 18:30',
            '2023-01-09 18:30', '2023-01-11 18:30', '2023-01-13 18:30',
        ], $occurrences);
    }

    public function testWeeklyWithWeekdaysStartsAtTheStartDateWithinItsWeek(): void
    {
        // starts on a Wednesday: the Monday of that week is before the start
        $occurrences = $this->generate($this->recurrence('weekly', 1, [1, 3]), '2023-01-04 10:00', '2023-01-01', '2023-01-10');

        $this->assertSame(['2023-01-04 10:00', '2023-01-09 10:00'], $occurrences);
    }

    public function testEveryOtherWeekWithWeekdays(): void
    {
        $occurrences = $this->generate($this->recurrence('weekly', 2, [2, 4]), '2023-01-03 09:00', '2023-01-01', '2023-01-31 23:59');

        $this->assertSame([
            '2023-01-03 09:00', '2023-01-05 09:00',
            '2023-01-17 09:00', '2023-01-19 09:00',
            '2023-01-31 09:00',
        ], $occurrences);
    }

    public function testRangeAfterTheStartKeepsTheRhythmAndTheTimeOfDay(): void
    {
        // a weekly series on Mondays at 18:30; the command asks from "now" (a Thursday afternoon)
        $occurrences = $this->generate($this->recurrence('weekly'), '2023-01-02 18:30', '2023-02-09 15:12', '2023-02-28');

        $this->assertSame(['2023-02-13 18:30', '2023-02-20 18:30', '2023-02-27 18:30'], $occurrences);
    }

    public function testCountIncludesTheOccurrencesBeforeTheRange(): void
    {
        // 5 dates in total: 2, 3, 4, 5, 6 January; the range starts on the 5th
        $occurrences = $this->generate($this->recurrence('daily', 1, [], 'count', 5), '2023-01-02 10:00', '2023-01-05', '2023-01-31');

        $this->assertSame(['2023-01-05 10:00', '2023-01-06 10:00'], $occurrences);
    }

    public function testUntilIncludesTheLastDay(): void
    {
        $occurrences = $this->generate($this->recurrence('daily', 1, [], 'until', null, '2023-01-04'), '2023-01-02 10:00', '2023-01-01', '2023-01-31');

        $this->assertSame(['2023-01-02 10:00', '2023-01-03 10:00', '2023-01-04 10:00'], $occurrences);
    }

    public function testMonthlySkipsMonthsWithoutTheDay(): void
    {
        $occurrences = $this->generate($this->recurrence('monthly'), '2023-01-31 10:00', '2023-01-01', '2023-06-30');

        $this->assertSame(['2023-01-31 10:00', '2023-03-31 10:00', '2023-05-31 10:00'], $occurrences);
    }

    public function testUnknownFrequencyGeneratesNothing(): void
    {
        $this->assertSame([], $this->generate($this->recurrence('hourly'), '2023-01-02 10:00', '2023-01-01', '2023-01-31'));
    }

    public function testNeverEndingSeriesFarBeforeTheRange(): void
    {
        // a daily series started years ago still delivers the dates of the range
        $occurrences = $this->generate($this->recurrence('daily'), '2020-01-01 08:00', '2026-12-09 00:00', '2026-12-11 23:59');

        $this->assertSame(['2026-12-09 08:00', '2026-12-10 08:00', '2026-12-11 08:00'], $occurrences);
    }
}
