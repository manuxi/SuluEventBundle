<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Media;

use Manuxi\SuluEventBundle\Media\MediaFolderConfig;
use Manuxi\SuluEventBundle\Media\MediaFolderResolver;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Api\Collection as ApiCollection;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\MediaBundle\Entity\CollectionRepositoryInterface;

class MediaFolderResolverTest extends TestCase
{
    /** @var array<string, int> key => id of the folders that exist */
    private array $existing = [];

    /** @var list<array<string, mixed>> what was saved */
    private array $saved = [];

    private int $nextId = 100;

    public function testAnExistingFolderIsFoundByItsKeyAndNothingIsCreated(): void
    {
        $this->existing = ['sulu_event.events' => 37];

        $this->assertSame(37, $this->resolver()->id('sulu_event.events'));
        $this->assertSame([], $this->saved);
    }

    public function testAMissingFolderIsCreatedAsANormalFolderBelowItsParentWhichIsCreatedFirst(): void
    {
        $resolver = $this->resolver();

        $id = $resolver->id('sulu_event.events');

        $this->assertSame(102, $id);
        // the root folder first, then the folder of the bundle, then the folder itself: each one first in its own locale
        $firstOfEach = array_values(array_filter($this->saved, static fn (array $data): bool => !isset($data['id'])));
        $this->assertSame(['bundles', 'sulu_event', 'sulu_event.events'], array_column($firstOfEach, 'key'));
        $this->assertArrayNotHasKey('parent', $firstOfEach[0], 'the root folder is on the top level');
        $this->assertSame(100, $firstOfEach[1]['parent']);
        $this->assertSame(101, $firstOfEach[2]['parent']);
        foreach ($firstOfEach as $data) {
            $this->assertSame(['id' => 1], $data['type'], 'a normal folder, not a system folder');
        }
    }

    public function testEveryLocaleGetsItsTitle(): void
    {
        $this->resolver()->id('sulu_event.locations');

        $titles = [];
        foreach ($this->saved as $data) {
            if ('sulu_event.locations' === $data['key']) {
                $titles[$data['locale']] = $data['title'];
            }
        }
        $this->assertSame(['en' => 'Locations', 'de' => 'Orte'], $titles);
        $this->assertCount(1, array_filter($this->saved, static fn (array $data): bool => 'sulu_event.locations' === $data['key'] && isset($data['id'])), 'the second locale updates the folder, it does not create another one');
    }

    public function testTheIdIsKeptForTheRequest(): void
    {
        $resolver = $this->resolver();

        $this->assertSame($resolver->id('sulu_event.events'), $resolver->id('sulu_event.events'));
        $this->assertCount(2 * 3, $this->saved, 'three folders, two locales each, once');
    }

    public function testResetForgetsTheIds(): void
    {
        $resolver       = $this->resolver();
        $this->existing = ['sulu_event.events' => 5];
        $this->assertSame(5, $resolver->id('sulu_event.events'));

        $this->existing = ['sulu_event.events' => 6];
        $resolver->reset();

        $this->assertSame(6, $resolver->id('sulu_event.events'));
    }

    public function testAFolderThatIsNotConfiguredIsFoundButNeverCreated(): void
    {
        $this->existing = ['made.by.hand' => 77];
        $resolver       = $this->resolver();

        $this->assertSame(77, $resolver->id('made.by.hand'));
        $this->assertNull($resolver->find('nothing.here'));
        $this->assertSame([], $this->saved, 'find() creates nothing');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"nothing.here"');
        $resolver->id('nothing.here');
    }

    public function testKeysComeParentFirstAndTitlesAreListed(): void
    {
        $resolver = $this->resolver(['folders' => [
            'events.cards' => ['parent' => 'sulu_event', 'title' => ['de' => 'Karten']],
            'a_first'      => ['parent' => 'z_last', 'title' => ['en' => 'A']],
            'z_last'       => ['title' => ['en' => 'Z']],
        ]]);

        $keys = $resolver->keys();

        $this->assertSame('bundles', $keys[0]);
        $this->assertLessThan(array_search('sulu_event.events', $keys, true), array_search('sulu_event', $keys, true));
        $this->assertLessThan(array_search('a_first', $keys, true), array_search('z_last', $keys, true));
        $this->assertCount(7, $keys);
        $this->assertSame(['de' => 'Karten'], $resolver->titles('events.cards'));
        $this->assertSame('sulu_event', $resolver->parentKey('events.cards'));
        $this->assertNull($resolver->parentKey('bundles'));
        $this->assertTrue($resolver->has('events.cards'));
        $this->assertFalse($resolver->has('events.venues'));
    }

    /**
     * @param array<string, mixed> $config the part under sulu_event.media_folders
     */
    private function resolver(array $config = []): MediaFolderResolver
    {
        $repository = $this->createStub(CollectionRepositoryInterface::class);
        $repository->method('findCollectionByKey')->willReturnCallback(function (string $key): ?Collection {
            if (!isset($this->existing[$key])) {
                return null;
            }
            $collection = $this->createStub(Collection::class);
            $collection->method('getId')->willReturn($this->existing[$key]);

            return $collection;
        });

        $manager = $this->createStub(CollectionManagerInterface::class);
        $manager->method('save')->willReturnCallback(function (array $data): ApiCollection {
            $this->saved[]                = $data;
            $id                           = $data['id'] ?? $this->nextId++;
            $this->existing[$data['key']] = $id;
            $api                          = $this->createStub(ApiCollection::class);
            $api->method('getId')->willReturn($id);

            return $api;
        });

        return new MediaFolderResolver($manager, $repository, MediaFolderConfig::normalize($config), ['id' => 1]);
    }
}
