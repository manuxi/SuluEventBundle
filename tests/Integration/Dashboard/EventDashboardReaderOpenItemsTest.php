<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Integration\Dashboard;

use Manuxi\SuluEventBundle\Dashboard\EventDashboardReader;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Repository\LocationRepository;
use Manuxi\SuluEventBundle\Tests\Integration\AbstractEventDatabaseTestCase;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * The query for the tile "Open drafts" against the real mapping: only drafts of the locale that are not live as
 * edited, newest change first.
 */
class EventDashboardReaderOpenItemsTest extends AbstractEventDatabaseTestCase
{
    private function draft(string $uuid, string $locale, ?string $place, string $changed, string $stage = DimensionContentInterface::STAGE_DRAFT): void
    {
        $event = new Event($uuid);
        $content = new EventDimensionContent($event);
        $content->setStage($stage);
        $content->setLocale($locale);
        $content->setTitle('Event ' . $uuid);
        $content->setStartDate(new \DateTimeImmutable('2027-03-01 10:00:00'));
        $content->setAttendanceMode('offline');
        if (null !== $place) {
            $content->setWorkflowPlace($place);
        }
        $this->setChanged($content, new \DateTimeImmutable($changed));
        $event->addDimensionContent($content);

        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }

    private function setChanged(EventDimensionContent $content, \DateTimeImmutable $changed): void
    {
        (new \ReflectionProperty($content, 'changed'))->setValue($content, $changed);
    }

    private function reader(): EventDashboardReader
    {
        return new EventDashboardReader($this->repository, $this->createStub(LocationRepository::class));
    }

    public function testOnlyDraftsThatAreNotLiveAsEditedAreListedNewestFirst(): void
    {
        $this->draft('never', 'de', 'unpublished', '2026-12-01 10:00:00');
        $this->draft('changes', 'de', 'draft', '2026-12-03 10:00:00');
        $this->draft('review', 'de', 'review', '2026-12-02 10:00:00');
        $this->draft('review-live', 'de', 'review_draft', '2026-11-30 10:00:00');
        $this->draft('done', 'de', 'published', '2026-12-04 10:00:00');
        $this->draft('other-language', 'en', 'draft', '2026-12-05 10:00:00');
        $this->draft('live-row', 'de', 'draft', '2026-12-06 10:00:00', DimensionContentInterface::STAGE_LIVE);

        $rows = $this->reader()->openItems('de', 20);

        $this->assertSame(['changes', 'review', 'never', 'review-live'], array_column($rows, 'id'));
        $this->assertSame(['draft', 'review', 'unpublished', 'review_draft'], array_column($rows, 'workflowPlace'));
        $this->assertSame('Event changes', $rows[0]['title']);
        $this->assertSame('2026-12-03 10:00:00', $rows[0]['changed']->format('Y-m-d H:i:s'));
        $this->assertNull($rows[0]['changerId']);
    }

    public function testTheLimitCutsTheOldestOnes(): void
    {
        $this->draft('old', 'de', 'draft', '2026-12-01 10:00:00');
        $this->draft('new', 'de', 'draft', '2026-12-03 10:00:00');
        $this->draft('middle', 'de', 'draft', '2026-12-02 10:00:00');

        $this->assertSame(['new', 'middle'], array_column($this->reader()->openItems('de', 2), 'id'));
    }
}
