<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Sitemap;

use Doctrine\ORM\Query;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Sitemap\EventSitemapProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapUrl;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Content\Domain\Model\DimensionContentInterface;

class EventSitemapProviderTest extends TestCase
{
    private const UUID = '019bf796-423c-7e1f-969c-5c4ece5e9b73';

    private EventSitemapProvider $provider;
    private EntityManagerInterface $entityManager;
    private WebspaceManagerInterface $webspaceManager;
    private EntityRepository $repository;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->webspaceManager = $this->createMock(WebspaceManagerInterface::class);
        $this->repository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')->with(Event::class)->willReturn($this->repository);

        $this->provider = new EventSitemapProvider(
            $this->entityManager,
            $this->webspaceManager,
            'dev'
        );
    }

    public function testBuild(): void
    {
        $result = $this->buildSitemap(
            [['uuid' => self::UUID, 'locale' => 'en', 'slug' => '/event-1', 'lastModified' => new \DateTime('2023-01-01')]],
            [['uuid' => self::UUID, 'locale' => 'de', 'slug' => '/event-1-de']],
        );

        $this->assertCount(1, $result);
        $sitemapUrl = $result[0];

        $this->assertEquals('https://example.com/event-1', $sitemapUrl->getLoc());
        $this->assertEquals('en', $sitemapUrl->getLocale());

        $alternateLinks = $sitemapUrl->getAlternateLinks();
        $this->assertCount(2, $alternateLinks);
        $this->assertEquals('en', $alternateLinks['en']->getLocale());
        $this->assertEquals('https://example.com/event-1', $alternateLinks['en']->getHref());
        $this->assertEquals('de', $alternateLinks['de']->getLocale());
        $this->assertEquals('https://example.de/event-1-de', $alternateLinks['de']->getHref());
    }

    public function testEachAlternateGetsTheDomainOfItsOwnLanguage(): void
    {
        $result = $this->buildSitemap(
            [['uuid' => self::UUID, 'locale' => 'en', 'slug' => '/insights/conference', 'lastModified' => null]],
            [
                ['uuid' => self::UUID, 'locale' => 'de', 'slug' => '/einblicke/konferenz'],
                ['uuid' => self::UUID, 'locale' => 'nl', 'slug' => '/inzichten/conferentie'],
            ],
        );

        $hrefs = \array_map(static fn ($link) => $link->getHref(), $result[0]->getAlternateLinks());

        $this->assertSame([
            'en' => 'https://example.com/insights/conference',
            'de' => 'https://example.de/einblicke/konferenz',
            'nl' => 'https://example.nl/inzichten/conferentie',
        ], $hrefs);
    }

    public function testTheUrlsAreResolvedForTheWebspaceOfTheRequestedHost(): void
    {
        $calls = [];
        $this->buildSitemap(
            [['uuid' => self::UUID, 'locale' => 'en', 'slug' => '/event-1', 'lastModified' => null]],
            [['uuid' => self::UUID, 'locale' => 'de', 'slug' => '/event-1-de']],
            $calls,
        );

        $this->assertSame([
            ['/event-1', 'dev', 'en', 'example', 'example.com', 'https'],
            ['/event-1-de', 'dev', 'de', 'example', 'example.com', 'https'],
        ], $calls);
    }

    public function testALanguageWithoutPortalIsNoAlternate(): void
    {
        $result = $this->buildSitemap(
            [['uuid' => self::UUID, 'locale' => 'en', 'slug' => '/event-1', 'lastModified' => null]],
            [['uuid' => self::UUID, 'locale' => 'fr', 'slug' => '/evenement-1']],
        );

        $this->assertSame(['en'], \array_keys($result[0]->getAlternateLinks()));
    }

    public function testAnEventWithoutUrlIsLeftOut(): void
    {
        $result = $this->buildSitemap(
            [
                ['uuid' => self::UUID, 'locale' => 'en', 'slug' => '', 'lastModified' => null],
                ['uuid' => self::UUID, 'locale' => 'fr', 'slug' => '/evenement-1', 'lastModified' => null],
            ],
            [],
        );

        $this->assertSame([], $result);
    }

    public function testTheAlternatesOnlyComeFromLiveContent(): void
    {
        $parameters = [];
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $queryBuilder->method('leftJoin')->willReturnSelf();
        $queryBuilder->method('andWhere')->willReturnSelf();
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('orderBy')->willReturnSelf();
        $queryBuilder->method('setFirstResult')->willReturnSelf();
        $queryBuilder->method('setMaxResults')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);
        $queryBuilder->method('setParameter')->willReturnCallback(function (string $name, mixed $value) use (&$parameters, $queryBuilder) {
            $parameters[] = [$name, $value];

            return $queryBuilder;
        });
        $query->method('getResult')->willReturn([]);
        $this->repository->method('createQueryBuilder')->willReturn($queryBuilder);
        $this->mockPortal();

        $this->provider->build(1, 'https', 'example.com');

        $stages = \array_values(\array_filter($parameters, static fn (array $parameter) => 'stage' === $parameter[0]));
        $this->assertCount(2, $stages, 'the event query and the alternate query each filter the stage');
        foreach ($stages as $stage) {
            $this->assertSame(DimensionContentInterface::STAGE_LIVE, $stage[1]);
        }
    }

    /**
     * @param list<array<string, mixed>> $events
     * @param list<array<string, mixed>> $alternates
     * @param list<array<mixed>>         $urlCalls
     *
     * @return SitemapUrl[]
     */
    private function buildSitemap(array $events, array $alternates, array &$urlCalls = []): array
    {
        $this->mockPortal();

        // one domain per language, like example.de / example.com / example.nl
        $this->webspaceManager->method('findUrlByResourceLocator')->willReturnCallback(
            function (?string $slug, ?string $environment, string $locale, ?string $webspaceKey, ?string $domain, ?string $scheme) use (&$urlCalls): ?string {
                $urlCalls[] = [$slug, $environment, $locale, $webspaceKey, $domain, $scheme];
                $hosts = ['en' => 'example.com', 'de' => 'example.de', 'nl' => 'example.nl'];

                return isset($hosts[$locale]) ? $scheme.'://'.$hosts[$locale].$slug : null;
            }
        );

        $eventQueryBuilder = $this->createMock(QueryBuilder::class);
        $eventQuery = $this->createMock(Query::class);
        $eventQueryBuilder->method('leftJoin')->willReturnSelf();
        $eventQueryBuilder->method('setParameter')->willReturnSelf();
        $eventQueryBuilder->method('andWhere')->willReturnSelf();
        $eventQueryBuilder->method('select')->willReturnSelf();
        $eventQueryBuilder->method('orderBy')->willReturnSelf();
        $eventQueryBuilder->method('setFirstResult')->willReturnSelf();
        $eventQueryBuilder->method('setMaxResults')->willReturnSelf();
        $eventQueryBuilder->method('getQuery')->willReturn($eventQuery);
        $eventQuery->method('getResult')->willReturn($events);

        $alternateQueryBuilder = $this->createMock(QueryBuilder::class);
        $alternateQuery = $this->createMock(Query::class);
        $alternateQueryBuilder->method('leftJoin')->willReturnSelf();
        $alternateQueryBuilder->method('setParameter')->willReturnSelf();
        $alternateQueryBuilder->method('andWhere')->willReturnSelf();
        $alternateQueryBuilder->method('select')->willReturnSelf();
        $alternateQueryBuilder->method('getQuery')->willReturn($alternateQuery);
        $alternateQuery->method('getResult')->willReturn($alternates);

        $this->repository->expects($this->exactly(2))->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($eventQueryBuilder, $alternateQueryBuilder);

        return $this->provider->build(1, 'https', 'example.com');
    }

    private function mockPortal(): void
    {
        $portalInfo = $this->createMock(PortalInformation::class);
        $portalInfo->method('getLocale')->willReturn('en');
        $portalInfo->method('getWebspaceKey')->willReturn('example');

        $this->webspaceManager->method('findPortalInformationsByHostIncludingSubdomains')
            ->willReturn([$portalInfo]);
    }

    public function testGetAlias(): void
    {
        $this->assertEquals('events', $this->provider->getAlias());
    }

    public function testPastEventsStayInTheSitemapByDefault(): void
    {
        $queryBuilder = $this->prepareCountQuery();
        $conditions = [];
        $queryBuilder->method('andWhere')->willReturnCallback(function (string $condition) use (&$conditions, $queryBuilder) {
            $conditions[] = $condition;

            return $queryBuilder;
        });

        $this->provider->getMaxPage('http', 'localhost');

        $this->assertNotSame([], $conditions);
        foreach ($conditions as $condition) {
            $this->assertStringNotContainsString('sitemapPastLimit', $condition);
        }
    }

    public function testPastEventsCanBeLeftOutAfterSomeDays(): void
    {
        $provider = new EventSitemapProvider($this->entityManager, $this->webspaceManager, 'dev', 30);
        $queryBuilder = $this->prepareCountQuery();

        $conditions = [];
        $queryBuilder->method('andWhere')->willReturnCallback(function (string $condition) use (&$conditions, $queryBuilder) {
            $conditions[] = $condition;

            return $queryBuilder;
        });
        $limits = [];
        $queryBuilder->method('setParameter')->willReturnCallback(function (string $name, mixed $value) use (&$limits, $queryBuilder) {
            $limits[$name] = $value;

            return $queryBuilder;
        });

        $provider->getMaxPage('http', 'localhost');

        $this->assertContains(
            'dimensionContent.startDate IS NULL OR COALESCE(dimensionContent.endDate, dimensionContent.startDate) >= :sitemapPastLimit',
            $conditions
        );
        $this->assertEquals(new \DateTimeImmutable('today -30 days'), $limits['sitemapPastLimit']);
    }

    private function prepareCountQuery(): QueryBuilder&\PHPUnit\Framework\MockObject\MockObject
    {
        $portalInfo = $this->createMock(PortalInformation::class);
        $portalInfo->method('getLocale')->willReturn('en');
        $this->webspaceManager->method('findPortalInformationsByHostIncludingSubdomains')->willReturn([$portalInfo]);

        $query = $this->createMock(Query::class);
        $query->method('getSingleScalarResult')->willReturn(1);
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('leftJoin')->willReturnSelf();
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);
        $this->repository->method('createQueryBuilder')->willReturn($queryBuilder);

        return $queryBuilder;
    }

    public function testGetMaxPage(): void
    {
        $portalInfo = $this->createMock(PortalInformation::class);
        $portalInfo->method('getLocale')->willReturn('en');

        $this->webspaceManager->method('findPortalInformationsByHostIncludingSubdomains')
            ->willReturn([$portalInfo]);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $queryBuilder->method('leftJoin')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('andWhere')->willReturnSelf();
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->repository->method('createQueryBuilder')->willReturn($queryBuilder);

        $query->method('getSingleScalarResult')->willReturn(150);

        $maxPage = $this->provider->getMaxPage('http', 'localhost');

        $this->assertEquals(1, $maxPage);
    }
}