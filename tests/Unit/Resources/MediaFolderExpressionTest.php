<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Resources;

use PHPUnit\Framework\TestCase;

/**
 * The start folder of the image field comes from the media folder service, not from the system collections of Sulu
 * (Sulu puts system folders back into their place and an editor cannot upload into them).
 */
class MediaFolderExpressionTest extends TestCase
{
    /**
     * @dataProvider provideForms
     */
    public function testTheStartFolderOfTheImageFieldComesFromTheMediaFolderService(string $file, string $key): void
    {
        $xml = (string) file_get_contents($file);

        $this->assertStringContainsString(\sprintf("service('sulu_event.media_folders').id('%s')", $key), $xml);
        $this->assertStringNotContainsString('system_collections', $xml);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideForms(): iterable
    {
        $config = \dirname(__DIR__, 3) . '/src/Resources/config/';
        foreach (['event', 'event_basic', 'event_detailed'] as $template) {
            yield $template => [$config . 'templates/events/' . $template . '.xml', 'sulu_event.events'];
        }
        yield 'location_details' => [$config . 'forms/location_details.xml', 'sulu_event.locations'];
    }
}
