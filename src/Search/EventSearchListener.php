<?php
declare(strict_types=1);
namespace Manuxi\SuluEventBundle\Search;
use CmsIg\Seal\EngineInterface;
use Manuxi\SuluEventBundle\Domain\Event\Event\CreatedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\ModifiedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\PublishedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\RemovedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\UnpublishedEvent;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
class EventSearchListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly EngineInterface $engine,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly ContentAggregatorInterface $contentAggregator,
    ) {
    }
    public static function getSubscribedEvents(): array
    {
        return [
            CreatedEvent::class => 'onCreatedOrModified',
            ModifiedEvent::class => 'onCreatedOrModified',
            PublishedEvent::class => 'onPublished',
            UnpublishedEvent::class => 'onUnpublished',
            RemovedEvent::class => 'onRemoved',
        ];
    }
    public function onCreatedOrModified(CreatedEvent|ModifiedEvent $domainEvent): void
    {
        $event = $domainEvent->getEntity();
        foreach ($this->getLocales() as $locale) {
            /** @var EventDimensionContent $dimensionContent */
            $dimensionContent = $this->contentAggregator->aggregate(
                $event,
                [
                    'locale' => $locale,
                    'stage' => DimensionContentInterface::STAGE_DRAFT,
                    'version' => DimensionContentInterface::CURRENT_VERSION,
                ]
            );
            if (!$dimensionContent->getTitle()) {
                continue;
            }
            // Update admin index only (draft changes)
            $this->indexForAdmin($event, $dimensionContent, $locale);
        }
    }
    public function onPublished(PublishedEvent $domainEvent): void
    {
        $event = $domainEvent->getEntity();
        foreach ($this->getLocales() as $locale) {
            /** @var EventDimensionContent $dimensionContent */
            $dimensionContent = $this->contentAggregator->aggregate(
                $event,
                [
                    'locale' => $locale,
                    'stage' => DimensionContentInterface::STAGE_LIVE,
                    'version' => DimensionContentInterface::CURRENT_VERSION,
                ]
            );
            if (!$dimensionContent->getTitle()) {
                continue;
            }
            // Update both indexes
            $this->indexForAdmin($event, $dimensionContent, $locale, true);
            $this->indexForWebsite($event, $dimensionContent, $locale);
        }
    }
    public function onUnpublished(UnpublishedEvent $domainEvent): void
    {
        $event = $domainEvent->getEntity();
        foreach ($this->getLocales() as $locale) {
            /** @var EventDimensionContent $dimensionContent */
            $dimensionContent = $this->contentAggregator->aggregate(
                $event,
                [
                    'locale' => $locale,
                    'stage' => DimensionContentInterface::STAGE_DRAFT,
                    'version' => DimensionContentInterface::CURRENT_VERSION,
                ]
            );
            if (!$dimensionContent->getTitle()) {
                continue;
            }
            // Update admin index
            $this->indexForAdmin($event, $dimensionContent, $locale);
            // Remove from website index
            $documentId = $this->getDocumentId($event, $locale);
            $this->engine->deleteDocument('website', $documentId);
        }
    }
    public function onRemoved(RemovedEvent $domainEvent): void
    {
        // Remove from all locale variants in both indexes
        foreach ($this->getLocales() as $locale) {
            $documentId = 'event-' . $domainEvent->getResourceId() . '-' . $locale;
            $this->engine->deleteDocument('admin', $documentId . '-draft');
            $this->engine->deleteDocument('website', $documentId);
        }
    }
    private function indexForAdmin(Event $event, EventDimensionContent $dimensionContent, string $locale, bool $live = false): void
    {
        // workflowPlace is a draft-side concept: Sulu 3 leaves it empty on the live-stage dimension content, so a
        // live row is itself the "published" signal (see EventRepository::countPublished()).
        $workflowPlace = $live ? WorkflowInterface::WORKFLOW_PLACE_PUBLISHED : $dimensionContent->getWorkflowPlace();
        $content = array_filter([
            $dimensionContent->getSubtitle(),
            $dimensionContent->getSummary(),
            $dimensionContent->getText(),
            $dimensionContent->getFooter(),
        ]);
        $this->engine->saveDocument('admin', [
            // the same id as the full reindex writes (EventAdminSearchProvider)
            'id' => $this->getDocumentId($event, $locale) . '-draft',
            'resourceKey' => Event::RESOURCE_KEY,
            'resourceId' => (string) $event->getId(),
            'locale' => $locale,
            'securityContext' => Event::SECURITY_CONTEXT,
            'title' => $dimensionContent->getTitle() ?? '',
            'content' => array_values($content),
            'mediaId' => $dimensionContent->getImage()?->getId(),
            'changedAt' => $dimensionContent->getChanged()?->format('c'),
            'createdAt' => $dimensionContent->getCreated()?->format('c'),
            'published' => WorkflowInterface::WORKFLOW_PLACE_PUBLISHED === $workflowPlace ? '1' : '0',
            'workflowPlace' => $workflowPlace,
        ]);
    }
    private function indexForWebsite(Event $event, EventDimensionContent $dimensionContent, string $locale): void
    {
        // the same document as the full reindex writes (EventWebsiteSearchProvider), including the webspaces: without them
        // the search (filtered by webspace) would not find an event that was just published
        $this->engine->saveDocument('website', EventWebsiteDocument::create($event, $dimensionContent, $locale, $this->getWebspaceKeys()));
    }
    private function getWebspaceKeys(): array
    {
        $keys = [];
        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            $keys[] = $webspace->getKey();
        }
        return $keys;
    }
    private function getDocumentId(Event $event, string $locale): string
    {
        return 'event-' . $event->getId() . '-' . $locale;
    }
    private function getLocales(): array
    {
        $locales = [];
        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            foreach ($webspace->getAllLocalizations() as $localization) {
                $locales[$localization->getLocale()] = true;
            }
        }
        return array_keys($locales);
    }
}