<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Import\Resolver;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluEventBundle\Import\Resolver\MediaResolver;
use Manuxi\SuluEventBundle\Media\MediaFolderResolver;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Bundle\MediaBundle\Entity\Media;

/**
 * Placeholder folders: a media is a placeholder if it lies in a media folder of the list or below one.
 */
class MediaResolverFoldersTest extends TestCase
{
    public function testMediaInTheFolderOrBelowIt(): void
    {
        $resolver = $this->resolver(['events.cards' => 10, 'events.other' => 11]);

        $this->assertTrue($resolver->isInFolders(1, ['events.cards']), 'directly in the folder');
        $this->assertTrue($resolver->isInFolders(2, ['events.cards']), 'in a folder below it');
        $this->assertFalse($resolver->isInFolders(3, ['events.cards']), 'in another folder');
        $this->assertTrue($resolver->isInFolders(3, ['events.cards', 'events.other']));
        $this->assertFalse($resolver->isInFolders(4, ['events.cards']), 'no such media');
    }

    public function testUnknownKeyOrNothingConfiguredIsNoPlaceholder(): void
    {
        $resolver = $this->resolver(['events.cards' => 10]);

        $this->assertFalse($resolver->isInFolders(1, ['does.not.exist']));
        $this->assertFalse($resolver->isInFolders(1, []));
        $this->assertFalse((new MediaResolver($this->createStub(EntityManagerInterface::class)))->isInFolders(1, ['events.cards']), 'without the folder service');
    }

    public function testTheOldNameStillWorks(): void
    {
        $this->assertTrue($this->resolver(['events.cards' => 10])->isInSystemCollections(1, ['events.cards']));
    }

    /**
     * @param array<string, int> $folders key => id
     */
    private function resolver(array $folders): MediaResolver
    {
        // media 1 in folder 10, media 2 in folder 20 below 10, media 3 in folder 11
        $top   = $this->collection(10, null);
        $below = $this->collection(20, $top);
        $other = $this->collection(11, null);

        $media = [1 => $this->media($top), 2 => $this->media($below), 3 => $this->media($other)];

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturnCallback(static fn (string $class, int $id): ?Media => $media[$id] ?? null);

        $mediaFolders = $this->createStub(MediaFolderResolver::class);
        $mediaFolders->method('find')->willReturnCallback(static fn (string $key): ?int => $folders[$key] ?? null);

        return new MediaResolver($entityManager, $mediaFolders);
    }

    private function collection(int $id, ?Collection $parent): Collection
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('getId')->willReturn($id);
        $collection->method('getParent')->willReturn($parent);

        return $collection;
    }

    private function media(Collection $collection): Media
    {
        $media = $this->createStub(Media::class);
        $media->method('getCollection')->willReturn($collection);

        return $media;
    }
}
