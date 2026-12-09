<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use Manuxi\SuluEventBundle\Service\RecurrenceGenerator;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sulu:events:generate-recurring',
    description: 'Generate upcoming occurrences for recurring events'
)]
class GenerateRecurringEventsCommand extends Command
{
    public function __construct(
        private readonly EventRepository $eventRepository,
        private readonly RecurrenceGenerator $recurrenceGenerator,
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentManagerInterface $contentManager,
        private ContentWorkflowInterface $contentWorkflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'lookahead',
            'l',
            InputOption::VALUE_OPTIONAL,
            'Number of days to generate ahead',
            90
        );

        $this->addOption(
            'locale',
            null,
            InputOption::VALUE_OPTIONAL,
            'Locale to use for content (default: en)',
            'en'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lookahead = (int) $input->getOption('lookahead');
        $locale = (string) $input->getOption('locale');

        $io->title('Generating Recurring Events');

        $recurringEvents = $this->eventRepository->findRecurringEvents($locale);

        if (empty($recurringEvents)) {
            $io->info('No recurring events found.');

            return Command::SUCCESS;
        }

        $io->writeln(sprintf('Found %d recurring event(s)', count($recurringEvents)));

        $generated = 0;
        $skipped = 0;
        $errors = 0;

        $rangeStart = new \DateTimeImmutable();
        $rangeEnd = new \DateTimeImmutable("+{$lookahead} days");

        foreach ($recurringEvents as $event) {
            /** @var EventDimensionContent $dimensionContent */
            $dimensionContent = $this->contentManager->resolve($event, [
                'locale' => $locale,
                'stage' => DimensionContentInterface::STAGE_LIVE,
            ]);

            if (!$dimensionContent instanceof EventDimensionContent) {
                $io->warning(sprintf('Could not resolve dimension content for event #%s', $event->getId()));
                $errors++;
                continue;
            }

            // Get recurrence from Event (not DimensionContent!)
            $recurrence = $event->getRecurrence();
            if (!$recurrence || !$recurrence->getIsRecurring()) {
                continue;
            }

            $title = $dimensionContent->getTitle() ?? 'Event #' . $event->getId();

            $io->writeln(sprintf('Processing: %s (ID: %s)', $title, $event->getId()));

            try {
                $occurrences = $this->recurrenceGenerator->generateOccurrences(
                    $recurrence,
                    $dimensionContent,
                    $rangeStart,
                    $rangeEnd
                );

                foreach ($occurrences as $occurrenceDate) {
                    if ($this->occurrenceExists($dimensionContent->getTitle(), $occurrenceDate, $locale)) {
                        $skipped++;
                        continue;
                    }

                    $newEvent = $this->createEventOccurrence(
                        $event,
                        $dimensionContent,
                        $occurrenceDate,
                        $locale
                    );
                    $this->entityManager->persist($newEvent);
                    $generated++;
                }

                $this->entityManager->flush();

            } catch (\Exception $e) {
                $io->error(sprintf('Error processing event %s: %s', $event->getId(), $e->getMessage()));
                $errors++;
            }
        }

        $io->success(sprintf(
            'Generated %d new event occurrence(s). Skipped %d existing. Errors: %d',
            $generated,
            $skipped,
            $errors
        ));

        return Command::SUCCESS;
    }

    /**
     * An occurrence exists when an event with the same title starts at the same date and time: the event of the series
     * itself or one generated by an earlier run. Other events on the same day do not count.
     */
    private function occurrenceExists(?string $title, \DateTimeInterface $date, string $locale): bool
    {
        $events = $this->eventRepository->findByFilters(['locale' => $locale]);

        foreach ($events as $event) {
            /** @var EventDimensionContent $dimensionContent */
            $dimensionContent = $this->contentManager->resolve($event, [
                'locale' => $locale,
                'stage' => DimensionContentInterface::STAGE_DRAFT,
            ]);

            if (!$dimensionContent instanceof EventDimensionContent) {
                continue;
            }

            $startDate = $dimensionContent->getStartDate();
            if ($startDate
                && $startDate->format('Y-m-d H:i') === $date->format('Y-m-d H:i')
                && $dimensionContent->getTitle() === $title
            ) {
                return true;
            }
        }

        return false;
    }

    private function createEventOccurrence(
        Event $parentEvent,
        EventDimensionContent $parentDimensionContent,
        \DateTimeInterface $occurrenceDate,
        string $locale
    ): Event {
        $newEvent = new Event();
        $this->entityManager->persist($newEvent);
        $this->entityManager->flush();

        $parentStartDate = $parentDimensionContent->getStartDate();
        $parentEndDate = $parentDimensionContent->getEndDate();

        $duration = null;
        if ($parentStartDate && $parentEndDate) {
            $duration = $parentStartDate->diff($parentEndDate);
        }

        $newStartDate = \DateTimeImmutable::createFromInterface($occurrenceDate);
        $newEndDate = $duration ? $newStartDate->add($duration) : null;

        $data = [
            'title' => $parentDimensionContent->getTitle(),
            'subtitle' => $parentDimensionContent->getSubtitle(),
            'summary' => $parentDimensionContent->getSummary(),
            'text' => $parentDimensionContent->getText(),
            'type' => $parentDimensionContent->getType(),
            'startDate' => $newStartDate->format('c'),
            'endDate' => $newEndDate?->format('c'),
            'locationId' => $parentDimensionContent->getLocation()?->getId(),
            'template' => $parentDimensionContent->getTemplateKey(),
        ];

        $this->contentManager->persist($newEvent, $data, [
            'locale' => $locale,
        ]);

        $this->contentWorkflow->apply($newEvent, $data, WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH, [
            'locale' => $locale,
        ]);

        return $newEvent;
    }
}