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
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Route\Domain\Model\Route;
use Symfony\Component\Console\Tester\CommandTester;

class GenerateRecurringEventsCommandTest extends TestCase
{
    /**
     * @var \SplObjectStorage<Event, EventDimensionContent>
     */
    private \SplObjectStorage $contents;

    private string $display = '';

    /** @var list<array<string, mixed>> */
    private array $persistAttributes = [];

    /** @var list<array<string, mixed>> */
    private array $persistData = [];

    /** @var list<array{array<string, mixed>, string}> */
    private array $transitions = [];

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
    private function runCommand(array $otherEvents, bool $seriesPublished = true): array
    {
        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $series = $this->event('Evening class', $yesterday . ' 19:00');
        $recurrence = (new EventRecurrence($series))->setIsRecurring(true)->setFrequency('daily')->setInterval(1);
        $series->setRecurrence($recurrence);
        $this->contents[$series]->setRoute(new Route('events', 'series', 'de', '/events/evening-class'));

        $repository = $this->createMock(EventRepository::class);
        $repository->method('findRecurringEvents')->willReturn([$series]);
        $repository->method('findByFilters')->willReturn([$series, ...$otherEvents]);

        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->method('resolve')->willReturnCallback(function (Event $event, array $attributes) use ($series, $seriesPublished) {
            if (!$seriesPublished && $event === $series && 'live' === $attributes['stage']) {
                throw new ContentNotFoundException($event, $attributes);
            }

            return $this->contents[$event];
        });
        $created = [];
        $contentManager->method('persist')->willReturnCallback(function (Event $event, array $data, array $attributes) use (&$created) {
            $created[] = (new \DateTimeImmutable($data['startDate']))->format('Y-m-d H:i');
            $this->persistAttributes[] = $attributes;
            $this->persistData[] = $data;

            return $this->createMock(EventDimensionContent::class);
        });

        $workflow = $this->createMock(ContentWorkflowInterface::class);
        $workflow->method('apply')->willReturnCallback(function (Event $event, array $attributes, string $transition) {
            $this->transitions[] = [$attributes, $transition];

            return $this->createMock(EventDimensionContent::class);
        });

        $command = new GenerateRecurringEventsCommand(
            $repository,
            new RecurrenceGenerator(),
            $this->createMock(EntityManagerInterface::class),
            $contentManager,
            $workflow,
        );
        $tester = new CommandTester($command);
        $this->assertSame(0, $tester->execute(['--lookahead' => 2, '--locale' => 'de']));
        $this->display = $tester->getDisplay(true);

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

    public function testWritesTheDraftOfTheLocaleAndPublishesIt(): void
    {
        $created = $this->runCommand([]);

        $this->assertNotSame([], $created);
        $attributes = ['locale' => 'de', 'stage' => 'draft'];
        $this->assertSame(array_fill(0, \count($created), $attributes), $this->persistAttributes);
        $this->assertSame(array_fill(0, \count($created), [['locale' => 'de'], 'publish']), $this->transitions);
    }

    public function testEveryOccurrenceGetsTheAddressOfTheSeriesWithItsDate(): void
    {
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');

        $this->runCommand([]);

        $this->assertContains('/events/evening-class-' . $tomorrow, array_column($this->persistData, 'url'));
    }

    public function testASeriesThatIsOnlyADraftIsSkippedWithAHint(): void
    {
        $created = $this->runCommand([], seriesPublished: false);

        $this->assertSame([], $created);
        $this->assertStringContainsString('is not published in "de"', $this->display);
        $this->assertStringContainsString('Skipped 1 existing', $this->display);
    }
}
