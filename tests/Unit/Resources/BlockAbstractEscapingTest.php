<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Resources;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The abstract of the text blocks is a plain text area: HTML typed into it is shown as text,
 * line breaks stay. The text editor field next to it is HTML and stays unescaped.
 */
class BlockAbstractEscapingTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function blockProvider(): array
    {
        return [
            'abstract_text' => ['abstract_text'],
            'abstract_text_image' => ['abstract_text_image'],
            'abstract_text_images' => ['abstract_text_images'],
            'event_item' => ['event_item'],
        ];
    }

    /**
     * @dataProvider blockProvider
     */
    public function testAbstractIsEscapedAndKeepsLineBreaks(string $block): void
    {
        $html = $this->render($block, [
            'abstract' => "<script>alert(1)</script>\nSecond line & \"more\"",
            'text' => '<p>Editor <strong>HTML</strong></p>',
        ]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;<br />', $html);
        $this->assertStringContainsString('Second line &amp; &quot;more&quot;', $html);
        $this->assertStringContainsString('<p>Editor <strong>HTML</strong></p>', $html, 'the text editor field is HTML');
    }

    /**
     * @dataProvider blockProvider
     */
    public function testEmptyAbstractRendersNoWrapper(string $block): void
    {
        $html = $this->render($block, ['abstract' => '', 'text' => '']);

        $this->assertDoesNotMatchRegularExpression('/class="(?:[^"]* )?abstract[ "]/', $html);
    }

    /**
     * @param array<string, mixed> $content
     */
    private function render(string $block, array $content): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3) . '/src/Resources/views', 'SuluEvent');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key): string => $key));
        $twig->addFilter(new TwigFilter('format_datetime', static fn (mixed $date, string $dateFormat = 'medium', string $timeFormat = 'medium', ?string $locale = null): string => ''));
        $twig->addFunction(new TwigFunction('sulu_resolve_location_room', static fn (): array => []));
        $twig->addFunction(new TwigFunction('sulu_resolve_contact', static fn (): ?object => null));

        $content += ['startDate' => null, 'endDate' => null];

        return $twig->render('@SuluEvent/blocks/' . $block . '.html.twig', ['content' => $content]);
    }
}
