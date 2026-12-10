<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Integration\Repository;

use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventRecurrence;
use Manuxi\SuluEventBundle\Tests\Integration\AbstractEventDatabaseTestCase;
use Sulu\Content\Domain\Model\DimensionContentInterface;

class EventRepositoryRecurringTest extends AbstractEventDatabaseTestCase
{
    public function testFindsOnlySeriesWithDraftContentInTheLocale(): void
    {
        $this->createEvent('series', 'de', '2027-03-01 10:00:00', stage: DimensionContentInterface::STAGE_DRAFT);
        $this->createEvent('switched-off', 'de', '2027-03-02 10:00:00', stage: DimensionContentInterface::STAGE_DRAFT);
        $this->createEvent('single', 'de', '2027-03-03 10:00:00', stage: DimensionContentInterface::STAGE_DRAFT);
        $this->createEvent('english-series', 'en', '2027-03-04 10:00:00', stage: DimensionContentInterface::STAGE_DRAFT);

        $this->addRecurrence('series', true);
        $this->addRecurrence('switched-off', false);
        $this->addRecurrence('english-series', true);

        $this->assertSame(['series'], $this->uuids($this->repository->findRecurringEvents('de')));
        $this->assertSame(['english-series'], $this->uuids($this->repository->findRecurringEvents('en')));
    }

    private function addRecurrence(string $uuid, bool $isRecurring): void
    {
        $event = $this->entityManager->find(Event::class, $uuid);
        $this->assertNotNull($event);

        $recurrence = new EventRecurrence($event);
        $recurrence->setIsRecurring($isRecurring);
        $event->setRecurrence($recurrence);

        $this->entityManager->persist($recurrence);
        $this->entityManager->flush();
    }
}
