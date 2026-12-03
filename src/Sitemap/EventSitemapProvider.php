<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Sitemap;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Manuxi\SuluEventBundle\Entity\Event;
use Sulu\Bundle\WebsiteBundle\Sitemap\Sitemap;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapAlternateLink;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapProviderInterface;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapUrl;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\PortalInformation;
use Sulu\Content\Domain\Model\DimensionContentInterface;

class EventSitemapProvider implements SitemapProviderInterface
{
    public const PAGE_SIZE = 10000;

    private EntityRepository $entityRepository;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WebspaceManagerInterface $webspaceManager,
        private string $environment,
        private ?int $hidePastAfterDays = null,
    ) {
        $this->entityRepository = $this->entityManager->getRepository(Event::class);
    }

    public function build($page, $scheme, $host): array
    {
        $portalInformation = $this->getPortalInformationFromHost($host);
        $locale = $portalInformation?->getLocale();

        if (!$locale) {
            return [];
        }

        $webspaceKey = $portalInformation->getWebspaceKey();

        $offset = ($page - 1) * self::PAGE_SIZE;
        $events = $this->findEvents($locale, self::PAGE_SIZE, $offset);

        $alternateRoutes = $this->getAlternateRoutes($locale);

        $result = [];
        foreach ($events as $eventData) {
            $eventId = (string) $eventData['uuid'];
            $eventLocale = $eventData['locale'];
            $slug = $eventData['slug'];
            $lastModified = $eventData['lastModified'];

            if (empty($slug)) {
                continue;
            }

            // Each language has its own portal URL: with one domain per language the host of the
            // requested sitemap only fits its own language, so Sulu resolves the URL per locale.
            $url = $this->webspaceManager->findUrlByResourceLocator($slug, $this->environment, $eventLocale, $webspaceKey, $host, $scheme);
            if (!$url) {
                continue;
            }

            $sitemapUrl = new SitemapUrl(
                $url,
                $eventLocale,
                $eventLocale,
                $lastModified,
            );

            // The alternate query only returns live rows, so a language without a published version gets no link.
            foreach ($alternateRoutes[$eventId] ?? [] as $alternateLocale => $alternateSlug) {
                if ($alternateLocale === $eventLocale || empty($alternateSlug)) {
                    continue;
                }

                $alternateUrl = $this->webspaceManager->findUrlByResourceLocator($alternateSlug, $this->environment, $alternateLocale, $webspaceKey, $host, $scheme);
                if ($alternateUrl) {
                    $sitemapUrl->addAlternateLink(new SitemapAlternateLink($alternateUrl, $alternateLocale));
                }
            }

            $result[] = $sitemapUrl;
        }

        return $result;
    }

    public function createSitemap($scheme, $host): Sitemap
    {
        return new Sitemap(
            $this->getAlias(),
            $this->getMaxPage($scheme, $host)
        );
    }

    public function getAlias(): string
    {
        return 'events';
    }

    public function getMaxPage($scheme, $host): int
    {
        $locale = $this->getLocaleFromHost($host);

        if (!$locale) {
            return 0;
        }

        $count = $this->countEvents($locale);

        return (int) ceil($count / self::PAGE_SIZE);
    }

    private function getLocaleFromHost(string $host): ?string
    {
        return $this->getPortalInformationFromHost($host)?->getLocale();
    }

    private function getPortalInformationFromHost(string $host): ?PortalInformation
    {
        $portalInformations = $this->webspaceManager->findPortalInformationsByHostIncludingSubdomains(
            $host,
            $this->environment
        );

        if (0 === \count($portalInformations)) {
            return null;
        }

        return \reset($portalInformations);
    }

    /**
     * Find published events for sitemap.
     *
     * @return array<array{uuid: string, locale: string, slug: string, lastModified: \DateTimeInterface|null}>
     */
    private function findEvents(string $locale, int $limit, int $offset): array
    {
        $queryBuilder = $this->entityRepository->createQueryBuilder('event');

        $queryBuilder->leftJoin(
            'event.dimensionContents',
            'dimensionContent',
            'WITH',
            'dimensionContent.locale = :locale
             AND dimensionContent.stage = :stage
             AND dimensionContent.version = :version
             AND (dimensionContent.seoHideInSitemap = :hide OR dimensionContent.seoHideInSitemap IS NULL)'
        );

        $queryBuilder->leftJoin('dimensionContent.route', 'route');

        $queryBuilder->setParameter('locale', $locale);
        $queryBuilder->setParameter('stage', DimensionContentInterface::STAGE_LIVE);
        $queryBuilder->setParameter('version', DimensionContentInterface::CURRENT_VERSION);
        $queryBuilder->setParameter('hide', false);

        $queryBuilder->andWhere('dimensionContent.id IS NOT NULL');
        $this->hidePastEvents($queryBuilder);

        $queryBuilder->select([
            'event.uuid AS uuid',
            'dimensionContent.locale AS locale',
            'route.slug AS slug',
            'dimensionContent.changed AS lastModified',
        ]);

        $queryBuilder->orderBy('route.slug', 'ASC');
        $queryBuilder->setFirstResult($offset);
        $queryBuilder->setMaxResults($limit);

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Get alternate routes for all events in other locales.
     *
     * @return array<string, array<string, string>>
     */
    private function getAlternateRoutes(string $currentLocale): array
    {
        $queryBuilder = $this->entityRepository->createQueryBuilder('event');

        $queryBuilder->leftJoin(
            'event.dimensionContents',
            'dimensionContent',
            'WITH',
            'dimensionContent.locale IS NOT NULL
              AND dimensionContent.stage = :stage
              AND dimensionContent.version = :version
              AND (dimensionContent.seoHideInSitemap = :hide OR dimensionContent.seoHideInSitemap IS NULL)'
        );

        $queryBuilder->leftJoin('dimensionContent.route', 'route');

        $queryBuilder->setParameter('stage', DimensionContentInterface::STAGE_LIVE);
        $queryBuilder->setParameter('version', DimensionContentInterface::CURRENT_VERSION);
        $queryBuilder->setParameter('hide', false);

        $queryBuilder->andWhere('route.slug IS NOT NULL');

        $queryBuilder->select([
            'event.uuid AS uuid',
            'dimensionContent.locale AS locale',
            'route.slug AS slug',
        ]);

        $result = [];
        foreach ($queryBuilder->getQuery()->getResult() as $row) {
            $eventId = (string) $row['uuid'];
            $rowLocale = $row['locale'];
            $slug = $row['slug'];

            if (!isset($result[$eventId])) {
                $result[$eventId] = [];
            }

            $result[$eventId][$rowLocale] = $slug;
        }

        return $result;
    }

    private function countEvents(string $locale): int
    {
        $queryBuilder = $this->entityRepository->createQueryBuilder('event');

        $queryBuilder->select('COUNT(DISTINCT event.uuid)');

        $queryBuilder->leftJoin(
            'event.dimensionContents',
            'dimensionContent',
            'WITH',
            'dimensionContent.locale = :locale
             AND dimensionContent.stage = :stage
             AND dimensionContent.version = :version
             AND (dimensionContent.seoHideInSitemap = :hide OR dimensionContent.seoHideInSitemap IS NULL)'
        );

        $queryBuilder->setParameter('locale', $locale);
        $queryBuilder->setParameter('stage', DimensionContentInterface::STAGE_LIVE);
        $queryBuilder->setParameter('version', DimensionContentInterface::CURRENT_VERSION);
        $queryBuilder->setParameter('hide', false);

        $queryBuilder->andWhere('dimensionContent.id IS NOT NULL');
        $this->hidePastEvents($queryBuilder);

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    /**
     * Leaves out the events that ended more than the configured number of days ago (sulu_event.sitemap.hide_past_after_days).
     * Events without a date and cancelled or postponed events of the future stay in. Nothing happens by default.
     */
    private function hidePastEvents(QueryBuilder $queryBuilder): void
    {
        if (null === $this->hidePastAfterDays) {
            return;
        }

        $limit = (new \DateTimeImmutable('today'))->modify('-'.$this->hidePastAfterDays.' days');

        $queryBuilder->andWhere('dimensionContent.startDate IS NULL OR COALESCE(dimensionContent.endDate, dimensionContent.startDate) >= :sitemapPastLimit');
        $queryBuilder->setParameter('sitemapPastLimit', $limit);
    }
}