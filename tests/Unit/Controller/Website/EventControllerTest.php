<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Controller\Website;

use Manuxi\SuluEventBundle\Controller\Website\EventController;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\WebsiteBundle\Resolver\TemplateAttributeResolverInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Route\Domain\Model\Route;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Twig\Environment;

class EventControllerTest extends TestCase
{
    public function testTheWebsiteNeverFallsBackToTheDraft(): void
    {
        $event = new Event();
        $this->addRow($event, DimensionContentInterface::STAGE_DRAFT, 'Draft title');
        // the aggregated content has no title (nothing live in this language): the controller looks in the collection
        $object = new EventDimensionContent($event);
        $object->setLocale('de');

        $this->expectException(NotAcceptableHttpException::class);

        $this->controller()->indexAction($object);
    }

    public function testTheLocalizationsOnlyListLanguagesThatAreLive(): void
    {
        $event = new Event();
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_DRAFT, 'de');
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'de');
        // the English version was saved but never published: its route exists, its live row does not
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_DRAFT, 'en');

        $localizations = $this->localizations($event, DimensionContentInterface::STAGE_LIVE);

        $this->assertSame(['de' => ['locale' => 'de', 'url' => 'https://example.de/events/conference']], $localizations);
    }

    public function testThePreviewListsTheLanguagesOfTheDraft(): void
    {
        $event = new Event();
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_DRAFT, 'de');
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_DRAFT, 'en');
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'de');

        $localizations = $this->localizations($event, DimensionContentInterface::STAGE_DRAFT);

        $this->assertSame(['de', 'en'], \array_keys($localizations));
        $this->assertSame('https://example.com/events/conference', $localizations['en']['url']);
    }

    public function testOlderVersionsDoNotCountAsLive(): void
    {
        $event = new Event();
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'de');
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'en', 3);

        $this->assertSame(['de'], \array_keys($this->localizations($event, DimensionContentInterface::STAGE_LIVE)));
    }

    public function testALanguageWithoutPortalUrlIsLeftOut(): void
    {
        $event = new Event();
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'de');
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_LIVE, 'nl');

        $this->assertSame(['de'], \array_keys($this->localizations($event, DimensionContentInterface::STAGE_LIVE)));
    }

    public function testNothingLiveMeansNoLocalizations(): void
    {
        $event = new Event();
        $this->addLocalizedRow($event, DimensionContentInterface::STAGE_DRAFT, 'de');

        $this->assertSame([], $this->localizations($event, DimensionContentInterface::STAGE_LIVE));
    }

    /**
     * @return array<string, array{locale: string, url: string}>
     */
    private function localizations(Event $event, string $stage): array
    {
        $routeRepository = $this->createStub(RouteRepositoryInterface::class);
        $routeRepository->method('findBy')->willReturn([
            new Route(Event::RESOURCE_KEY, $event->getId(), 'de', '/events/conference'),
            new Route(Event::RESOURCE_KEY, $event->getId(), 'en', '/events/conference'),
            new Route(Event::RESOURCE_KEY, $event->getId(), 'nl', '/events/conference'),
        ]);

        $webspaceManager = $this->createStub(WebspaceManagerInterface::class);
        $webspaceManager->method('findUrlByResourceLocator')->willReturnCallback(
            static fn (?string $slug, ?string $environment, string $locale): ?string => match ($locale) {
                'de' => 'https://example.de'.$slug,
                'en' => 'https://example.com'.$slug,
                default => null,
            }
        );

        $controller = new EventController(
            $this->createStub(Environment::class),
            $this->createStub(TemplateAttributeResolverInterface::class),
            $routeRepository,
            $webspaceManager,
            new RequestStack(),
        );

        $method = new \ReflectionMethod($controller, 'getLocalizationsArrayForEntity');

        return $method->invoke($controller, $event, $stage);
    }

    private function addLocalizedRow(Event $event, string $stage, string $locale, int $version = DimensionContentInterface::CURRENT_VERSION): void
    {
        $row = new EventDimensionContent($event);
        $row->setStage($stage);
        $row->setLocale($locale);
        $row->setVersion($version);
        $row->setTitle('Conference');
        $event->addDimensionContent($row);
    }

    private function addRow(Event $event, string $stage, string $title): void
    {
        $row = new EventDimensionContent($event);
        $row->setStage($stage);
        $row->setLocale('de');
        $row->setTitle($title);
        $event->addDimensionContent($row);
    }

    private function controller(): EventController
    {
        $request = new Request();
        $request->setLocale('de');
        $stack = new RequestStack();
        $stack->push($request);

        $resolver = $this->createStub(TemplateAttributeResolverInterface::class);
        $resolver->method('resolve')->willThrowException(new \LogicException('the template must not be rendered'));

        return new EventController(
            $this->createStub(Environment::class),
            $resolver,
            $this->createStub(RouteRepositoryInterface::class),
            $this->createStub(WebspaceManagerInterface::class),
            $stack,
        );
    }
}
