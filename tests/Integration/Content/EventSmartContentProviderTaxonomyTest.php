<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Integration\Content;

use Manuxi\SuluEventBundle\Content\EventSmartContentProvider;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\Tests\Integration\AbstractEventDatabaseTestCase;
use Sulu\Bundle\AdminBundle\SmartContent\SmartContentQueryEnhancer;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Categories and tags of the smart content field run through the real query enhancer of Sulu. The field saves the
 * ids of both; the tags a website visitor picks (query string) are names.
 */
class EventSmartContentProviderTaxonomyTest extends AbstractEventDatabaseTestCase
{
    private EventSmartContentProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => '[' . $id . ']');

        // the constructor asks the entity manager for the repositories, which need the container here
        $reflection     = new \ReflectionClass(EventSmartContentProvider::class);
        $this->provider = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'dimensionContentQueryEnhancer'  => new DimensionContentQueryEnhancer(),
            'smartContentQueryEnhancer'      => new SmartContentQueryEnhancer(),
            'entityManager'                  => $this->entityManager,
            'translator'                     => $translator,
            'requestStack'                   => new RequestStack(),
            'eventTypes'                     => [],
            'eventRepository'                => $this->repository,
            'eventDimensionContentClassName' => EventDimensionContent::class,
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($this->provider, $value);
        }

        $tomorrow = (new \DateTimeImmutable('+1 day'))->format('Y-m-d 10:00:00');
        $this->createEvent('ai-llm', 'de', $tomorrow, categories: ['ai'], tags: ['llm']);
        $this->createEvent('ai-symfony-llm', 'de', $tomorrow, categories: ['ai', 'web'], tags: ['symfony', 'llm']);
        $this->createEvent('web-symfony', 'de', $tomorrow, categories: ['web'], tags: ['symfony']);
        $this->createEvent('games', 'de', $tomorrow, categories: ['games']);
    }

    public function testTagsOfTheFieldAreIds(): void
    {
        $this->assertSame(['ai-llm', 'ai-symfony-llm'], $this->found(['tags' => [$this->tagId('llm')]]));
        $this->assertSame(2, $this->counted(['tags' => [$this->tagId('llm')]]));
    }

    public function testTagOperator(): void
    {
        $ids = [$this->tagId('llm'), $this->tagId('symfony')];

        $this->assertSame(['ai-llm', 'ai-symfony-llm', 'web-symfony'], $this->found(['tags' => $ids, 'tagOperator' => 'OR']));
        $this->assertSame(['ai-symfony-llm'], $this->found(['tags' => $ids, 'tagOperator' => 'AND']));
        $this->assertSame(1, $this->counted(['tags' => $ids, 'tagOperator' => 'AND']));
    }

    public function testCategoriesOfTheFieldAreIds(): void
    {
        $this->assertSame(['ai-llm', 'ai-symfony-llm'], $this->found(['categories' => [$this->categoryId('ai')]]));
        $this->assertSame(['ai-symfony-llm'], $this->found([
            'categories'       => [$this->categoryId('ai'), $this->categoryId('web')],
            'categoryOperator' => 'AND',
        ]));
    }

    public function testTagsAndCategoriesCombine(): void
    {
        // categories and tags both have to match
        $this->assertSame(['ai-symfony-llm'], $this->found([
            'categories' => [$this->categoryId('ai')],
            'tags'       => [$this->tagId('symfony')],
        ]));
    }

    public function testWebsiteTagsAreNames(): void
    {
        $this->assertSame(['ai-llm', 'ai-symfony-llm'], $this->found(['websiteTags' => ['llm']]));
        // the tags of the field (ids) and of the website (names) both have to match
        $this->assertSame(['ai-symfony-llm'], $this->found([
            'tags'        => [$this->tagId('symfony')],
            'websiteTags' => ['llm'],
        ]));
    }

    public function testWithoutTaxonomyAllEventsAreFound(): void
    {
        $this->assertSame(['ai-llm', 'ai-symfony-llm', 'games', 'web-symfony'], $this->found([]));
        $this->assertSame(4, $this->counted([]));
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return string[]
     */
    private function found(array $filters): array
    {
        $ids = array_column($this->provider->findFlatBy($this->filters($filters), []), 'id');
        sort($ids);

        return $ids;
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function counted(array $filters): int
    {
        return $this->provider->countBy($this->filters($filters));
    }

    /**
     * The filters as the smart content resolver of Sulu passes them.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function filters(array $filters): array
    {
        return array_merge([
            'categories'              => [],
            'categoryOperator'        => 'OR',
            'websiteCategories'       => [],
            'websiteCategoryOperator' => 'OR',
            'tags'                    => [],
            'tagOperator'             => 'OR',
            'websiteTags'             => [],
            'websiteTagOperator'      => 'OR',
            'types'                   => [],
            'typesOperator'           => 'OR',
            'locale'                  => 'de',
            'dataSource'              => null,
            'limit'                   => null,
            'includeSubFolders'       => false,
            'excludeDuplicates'       => false,
        ], $filters);
    }

    private function tagId(string $name): int
    {
        return (int) $this->tags[$name]->getId();
    }

    private function categoryId(string $key): int
    {
        return (int) $this->categories[$key]->getId();
    }
}
