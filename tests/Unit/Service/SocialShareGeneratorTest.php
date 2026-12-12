<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Service;

use Doctrine\Common\Collections\ArrayCollection;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Entity\EventSocialSettings;
use Manuxi\SuluEventBundle\Service\EventUrlResolver;
use Manuxi\SuluEventBundle\Service\SocialShareGenerator;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Api\Media;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Route\Domain\Model\Route;

class SocialShareGeneratorTest extends TestCase
{
    private SocialShareGenerator $generator;
    private ContentAggregatorInterface $contentAggregator;
    private MediaManagerInterface $mediaManager;

    protected function setUp(): void
    {
        $this->contentAggregator = $this->createMock(ContentAggregatorInterface::class);
        $this->mediaManager = $this->createMock(MediaManagerInterface::class);
        $this->generator = new SocialShareGenerator($this->contentAggregator, $this->mediaManager);
    }

    public function testGenerateShareLinks(): void
    {
        $event = $this->createMock(Event::class);
        $localizedContent = $this->createMock(EventDimensionContent::class);
        $unlocalizedContent = $this->createMock(EventDimensionContent::class);

        $route = $this->createMock(Route::class);

        $localizedContent->method('getTitle')->willReturn('Test Event');

        $route->method('getSlug')->willReturn('/events/test');
        $localizedContent->method('getRoute')->willReturn($route);

        // Mock Aggregation
        $this->contentAggregator->method('aggregate')->willReturn($localizedContent);

        // Mock getDimensionContents to return unlocalized content
        $unlocalizedContent->method('getLocale')->willReturn(null);
        $unlocalizedContent->method('getStage')->willReturn(DimensionContentInterface::STAGE_LIVE);
        $unlocalizedContent->method('getVersion')->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $event->method('getDimensionContents')->willReturn(new ArrayCollection([$unlocalizedContent]));

        // Mock Unlocalized Content with Social Settings
        $socialSettings = new EventSocialSettings($event);
        $socialSettings->setEnableSharing(true);
        $socialSettings->setCustomShareText('Check this out!');
        $socialSettings->setPlatforms(['facebook', 'twitter', 'linkedin']);
        $event->method('getSocialSettings')->willReturn($socialSettings);

        $links = $this->generator->generateShareLinks($event, 'en');

        $this->assertArrayHasKey('twitter', $links);
        $this->assertStringContainsString('Check+this+out%21', $links['twitter']);
    }

    public function testGenerateOpenGraphTags(): void
    {
        $event = $this->createMock(Event::class);
        $localizedContent = $this->createMock(EventDimensionContent::class);
        $unlocalizedContent = $this->createMock(EventDimensionContent::class);

        $localizedContent->method('getTitle')->willReturn('OG Event');
        $localizedContent->method('getRoute')->willReturn(null);

        $this->contentAggregator->method('aggregate')->willReturn($localizedContent);

        $unlocalizedContent->method('getLocale')->willReturn(null);
        $unlocalizedContent->method('getStage')->willReturn(DimensionContentInterface::STAGE_LIVE);
        $unlocalizedContent->method('getVersion')->willReturn(DimensionContentInterface::CURRENT_VERSION);

        $event->method('getDimensionContents')->willReturn(new ArrayCollection([$unlocalizedContent]));

        $tags = $this->generator->generateOpenGraphTags($event, 'en');

        $this->assertArrayHasKey('og:title', $tags);
        $this->assertEquals('OG Event', $tags['og:title']);
    }

    /**
     * An event with an image, aggregated for any locale, and a generator with a url resolver for "de".
     */
    private function generatorWithUrls(): array
    {
        $event = $this->createMock(Event::class);
        $content = $this->createMock(EventDimensionContent::class);
        $route = $this->createMock(Route::class);
        $route->method('getSlug')->willReturn('/events/summer-party');
        $content->method('getRoute')->willReturn($route);
        $content->method('getTitle')->willReturn('Summer party');
        $image = $this->createMock(MediaInterface::class);
        $image->method('getId')->willReturn(12);
        $content->method('getImage')->willReturn($image);
        $this->contentAggregator->method('aggregate')->willReturn($content);

        $media = $this->createMock(Media::class);
        $media->method('getUrl')->willReturn('/media/12/download/party.jpg?v=1');
        $this->mediaManager->method('getById')->willReturn($media);

        $urlResolver = $this->createMock(EventUrlResolver::class);
        $urlResolver->method('findUrl')->willReturn('https://example.org/de/events/summer-party');
        $urlResolver->method('findSiteUrl')->willReturn('https://example.org/de');

        $socialSettings = new EventSocialSettings($event);
        $socialSettings->setEnableSharing(true);
        $socialSettings->setPlatforms(['facebook', 'email']);
        $event->method('getSocialSettings')->willReturn($socialSettings);

        return [$event, new SocialShareGenerator($this->contentAggregator, $this->mediaManager, $urlResolver)];
    }

    public function testShareLinksUseTheAbsoluteUrlOfTheEvent(): void
    {
        [$event, $generator] = $this->generatorWithUrls();

        $links = $generator->generateShareLinks($event, 'de');

        $this->assertStringContainsString('u=' . \urlencode('https://example.org/de/events/summer-party'), $links['facebook']);
        $this->assertStringContainsString(\urlencode('https://example.org/de/events/summer-party'), $links['email']);
    }

    public function testOpenGraphAndTwitterTagsUseAbsoluteUrls(): void
    {
        [$event, $generator] = $this->generatorWithUrls();

        $og = $generator->generateOpenGraphTags($event, 'de');
        $twitter = $generator->generateTwitterCardTags($event, 'de');

        $this->assertSame('https://example.org/de/events/summer-party', $og['og:url']);
        $this->assertSame('https://example.org/media/12/download/party.jpg?v=1', $og['og:image']);
        $this->assertSame('https://example.org/de/events/summer-party', $twitter['twitter:url']);
        $this->assertSame('https://example.org/media/12/download/party.jpg?v=1', $twitter['twitter:image']);
    }

    public function testWithoutUrlResolverThePathOfTheRouteIsUsed(): void
    {
        $event = $this->createMock(Event::class);
        $content = $this->createMock(EventDimensionContent::class);
        $route = $this->createMock(Route::class);
        $route->method('getSlug')->willReturn('/events/summer-party');
        $content->method('getRoute')->willReturn($route);
        $this->contentAggregator->method('aggregate')->willReturn($content);

        $this->assertSame('/events/summer-party', $this->generator->generateOpenGraphTags($event, 'de')['og:url']);
    }
}
