<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Media;

use Manuxi\SuluEventBundle\DependencyInjection\SuluEventExtension;
use Manuxi\SuluEventBundle\Media\MediaFolderConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

class MediaFolderConfigTest extends TestCase
{
    public function testTheBundleBringsItsFoldersBelowTheRootFolder(): void
    {
        $config = MediaFolderConfig::normalize([]);

        $this->assertSame('bundles', $config['root']['key']);
        $this->assertSame(['sulu_event', 'sulu_event.events', 'sulu_event.locations'], array_keys($config['folders']));
        $this->assertSame('bundles', $config['folders']['sulu_event']['parent']);
        $this->assertSame('sulu_event', $config['folders']['sulu_event.events']['parent']);
        $this->assertSame('sulu_event', $config['folders']['sulu_event.locations']['parent']);
        $this->assertSame('Veranstaltungen', $config['folders']['sulu_event']['title']['de']);
        $this->assertSame('Events', $config['folders']['sulu_event']['title']['en']);
    }

    public function testAProjectAddsFoldersWithAnyKey(): void
    {
        $config = MediaFolderConfig::normalize(['folders' => [
            'events.cards' => ['parent' => 'sulu_event', 'title' => ['de' => 'Karten', 'en' => 'Cards']],
            'my-folder'    => ['title' => ['en' => 'Mine']],
        ]]);

        $this->assertSame('sulu_event', $config['folders']['events.cards']['parent']);
        $this->assertSame(['de' => 'Karten', 'en' => 'Cards'], $config['folders']['events.cards']['title']);
        $this->assertSame('bundles', $config['folders']['my-folder']['parent'], 'no parent: the root folder');
        $this->assertCount(5, $config['folders']);
    }

    public function testAProjectChangesOneThingOfABundleFolderAndTheRestStays(): void
    {
        $config = MediaFolderConfig::normalize(['folders' => [
            'sulu_event.events' => ['title' => ['de' => 'Bilder']],
        ]]);

        $this->assertSame('sulu_event', $config['folders']['sulu_event.events']['parent'], 'the parent of the bundle stays');
        $this->assertSame(['en' => 'Own images', 'de' => 'Bilder'], $config['folders']['sulu_event.events']['title']);

        $moved = MediaFolderConfig::normalize(['folders' => ['sulu_event.locations' => ['parent' => 'bundles']]]);
        $this->assertSame('bundles', $moved['folders']['sulu_event.locations']['parent']);
        $this->assertSame('Orte', $moved['folders']['sulu_event.locations']['title']['de']);
    }

    public function testTheRootFolderCanBeRenamedAndGetAnotherKey(): void
    {
        $config = MediaFolderConfig::normalize(['root' => ['key' => 'my_bundles', 'title' => ['de' => 'Bundle-Medien']]]);

        $this->assertSame('my_bundles', $config['root']['key']);
        $this->assertSame(['en' => 'Bundles', 'de' => 'Bundle-Medien'], $config['root']['title']);
        $this->assertSame('my_bundles', $config['folders']['sulu_event']['parent']);
    }

    public function testAParentThatDoesNotExistIsAnError(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('the parent "nowhere"');

        MediaFolderConfig::normalize(['folders' => ['a' => ['parent' => 'nowhere', 'title' => ['en' => 'A']]]]);
    }

    public function testALoopIsAnError(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('lies in itself');

        MediaFolderConfig::normalize(['folders' => [
            'a' => ['parent' => 'b', 'title' => ['en' => 'A']],
            'b' => ['parent' => 'a', 'title' => ['en' => 'B']],
        ]]);
    }

    public function testAFolderNeedsATitle(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('folders.a needs a title');

        MediaFolderConfig::normalize(['folders' => ['a' => ['parent' => 'sulu_event']]]);
    }

    public function testABlankTitleDoesNotCount(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        MediaFolderConfig::normalize(['folders' => ['a' => ['title' => ['en' => ' ']]]]);
    }

    public function testAFolderCannotHaveTheKeyOfTheRoot(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('key of the root folder');

        MediaFolderConfig::normalize(['folders' => ['bundles' => ['title' => ['en' => 'Again']]]]);
    }

    public function testTheExtensionKeepsKeysWithADashAndSetsTheParameter(): void
    {
        $container = new ContainerBuilder();
        (new SuluEventExtension())->load([['media_folders' => ['folders' => ['my-folder' => ['title' => ['en' => 'Mine']]]]]], $container);

        $config = $container->getParameter('sulu_event.media_folders');

        $this->assertArrayHasKey('my-folder', $config['folders']);
        $this->assertArrayHasKey('sulu_event.events', $config['folders']);
    }

    public function testTheBundleNoLongerRegistersSystemCollections(): void
    {
        $container = new ContainerBuilder();
        foreach (['sulu_media', 'framework'] as $alias) {
            $container->registerExtension(new class($alias) extends Extension {
                public function __construct(private readonly string $alias)
                {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        (new SuluEventExtension())->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('sulu_media'), 'system_collections would put the folders back among the system folders');
    }
}
