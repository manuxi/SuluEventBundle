<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Controller\Website;

use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Sulu\Bundle\PreviewBundle\Preview\Preview;
use Sulu\Bundle\WebsiteBundle\Resolver\TemplateAttributeResolverInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Twig\Environment;

class EventController
{
    public function __construct(
        private readonly Environment $twig,
        private readonly TemplateAttributeResolverInterface $templateAttributeResolver,
        private readonly RouteRepositoryInterface $routeRepository,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function indexAction(
        EventDimensionContent $object,
        string $view = '@SuluEvent/event',
        bool $preview = false,
        bool $partial = false,
    ): Response {
        $request = $this->requestStack->getCurrentRequest();
        $locale = $request ? $request->getLocale() : 'en';

        $stage = $preview ? DimensionContentInterface::STAGE_DRAFT : DimensionContentInterface::STAGE_LIVE;

        $content = $object;
        $event = $content->getResource();

        if (!$content || !$content->getTitle()) {
            $content = $this->findDimensionContentInCollection($event, $locale, $stage);
        }

        if (!$content) {
            throw new NotAcceptableHttpException(sprintf('No content found for locale "%s".', $locale));
        }

        $parameters = $this->templateAttributeResolver->resolve([
            'event' => $content,
            'localizations' => $this->getLocalizationsArrayForEntity($event, $stage),
        ]);

        $viewTemplate = $view . '.html.twig';

        if (!$this->twig->getLoader()->exists($viewTemplate)) {
            throw new NotAcceptableHttpException(\sprintf('Template "%s" does not exist.', $viewTemplate));
        }

        if ($partial) {
            $twigTemplate = $this->twig->load($viewTemplate);
            $content = $twigTemplate->renderBlock('content', $this->twig->mergeGlobals($parameters));
        } elseif ($preview) {
            $parameters['previewParentTemplate'] = $viewTemplate;
            $parameters['previewContentReplacer'] = Preview::CONTENT_REPLACER;
            $content = $this->twig->render('@SuluWebsite/Preview/preview.html.twig', $parameters);
        } else {
            $content = $this->twig->render($viewTemplate, $parameters);
        }

        return new Response($content);
    }

    /**
     * Fallback method to find DimensionContent in the Event's collection.
     * Used when ContentAggregator doesn't return content (e.g., during preview).
     */
    private function findDimensionContentInCollection(Event $event, string $locale, string $stage): ?EventDimensionContent
    {
        foreach ($event->getDimensionContents() as $dimensionContent) {
            if ($dimensionContent->getLocale() === $locale && $dimensionContent->getStage() === $stage) {
                return $dimensionContent;
            }
        }

        return null;
    }

    /**
     * The languages for hreflang and the language switcher: only those with content in the given stage.
     * A route stays when a language is unpublished, so the route alone would point to a page that answers 404.
     *
     * @return array<string, array{locale: string, url: string}>
     */
    protected function getLocalizationsArrayForEntity(Event $event, string $stage = DimensionContentInterface::STAGE_LIVE): array
    {
        $locales = $this->getLocalesWithContent($event, $stage);
        if ([] === $locales) {
            return [];
        }

        $routes = $this->routeRepository->findBy([
            'resourceKey' => Event::RESOURCE_KEY,
            'resourceId' => (string) $event->getId(),
        ]);

        $localizations = [];
        foreach ($routes as $route) {
            $routeLocale = $route->getLocale();
            if (!isset($locales[$routeLocale])) {
                continue;
            }

            $url = $this->webspaceManager->findUrlByResourceLocator(
                $route->getSlug(),
                null,
                $routeLocale
            );

            if (!$url) {
                continue;
            }

            $localizations[$routeLocale] = ['locale' => $routeLocale, 'url' => $url];
        }

        return $localizations;
    }

    /**
     * @return array<string, true>
     */
    private function getLocalesWithContent(Event $event, string $stage): array
    {
        $locales = [];
        foreach ($event->getDimensionContents() as $dimensionContent) {
            $locale = $dimensionContent->getLocale();
            if (null !== $locale
                && $dimensionContent->getStage() === $stage
                && DimensionContentInterface::CURRENT_VERSION === $dimensionContent->getVersion()
            ) {
                $locales[$locale] = true;
            }
        }

        return $locales;
    }
}