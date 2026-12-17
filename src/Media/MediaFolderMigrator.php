<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Media;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionRepositoryInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionType;
use Sulu\Component\Media\SystemCollections\SystemCollectionManagerInterface;

/**
 * Turns the system folders of the bundle into normal folders below Media > Bundles (the upgrade to the media folders
 * of sulu_event.media_folders):
 *
 *  - a folder that does not exist is created as a normal folder (the resolver does it, as it would on first use),
 *  - a folder of the type "system" becomes a normal folder and moves below the parent that is configured for it, with
 *    all its media and subfolders (they stay as they are; the ids of the media do not change),
 *  - a normal folder is left alone: it is migrated already, or somebody put it where it is on purpose.
 *
 * Running it again changes nothing. A key that sulu_media.system_collections still lists is not touched: Sulu would put
 * the folder back among the system folders the next time the cache is rebuilt.
 *
 * @phpstan-type Row array{key: string, id: int|null, actions: list<string>}
 * @phpstan-type Result array{rows: list<Row>, changed: int, blocked: list<string>}
 */
class MediaFolderMigrator
{
    private const DEFAULT_TYPE_KEY = 'collection.default';

    /**
     * @param array<string, mixed> $systemCollections the configuration sulu_media.system_collections
     * @param array<string, mixed> $defaultType       the type "default" of Sulu (parameter sulu_media.collection.type.default)
     */
    public function __construct(
        private readonly MediaFolderResolver $resolver,
        private readonly CollectionRepositoryInterface $collectionRepository,
        private readonly CollectionManagerInterface $collectionManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly ?SystemCollectionManagerInterface $systemCollectionManager = null,
        private readonly array $systemCollections = [],
        private readonly array $defaultType = ['id' => 1],
    ) {
    }

    /**
     * The keys of our folders that sulu_media.system_collections still lists (they have to be removed from there first).
     *
     * @return list<string>
     */
    public function blockedKeys(): array
    {
        $configured = $this->flatten($this->systemCollections);

        return array_values(array_filter(
            $this->resolver->keys(),
            static fn (string $key): bool => isset($configured[$key])
        ));
    }

    /**
     * @return Result
     */
    public function migrate(bool $dryRun): array
    {
        $blocked = $this->blockedKeys();
        $rows    = [];
        $changed = 0;

        foreach ($this->resolver->keys() as $key) {
            $row    = $this->handle($key, $dryRun, \in_array($key, $blocked, true));
            $rows[] = $row;
            $changed += [] === $row['actions'] ? 0 : 1;
        }

        if (!$dryRun && $changed > 0 && [] === $blocked) {
            // the list of the system folders is cached: without this the admin treats the old ids as system folders until the next cache:clear
            $this->systemCollectionManager?->warmUp();
        }

        return ['rows' => $rows, 'changed' => $changed, 'blocked' => $blocked];
    }

    /**
     * @return Row
     */
    private function handle(string $key, bool $dryRun, bool $blocked): array
    {
        $collection = $this->collectionRepository->findCollectionByKey($key);
        $titles     = $this->resolver->titles($key);
        $locale     = (string) array_key_first($titles);
        $parentKey  = $this->resolver->parentKey($key);

        if (null === $collection) {
            if ($blocked) {
                return ['key' => $key, 'id' => null, 'actions' => []];
            }

            return [
                'key'     => $key,
                'id'      => $dryRun ? null : $this->resolver->id($key),
                'actions' => ['create'],
            ];
        }

        $id      = (int) $collection->getId();
        $actions = [];
        if ($blocked || self::DEFAULT_TYPE_KEY === $collection->getType()->getKey()) {
            return ['key' => $key, 'id' => $id, 'actions' => []];
        }

        $actions[] = 'type: ' . $collection->getType()->getKey() . ' -> ' . self::DEFAULT_TYPE_KEY;
        if (!$dryRun) {
            $collection->setType($this->entityManager->getReference(CollectionType::class, (int) $this->defaultType['id']));
            $this->entityManager->flush();
        }

        $currentParent = $collection->getParent()?->getId();
        $wantedParent  = null                       === $parentKey ? null : ($dryRun ? $this->resolver->find($parentKey) : $this->resolver->id($parentKey));
        $parentIsNew   = null !== $parentKey && null === $wantedParent; // only in a dry run: the parent will be created
        if ($parentIsNew || $currentParent !== $wantedParent) {
            $actions[] = \sprintf(
                'move: %s -> %s',
                $currentParent ?? 'top level',
                null === $parentKey ? 'top level' : $parentKey . ($parentIsNew ? ' (new)' : ' (' . $wantedParent . ')')
            );
            if (!$dryRun) {
                $this->collectionManager->move($id, $locale, $wantedParent);
            }
        }

        return ['key' => $key, 'id' => $id, 'actions' => $actions];
    }

    /**
     * "sulu_event" => [..., "collections" => ["events" => [...]]] becomes ["sulu_event" => true, "sulu_event.events" => true],
     * as Sulu's SystemCollectionManager composes the keys.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, true>
     */
    private function flatten(array $config, string $namespace = ''): array
    {
        $keys = [];
        foreach ($config as $name => $item) {
            $key        = '' === $namespace ? (string) $name : $namespace . '.' . $name;
            $keys[$key] = true;
            if (\is_array($item) && \is_array($item['collections'] ?? null)) {
                $keys += $this->flatten($item['collections'], $key);
            }
        }

        return $keys;
    }
}
