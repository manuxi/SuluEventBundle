<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Media;

use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Merges the folders of the bundle with the ones of the project (sulu_event.media_folders) and checks the result, so
 * that the resolver can rely on it: every folder has a title and a parent that exists, and there is no loop.
 *
 * @phpstan-type FolderMap array<string, array{parent: string, title: array<string, string>}>
 * @phpstan-type Normalized array{root: array{key: string, title: array<string, string>}, folders: FolderMap}
 */
final class MediaFolderConfig
{
    /** Key of the folder at the top (Media > Bundles). Other bundles of the author use the same key. */
    public const ROOT_KEY = 'bundles';

    public const KEY_BUNDLE    = 'sulu_event';
    public const KEY_EVENTS    = 'sulu_event.events';
    public const KEY_LOCATIONS = 'sulu_event.locations';

    private const ROOT_TITLE = ['en' => 'Bundles', 'de' => 'Bundles'];

    /** @var array<string, array{parent?: string, title: array<string, string>}> */
    private const BUNDLE_FOLDERS = [
        self::KEY_BUNDLE => [
            'title' => ['en' => 'Events', 'de' => 'Veranstaltungen'],
        ],
        self::KEY_EVENTS => [
            'parent' => self::KEY_BUNDLE,
            'title'  => ['en' => 'Own images', 'de' => 'Eigene Bilder'],
        ],
        self::KEY_LOCATIONS => [
            'parent' => self::KEY_BUNDLE,
            'title'  => ['en' => 'Locations', 'de' => 'Orte'],
        ],
    ];

    /**
     * @param array<string, mixed> $config the processed node sulu_event.media_folders
     *
     * @return Normalized
     */
    public static function normalize(array $config): array
    {
        $rootKey = mb_trim((string) ($config['root']['key'] ?? self::ROOT_KEY));
        $root    = [
            'key'   => $rootKey,
            'title' => self::mergeTitles(self::ROOT_TITLE, (array) ($config['root']['title'] ?? [])),
        ];
        if ('' === $rootKey) {
            throw new InvalidConfigurationException('sulu_event.media_folders.root.key must not be empty.');
        }

        $folders = [];
        foreach (array_merge(self::BUNDLE_FOLDERS, (array) ($config['folders'] ?? [])) as $key => $folder) {
            // the bundle brings the entry and the project may set it again: what the project sets wins, the rest stays
            $given                  = (array) (($config['folders'] ?? [])[$key] ?? []);
            $bundle                 = self::BUNDLE_FOLDERS[$key] ?? [];
            $folders[(string) $key] = [
                'parent' => (string) ($given['parent'] ?? $bundle['parent'] ?? $rootKey),
                'title'  => self::mergeTitles($bundle['title'] ?? [], (array) ($given['title'] ?? [])),
            ];
        }

        self::validate($root, $folders);

        return ['root' => $root, 'folders' => $folders];
    }

    /**
     * @param array<string, string> $defaults
     * @param array<string, string> $titles
     *
     * @return array<string, string>
     */
    private static function mergeTitles(array $defaults, array $titles): array
    {
        return array_replace($defaults, array_filter($titles, static fn ($title): bool => \is_string($title) && '' !== mb_trim($title)));
    }

    /**
     * @param array{key: string, title: array<string, string>} $root
     * @param FolderMap                                        $folders
     */
    private static function validate(array $root, array $folders): void
    {
        if ([] === $root['title']) {
            throw new InvalidConfigurationException('sulu_event.media_folders.root.title needs a title in at least one locale.');
        }

        foreach ($folders as $key => $folder) {
            if ('' === mb_trim($key)) {
                throw new InvalidConfigurationException('A key in sulu_event.media_folders.folders must not be empty.');
            }
            if ($key === $root['key']) {
                throw new InvalidConfigurationException(\sprintf('sulu_event.media_folders.folders: "%s" is the key of the root folder, give the folder another key.', $key));
            }
            if ([] === $folder['title']) {
                throw new InvalidConfigurationException(\sprintf('sulu_event.media_folders.folders.%s needs a title in at least one locale.', $key));
            }
            if ($folder['parent'] !== $root['key'] && !isset($folders[$folder['parent']])) {
                throw new InvalidConfigurationException(\sprintf('sulu_event.media_folders.folders.%s: the parent "%s" is neither the root folder "%s" nor a folder of this list.', $key, $folder['parent'], $root['key']));
            }
        }

        foreach (array_keys($folders) as $key) {
            $seen = [$key => true];
            for ($parent = $folders[$key]['parent']; $parent !== $root['key']; $parent = $folders[$parent]['parent']) {
                if (isset($seen[$parent])) {
                    throw new InvalidConfigurationException(\sprintf('sulu_event.media_folders.folders: the folder "%s" lies in itself (loop at "%s").', $key, $parent));
                }
                $seen[$parent] = true;
            }
        }
    }
}
