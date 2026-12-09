<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Command;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluEventBundle\Command\GenerateRecurringEventsCommand;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Entity\EventRecurrence;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use Manuxi\SuluEventBundle\Service\RecurrenceGenerator;
use PHPUnit\Framework\TestCase;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Symfony\Component\Console\Tester\CommandTester;

class GenerateRecurringEventsCommandTest extends TestCase
{
    /**
     * @var \SplObjectStorage<Event, EventDimensionContent>
     */
    private \SplObjectStorage $contents;

    protected function setUp(): void
    {
        $this->contents = new \SplObjectStorage();
    }

    private function event(string $title, string $start): Event
    {
        $event = new Event();
        $content = new EventDimensionContent($event);
        $content->setTitle($title);
        $content->setStartDate(new \DateTimeImmutable($start));
        $this->contents[$event] = $content;

        return $event;
    }

    /**
     * Runs the command for a daily series that started yesterday at 19:00; returns the start dates of the events it
     * created.
     *
     * @param list<Event> $otherEvents events that exist besides the series
     *
     * @return list<string>
     */
    private function runCommand(array $otherEvents): array
    {
        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $series = $this->event('Evening class', $yesterday . ' 19:00');
        $recurrence = (new EventRecurrence($series))->setIsRecurring(true)->setFrequency('daily')->setInterval(1);
        $series->setRecurrence($recurrence);

        $repository = $this->createMock(EventRepository::class);
        $repository->method('findRecurringEvents')->willReturn([$series]);
        $repository->method('findByFilters')->willReturn([$series, ...$otherEvents]);

        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->method('resolve')->willReturnCallback(fn (Event $event) => $this->contents[$event]);
        $created = [];
        $contentManager->method('persist')->willReturnCallback(function (Event $event, array $data) use (&$created) {
            $created[] = (new \DateTimeImmutable($data['startDate']))->format('Y-m-d H:i');

            return $this->createMock(EventDimensionContent::class);
        });

        $command = new GenerateRecurringEventsCommand(
            $repository,
            new RecurrenceGenerator(),
            $this->createMock(EntityManagerInterface::class),
            $contentManager,
            $this->createMock(ContentWorkflowInterface::class),
        );
        (new CommandTester($command))->execute(['--lookahead' => 2, '--locale' => 'de']);

        return $created;
    }

    public function testAnotherEventOnTheSameDayDoesNotBlockTheOccurrence(): void
    {
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');

        $created = $this->runCommand([$this->event('Open day', $tomorrow . ' 10:00')]);

        $this->assertContains($tomorrow . ' 19:00', $created);
    }

    public function testAnOccurrenceOfAnEarlierRunIsNotCreatedTwice(): void
    {
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');

        $created = $this->runCommand([$this->event('Evening class', $tomorrow . ' 19:00')]);

        $this->assertNotContains($tomorrow . ' 19:00', $created);
    }
}
