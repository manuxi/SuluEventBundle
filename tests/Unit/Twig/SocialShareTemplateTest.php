<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Twig;

use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Entity\EventSocialSettings;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The share block of the event page gets the content of the event and reads the settings of the event itself.
 */
class SocialShareTemplateTest extends TestCase
{
    /** @var list<array{0: Event, 1: string}> */
    private array $shareCalls = [];

    public function testShowsTheShareLinksWhenSharingIsOn(): void
    {
        $event = new Event();
        $settings = new EventSocialSettings($event);
        $settings->setEnableSharing(true);
        $settings->setFacebookUrl('https://www.facebook.com/example');
        $settings->setTwitterHandle('@example');
        $event->setSocialSettings($settings);

        $html = $this->render($event, ['facebook' => 'https://share.test/fb', 'email' => 'mailto:?subject=x']);

        $this->assertStringContainsString('sulu_event.share_event', $html);
        $this->assertStringContainsString('href="https://share.test/fb"', $html);
        $this->assertStringContainsString('href="mailto:?subject=x"', $html);
        $this->assertStringContainsString('href="https://www.facebook.com/example"', $html);
        $this->assertStringContainsString('href="https://twitter.com/example"', $html);
        $this->assertSame([[$event, 'de']], $this->shareCalls, 'The share links are built for the event entity, not for its content.');
    }

    public function testShowsNothingWhenSharingIsOff(): void
    {
        $event = new Event();
        $settings = new EventSocialSettings($event);
        $settings->setFacebookUrl('https://www.facebook.com/example');
        $event->setSocialSettings($settings);

        $this->assertSame('', trim($this->render($event, ['facebook' => 'https://share.test/fb'])));
        $this->assertSame([], $this->shareCalls);
    }

    public function testShowsNothingWithoutSettings(): void
    {
        $this->assertSame('', trim($this->render(new Event(), [])));
    }

    /**
     * @param array<string, string> $links
     */
    private function render(Event $event, array $links): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3) . '/src/Resources/views', 'SuluEvent');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key): string => $key));
        $twig->addFunction(new TwigFunction('event_social_shares', function (Event $event, string $locale) use ($links): array {
            $this->shareCalls[] = [$event, $locale];

            return $links;
        }));
        $twig->addGlobal('app', new class {
            public function getRequest(): object
            {
                return new class {
                    public string $locale = 'de';

                    public function getLocale(): string
                    {
                        return $this->locale;
                    }
                };
            }
        });

        return $twig->render('@SuluEvent/partials/social_share.html.twig', ['event' => new EventDimensionContent($event)]);
    }
}
