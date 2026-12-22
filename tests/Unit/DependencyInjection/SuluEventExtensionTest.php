<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\DependencyInjection;

use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use Manuxi\SuluEventBundle\Controller\Website\FeedController;
use Manuxi\SuluEventBundle\Dashboard\OpenEventsProvider;
use Manuxi\SuluEventBundle\DependencyInjection\SuluEventExtension;
use Manuxi\SuluEventBundle\Repository\EventDimensionContentRepository;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use Manuxi\SuluEventBundle\Repository\LocationRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

class SuluEventExtensionTest extends TestCase
{
    /**
     * @dataProvider provideGeneratedRepositoryServiceIds
     */
    public function testLoadAliasesGeneratedRepositoryServiceToFqcnRepository(string $serviceId, string $repositoryClass): void
    {
        $container = new ContainerBuilder();
        $extension = new SuluEventExtension();

        $extension->load([], $container);

        // Sulu's PersistenceExtensionTrait::configurePersistence() generates a Definition
        // for this service id with a (EntityManager, ClassMetadata) constructor signature,
        // which does not match our ServiceEntityRepository-based repositories and would
        // fail `bin/console lint:container`. It must be replaced by an alias instead.
        self::assertFalse(
            $container->hasDefinition($serviceId),
            \sprintf('Service "%s" must not keep the broken generated Definition.', $serviceId)
        );

        self::assertTrue($container->hasAlias($serviceId));

        $alias = $container->getAlias($serviceId);
        self::assertSame($repositoryClass, (string) $alias);
        self::assertTrue($alias->isPublic());
    }

    public function testFeedControllerReceivesTheContainerSoAbstractControllerHelpersWork(): void
    {
        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([], $container);

        $setters = array_column($container->getDefinition(FeedController::class)->getMethodCalls(), 0);

        self::assertContains('setContainer', $setters, 'A second definition without setContainer breaks the RSS/Atom feed ("has no container set").');
    }

    public function testTheOpenDraftsProviderIsLoadedWithADashboardThatHasTheExtensionPoint(): void
    {
        if (!interface_exists(OpenItemsProviderInterface::class)) {
            self::markTestSkipped('The installed dashboard bundle has no OpenItemsProviderInterface.');
        }

        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([], $container);

        self::assertTrue($container->hasDefinition(OpenEventsProvider::class));
        self::assertTrue($container->getDefinition(OpenEventsProvider::class)->isAutoconfigured(), 'autoconfiguration tags it for the tile');
    }

    public function testTimezoneDefaultsToNullSoThePhpDefaultApplies(): void
    {
        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([], $container);

        self::assertTrue($container->hasParameter('sulu_event.timezone'));
        self::assertNull($container->getParameter('sulu_event.timezone'));
    }

    public function testListDateFormatDefaultsToTimeLabelsLikeTheShippedConfig(): void
    {
        $container = new ContainerBuilder();
        (new SuluEventExtension())->load([], $container);

        self::assertSame('time_labels', $container->getParameter('sulu_event.list_date_format'));
    }

    public function testTimezoneCanBeConfigured(): void
    {
        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([['timezone' => 'America/New_York']], $container);

        self::assertSame('America/New_York', $container->getParameter('sulu_event.timezone'));
    }

    public function testCategoryRootAndSitemapDefaultsChangeNothing(): void
    {
        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([], $container);

        self::assertNull($container->getParameter('sulu_event.category_root'));
        self::assertNull($container->getParameter('sulu_event.sitemap.hide_past_after_days'));
    }

    public function testCategoryRootAndSitemapCanBeConfigured(): void
    {
        $container = new ContainerBuilder();

        (new SuluEventExtension())->load([['category_root' => 'event-topics', 'sitemap' => ['hide_past_after_days' => 90]]], $container);

        self::assertSame('event-topics', $container->getParameter('sulu_event.category_root'));
        self::assertSame(90, $container->getParameter('sulu_event.sitemap.hide_past_after_days'));
    }

    public function testNegativeSitemapDaysAreRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new SuluEventExtension())->load([['sitemap' => ['hide_past_after_days' => -1]]], new ContainerBuilder());
    }

    public function testInvalidTimezoneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('is not a valid IANA timezone');

        (new SuluEventExtension())->load([['timezone' => 'Mars/Olympus_Mons']], new ContainerBuilder());
    }

    public function testPrependKeepsTheDefaultLocaleOfTheProject(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'framework';
            }
        });
        // the project's config/packages are loaded before the bundles prepend theirs
        $container->loadFromExtension('framework', ['default_locale' => 'de']);

        (new SuluEventExtension())->prepend($container);

        $configs = $container->getExtensionConfig('framework');
        $projectConfig = array_pop($configs);

        self::assertSame(['default_locale' => 'de'], $projectConfig, 'the project config comes last and wins');

        $paths = [];
        foreach ($configs as $config) {
            self::assertArrayNotHasKey('default_locale', $config, 'the bundle must not set the default locale');
            foreach ($config['translator']['paths'] ?? [] as $path) {
                $paths[] = realpath($path);
            }
        }
        self::assertContains(realpath(\dirname(__DIR__, 3) . '/src/Resources/translations'), $paths, 'the bundle still adds its translations');
    }

    public function testRouteSchemaOptionWithoutEffectIsGone(): void
    {
        $container = new ContainerBuilder();
        (new SuluEventExtension())->load([], $container);
        self::assertFalse($container->hasParameter('sulu_event.routing.route_schema'));

        $this->expectException(InvalidConfigurationException::class);
        (new SuluEventExtension())->load([['routing' => ['route_schema' => '/{object.getTitle()}']]], new ContainerBuilder());
    }

    /**
     * @return iterable<string, array{0: string, 1: class-string}>
     */
    public static function provideGeneratedRepositoryServiceIds(): iterable
    {
        yield 'event' => ['sulu.repository.event', EventRepository::class];
        yield 'event_dimension_content' => ['sulu.repository.event_dimension_content', EventDimensionContentRepository::class];
        yield 'location' => ['sulu.repository.location', LocationRepository::class];
    }
}
