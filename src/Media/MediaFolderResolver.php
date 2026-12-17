<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Media;

use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\MediaBundle\Entity\CollectionRepositoryInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Finds the folders of the media library the bundle needs (and the project registered in sulu_event.media_folders)
 * by their key and creates a missing one as a normal folder.
 *
 * Normal folders, not system folders: an editor can upload into them, move, rename and replace in the admin. Sulu puts
 * a system folder back into its place every time the cache is rebuilt, so one could not change them. The key sticks to
 * the folder (column collection_key), whatever its name and place are.
 *
 * @phpstan-import-type Normalized from MediaFolderConfig
 */
class MediaFolderResolver implements ResetInterface
{
    /** @var array<string, int> */
    private array $ids = [];

    /**
     * @param Normalized           $config      the processed and merged sulu_event.media_folders (MediaFolderConfig::normalize)
     * @param array<string, mixed> $defaultType the type "default" of Sulu (parameter sulu_media.collection.type.default)
     */
    public function __construct(
        private readonly CollectionManagerInterface $collectionManager,
        private readonly CollectionRepositoryInterface $collectionRepository,
        private readonly array $config,
        private readonly array $defaultType = ['id' => 1],
    ) {
    }

    /**
     * The id of the folder; a missing folder is created (below its parent, which is created first, too).
     *
     * @throws \InvalidArgumentException if the key is not configured and there is no folder with it
     */
    public function id(string $key): int
    {
        return $this->ids[$key] ??= $this->find($key) ?? $this->create($key);
    }

    /**
     * The id of the folder or null; creates nothing. A folder that is not configured is found as well, as long as it
     * has the key (all folders have one column for it, whatever their type is).
     */
    public function find(string $key): ?int
    {
        if (isset($this->ids[$key])) {
            return $this->ids[$key];
        }

        $collection = $this->collectionRepository->findCollectionByKey($key);

        return null === $collection ? null : $this->ids[$key] = (int) $collection->getId();
    }

    public function has(string $key): bool
    {
        return $key === $this->config['root']['key'] || isset($this->config['folders'][$key]);
    }

    /**
     * All keys the bundle and the project registered, the folders above their children.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        $keys   = [$this->config['root']['key']];
        $todo   = array_keys($this->config['folders']);
        $placed = [$this->config['root']['key'] => true];
        while ([] !== $todo) {
            $rest = [];
            foreach ($todo as $key) {
                if (isset($placed[$this->config['folders'][$key]['parent']])) {
                    $keys[]       = $key;
                    $placed[$key] = true;
                } else {
                    $rest[] = $key;
                }
            }
            if (\count($rest) === \count($todo)) {
                break; // cannot happen after MediaFolderConfig::normalize(); no endless loop in any case
            }
            $todo = $rest;
        }

        return $keys;
    }

    /**
     * The key of the folder the given one lies in; null for the root folder.
     */
    public function parentKey(string $key): ?string
    {
        return $this->config['folders'][$key]['parent'] ?? null;
    }

    /**
     * Titles per locale as configured (used when a folder is created).
     *
     * @return array<string, string>
     */
    public function titles(string $key): array
    {
        return $key === $this->config['root']['key']
            ? $this->config['root']['title']
            : ($this->config['folders'][$key]['title'] ?? []);
    }

    public function reset(): void
    {
        $this->ids = [];
    }

    private function create(string $key): int
    {
        if (!$this->has($key)) {
            throw new \InvalidArgumentException(\sprintf('There is no media folder with the key "%s". Known keys: %s. Register more in sulu_event.media_folders.folders.', $key, implode(', ', $this->keys())));
        }

        $parentKey = $this->parentKey($key);
        $parentId  = null === $parentKey ? null : $this->id($parentKey);

        $titles  = $this->titles($key);
        $locales = array_keys($titles);
        $first   = (string) array_shift($locales);

        $data = ['title' => $titles[$first], 'key' => $key, 'type' => $this->defaultType, 'locale' => $first];
        if (null !== $parentId) {
            $data['parent'] = $parentId;
        }
        $id = (int) $this->collectionManager->save($data)->getId();

        foreach ($locales as $locale) {
            $this->collectionManager->save(['title' => $titles[$locale], 'key' => $key, 'locale' => $locale, 'id' => $id]);
        }

        return $id;
    }
}
