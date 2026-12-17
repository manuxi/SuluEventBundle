<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Media;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluEventBundle\Media\MediaFolderConfig;
use Manuxi\SuluEventBundle\Media\MediaFolderMigrator;
use Manuxi\SuluEventBundle\Media\MediaFolderResolver;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Api\Collection as ApiCollection;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\MediaBundle\Entity\CollectionRepositoryInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionType;
use Sulu\Component\Media\SystemCollections\SystemCollectionManagerInterface;

class MediaFolderMigratorTest extends TestCase
{
    private const SYSTEM = 'collection.system';
    private const NORMAL = 'collection.default';

    /** @var array<string, array{id: int, type: string, parent: int|null}> key => folder; the "database" */
    private array $folders = [];

    /** @var list<string> */
    private array $log = [];

    private int $nextId = 200;

    private int $warmUps = 0;

    protected function setUp(): void
    {
        // as on a site before the upgrade: the folders of the bundle are system folders below "System" (1)
        $this->folders = [
            'sulu_event'           => ['id' => 36, 'type' => self::SYSTEM, 'parent' => 1],
            'sulu_event.events'    => ['id' => 37, 'type' => self::SYSTEM, 'parent' => 36],
            'sulu_event.locations' => ['id' => 38, 'type' => self::SYSTEM, 'parent' => 36],
        ];
    }

    public function testADryRunListsEverythingAndWritesNothing(): void
    {
        $result = $this->migrator()->migrate(true);

        $this->assertSame([], $this->log);
        $this->assertSame(0, $this->warmUps);
        $this->assertSame(4, $result['changed']);
        $this->assertSame(['create'], $result['rows'][0]['actions'], 'the root folder is missing');
        $this->assertNull($result['rows'][0]['id']);
        $this->assertSame(['type: collection.system -> collection.default', 'move: 1 -> bundles (new)'], $result['rows'][1]['actions']);
        $this->assertSame(['type: collection.system -> collection.default'], $result['rows'][2]['actions'], 'it stays below its parent');
        $this->assertSame(self::SYSTEM, $this->folders['sulu_event']['type']);
    }

    public function testTheRealRunMakesNormalFoldersAndMovesTheBundleFolderBelowTheRootFolder(): void
    {
        $result = $this->migrator()->migrate(false);

        $this->assertSame(4, $result['changed']);
        $this->assertSame(
            ['save bundles', 'save bundles', 'type sulu_event', 'move 36 -> 200', 'type sulu_event.events', 'type sulu_event.locations'],
            $this->log
        );
        $this->assertSame(['id' => 200, 'type' => self::NORMAL, 'parent' => null], $this->folders['bundles']);
        foreach (['sulu_event', 'sulu_event.events', 'sulu_event.locations'] as $key) {
            $this->assertSame(self::NORMAL, $this->folders[$key]['type'], $key);
        }
        $this->assertSame(200, $this->folders['sulu_event']['parent']);
        $this->assertSame(36, $this->folders['sulu_event.events']['parent'], 'the subfolders stay where they are');
        $this->assertSame(1, $this->warmUps, 'the cached list of the system folders is rebuilt');
    }

    public function testASecondRunChangesNothing(): void
    {
        $this->migrator()->migrate(false);
        $this->log     = [];
        $this->warmUps = 0;

        $result = $this->migrator()->migrate(false);

        $this->assertSame(0, $result['changed']);
        $this->assertSame([], $this->log);
        $this->assertSame(0, $this->warmUps);
        foreach ($result['rows'] as $row) {
            $this->assertSame([], $row['actions'], $row['key']);
        }
    }

    public function testANormalFolderThatSomebodyMovedStaysWhereItIs(): void
    {
        $this->migrator()->migrate(false);
        $this->folders['sulu_event.locations']['parent'] = 45; // moved in the admin
        $this->log                                       = [];

        $result = $this->migrator()->migrate(false);

        $this->assertSame(0, $result['changed']);
        $this->assertSame(45, $this->folders['sulu_event.locations']['parent']);
    }

    public function testAMissingFolderIsCreatedAsANormalFolder(): void
    {
        unset($this->folders['sulu_event.locations']);

        $result = $this->migrator()->migrate(false);

        $this->assertSame(self::NORMAL, $this->folders['sulu_event.locations']['type']);
        $this->assertSame(36, $this->folders['sulu_event.locations']['parent']);
        $this->assertSame(['create'], $result['rows'][3]['actions']);
    }

    public function testAKeyThatIsStillASystemCollectionInTheConfigurationIsNotTouched(): void
    {
        $migrator = $this->migrator(['sulu_event' => ['meta_title' => ['en' => 'Events'], 'collections' => ['events' => ['meta_title' => ['en' => 'Events']]]]]);

        $this->assertSame(['sulu_event', 'sulu_event.events'], $migrator->blockedKeys());

        $result = $migrator->migrate(false);

        $this->assertSame(['sulu_event', 'sulu_event.events'], $result['blocked']);
        $this->assertSame(self::SYSTEM, $this->folders['sulu_event']['type']);
        $this->assertSame(self::SYSTEM, $this->folders['sulu_event.events']['type']);
        $this->assertSame(self::NORMAL, $this->folders['sulu_event.locations']['type'], 'what is not listed is migrated');
        $this->assertSame(0, $this->warmUps, 'Sulu would put the blocked ones back');
    }

    /**
     * @param array<string, mixed> $systemCollections
     */
    private function migrator(array $systemCollections = []): MediaFolderMigrator
    {
        $repository = $this->createStub(CollectionRepositoryInterface::class);
        $repository->method('findCollectionByKey')->willReturnCallback(fn (string $key): ?Collection => isset($this->folders[$key]) ? $this->entity($key) : null);

        $manager = $this->createStub(CollectionManagerInterface::class);
        $manager->method('save')->willReturnCallback(function (array $data): ApiCollection {
            $this->log[] = 'save ' . $data['key'];
            $id          = $data['id'] ?? $this->nextId++;
            if (!isset($data['id'])) { // with an id it only adds the title of another locale
                $this->folders[$data['key']] = ['id' => $id, 'type' => self::NORMAL, 'parent' => $data['parent'] ?? null];
            }
            $api = $this->createStub(ApiCollection::class);
            $api->method('getId')->willReturn($id);

            return $api;
        });
        $manager->method('move')->willReturnCallback(function (int $id, string $locale, ?int $destination): ApiCollection {
            $this->log[] = 'move ' . $id . ' -> ' . $destination;
            foreach ($this->folders as &$folder) {
                if ($folder['id'] === $id) {
                    $folder['parent'] = $destination;
                }
            }

            return $this->createStub(ApiCollection::class);
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getReference')->willReturnCallback(static fn (string $class, int $id): CollectionType => new CollectionType());

        $systemManager = $this->createStub(SystemCollectionManagerInterface::class);
        $systemManager->method('warmUp')->willReturnCallback(function (): void {
            ++$this->warmUps;
        });

        $resolver = new MediaFolderResolver($manager, $repository, MediaFolderConfig::normalize([]), ['id' => 1]);

        return new MediaFolderMigrator($resolver, $repository, $manager, $entityManager, $systemManager, $systemCollections, ['id' => 1]);
    }

    private function entity(string $key): Collection
    {
        $type = $this->createStub(CollectionType::class);
        $type->method('getKey')->willReturnCallback(fn (): string => $this->folders[$key]['type']);

        $collection = $this->createStub(Collection::class);
        $collection->method('getId')->willReturnCallback(fn (): int => $this->folders[$key]['id']);
        $collection->method('getType')->willReturn($type);
        $collection->method('getParent')->willReturnCallback(function () use ($key): ?Collection {
            $parent = $this->folders[$key]['parent'];
            if (null === $parent) {
                return null;
            }
            $entity = $this->createStub(Collection::class);
            $entity->method('getId')->willReturn($parent);

            return $entity;
        });
        $collection->method('setType')->willReturnCallback(function () use ($key, $collection): Collection {
            $this->log[]                 = 'type ' . $key;
            $this->folders[$key]['type'] = self::NORMAL;

            return $collection;
        });

        return $collection;
    }
}
