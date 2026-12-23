<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Resources;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\CategoryBundle\Entity\Category;
use Sulu\Bundle\CategoryBundle\Entity\CategoryTranslation;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The default event template shows the excerpt categories of the event in the language of the page.
 * It gets only "event" from the controller, there is no "extension" variable in Sulu 3.
 */
class EventTemplateCategoriesTest extends TestCase
{
    public function testShowsTheCategoriesInThePageLanguage(): void
    {
        $html = $this->render(true, [
            $this->category(['de' => 'Konzert', 'en' => 'Concert']),
            $this->category(['en' => 'Only English']),
        ]);

        $this->assertStringContainsString('>Konzert</span>', $html);
        $this->assertStringNotContainsString('Concert', $html);
        $this->assertStringNotContainsString('Only English', $html, 'a category without a name in this language is left out');
    }

    public function testShowsNoCategoriesWhenSwitchedOff(): void
    {
        $html = $this->render(false, [$this->category(['de' => 'Konzert'])]);

        $this->assertStringNotContainsString('Konzert', $html);
    }

    public function testTemplateUsesNoVariableTheControllerDoesNotPass(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Resources/views/event.html.twig');

        $this->assertStringNotContainsString('extension.', $source);
    }

    public function testRendersWithoutCategories(): void
    {
        $html = $this->render(true, []);

        $this->assertStringContainsString('Event body', $html);
    }

    public function testRendersAnEventWithoutImageAndLocation(): void
    {
        // strict_variables: reading event.location.image without a location would throw
        $html = $this->render(false, []);

        $this->assertStringNotContainsString('<img', $html);
    }

    public function testBadgeWithoutColourHasNoStrayQuote(): void
    {
        $html = $this->render(true, [$this->category(['de' => 'Konzert'])]);

        $this->assertStringContainsString('<span class="badge text-bg-light shadow" >Konzert</span>', $html);
    }

    public function testBadgeWithColourClosesTheStyleAttribute(): void
    {
        $html = $this->render(true, [$this->category(['de' => 'Konzert'])], 'red');

        $this->assertStringContainsString('<span class="badge text-bg-red shadow" style="background-color:red!important">Konzert</span>', $html);
    }

    /**
     * @param array<string, string> $names
     */
    private function category(array $names): Category
    {
        $category = new Category();
        foreach ($names as $locale => $name) {
            $translation = new CategoryTranslation();
            $translation->setLocale($locale);
            $translation->setTranslation($name);
            $translation->setCategory($category);
            $category->addTranslation($translation);
        }

        return $category;
    }

    /**
     * @param Category[] $categories
     */
    private function render(bool $toggleCategories, array $categories, ?string $categoriesColor = null): string
    {
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(\dirname(__DIR__, 3) . '/src/Resources/views', 'SuluEvent');
        $loader = new ChainLoader([
            new ArrayLoader(['base.html.twig' => '{% block content %}{% endblock %}']),
            $filesystem,
        ]);

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key): string => $key));
        $twig->addFilter(new TwigFilter('format_datetime', static fn (mixed $date, string $dateFormat = 'medium', string $timeFormat = 'medium', ?string $locale = null): string => ''));
        $twig->addFunction(new TwigFunction('sulu_resolve_media', static fn (): ?array => null));
        $twig->addFunction(new TwigFunction('load_event_settings', static fn (): array => []));
        $twig->addFunction(new TwigFunction('event_social_shares', static fn (): array => []));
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

        $event = new class($categories) {
            public ?\DateTimeImmutable $startDate = null;
            public ?\DateTimeImmutable $endDate = null;
            public ?object $image = null;
            public ?object $location = null;
            public ?string $subtitle = null;
            public ?string $title = 'Title';
            public ?string $summary = null;
            public string $text = '<p>Event body</p>';
            public ?string $footer = null;
            /** @var array<string, mixed>|null */
            public ?array $details = null;
            /** @var string[] */
            public array $tags = [];
            /** @var ArrayCollection<int, Category> */
            public ArrayCollection $excerptCategories;

            /**
             * @param Category[] $categories
             */
            public function __construct(array $categories)
            {
                $this->excerptCategories = new ArrayCollection($categories);
            }
        };

        return $twig->render('@SuluEvent/event.html.twig', [
            'event' => $event,
            'localizations' => [],
            'eventsSettings' => [
                'toggleCategories' => $toggleCategories,
                'categoriesColor' => $categoriesColor,
                'toggleTags' => false,
                'tagsColor' => null,
            ],
        ]);
    }
}
