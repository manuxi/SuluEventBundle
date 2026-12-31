<?php

namespace Manuxi\SuluEventBundle\Tests\Unit\Search;

use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Reindex\ReindexConfig;
use Manuxi\SuluEventBundle\Domain\Event\Event\ModifiedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\PublishedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\RemovedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\UnpublishedEvent;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use Manuxi\SuluEventBundle\Search\EventAdminSearchProvider;
use Manuxi\SuluEventBundle\Search\EventSearchListener;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Manager\WebspaceCollection;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;

/**
 * The full rebuild and the listener write to the same admin index, so both have to use the same document id.
 */
class EventAdminDocumentIdTest extends TestCase
{
    private const ID = '019bf796-423c-7e1f-969c-5c4ece5e9b73';

    /** @var array<string, array<string, string>> index => document id => title */
    private array $documents = ['admin' => [], 'website' => []];
    private string $title    = 'Old title';
    private Event $event;
    private EventSearchListener $listener;

    protected function setUp(): void
    {
        $engine = $this->createMock(EngineInterface::class);
        $engine->method('saveDocument')->willReturnCallback(function (string $index, array $document) {
            $this->documents[$index][$document['id']] = $document['title'];

            return null;
        });
        $engine->method('deleteDocument')->willReturnCallback(function (string $index, string $id) {
            unset($this->documents[$index][$id]);

            return null;
        });

        $webspace = new Webspace();
        $webspace->setKey('example');
        $webspace->addLocalization(new Localization('en'));
        $webspace->addLocalization(new Localization('de'));
        $webspaceManager = $this->createMock(WebspaceManagerInterface::class);
        $webspaceManager->method('getWebspaceCollection')->willReturn(new WebspaceCollection(['example' => $webspace]));

        $dimensionContent = $this->createMock(EventDimensionContent::class);
        $dimensionContent->method('getTitle')->willReturnCallback(fn (): string => $this->title);
        $contentAggregator = $this->createMock(ContentAggregatorInterface::class);
        $contentAggregator->method('aggregate')->willReturn($dimensionContent);

        $this->event = $this->createMock(Event::class);
        $this->event->method('getId')->willReturn(self::ID);
        $repository = $this->createMock(EventRepository::class);
        $repository->method('findAll')->willReturn([$this->event]);

        $this->listener = new EventSearchListener($engine, $webspaceManager, $contentAggregator);

        // the state after a full rebuild of the admin index
        $provider = new EventAdminSearchProvider($repository, $webspaceManager, $contentAggregator);
        foreach ($provider->provide(ReindexConfig::create()) as $document) {
            $this->documents['admin'][$document['id']] = $document['title'];
        }
        $this->assertCount(2, $this->documents['admin'], 'one document per locale');
    }

    public function testSavingReplacesTheDocumentsOfTheRebuild(): void
    {
        $modified = $this->createMock(ModifiedEvent::class);
        $modified->method('getEntity')->willReturn($this->event);
        $this->title = 'New title';
        $this->listener->onCreatedOrModified($modified);

        $this->assertSame(['New title', 'New title'], array_values($this->documents['admin']));
    }

    public function testPublishingAndUnpublishingReplaceTheDocumentsOfTheRebuild(): void
    {
        $published = $this->createMock(PublishedEvent::class);
        $published->method('getEntity')->willReturn($this->event);
        $this->title = 'Published title';
        $this->listener->onPublished($published);

        $this->assertSame(['Published title', 'Published title'], array_values($this->documents['admin']));
        $this->assertCount(2, $this->documents['website']);

        $unpublished = $this->createMock(UnpublishedEvent::class);
        $unpublished->method('getEntity')->willReturn($this->event);
        $this->title = 'Draft title';
        $this->listener->onUnpublished($unpublished);

        $this->assertSame(['Draft title', 'Draft title'], array_values($this->documents['admin']));
        $this->assertSame([], $this->documents['website']);
    }

    public function testRemovingLeavesNothingBehind(): void
    {
        $removed = $this->createMock(RemovedEvent::class);
        $removed->method('getResourceId')->willReturn(self::ID);
        $this->listener->onRemoved($removed);

        $this->assertSame(['admin' => [], 'website' => []], $this->documents);
    }
}
