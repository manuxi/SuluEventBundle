<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Dashboard;

use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use Manuxi\SuluEventBundle\Dashboard\EventDashboardReader;
use Manuxi\SuluEventBundle\Dashboard\OpenEventsProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authentication\UserRepositoryInterface;

/**
 * Needs a dashboard bundle with the extension point for the tile "Open drafts" (1.8 and later).
 */
class OpenEventsProviderTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(OpenItemsProviderInterface::class)) {
            $this->markTestSkipped('The installed dashboard bundle has no OpenItemsProviderInterface.');
        }
    }

    /**
     * @param list<array<string, mixed>> $events
     * @param array<int, string>         $users
     */
    private function provider(array $events, array $users = []): OpenEventsProvider
    {
        $reader = $this->createMock(EventDashboardReader::class);
        $reader->method('openItems')->willReturn($events);

        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->method('findUsersById')->willReturnCallback(function (array $ids) use ($users): array {
            $found = [];
            foreach ($ids as $id) {
                if (isset($users[$id])) {
                    $user = $this->createMock(UserInterface::class);
                    $user->method('getId')->willReturn($id);
                    $user->method('getFullName')->willReturn($users[$id]);
                    $found[] = $user;
                }
            }

            return $found;
        });

        return new OpenEventsProvider($reader, $repository);
    }

    public function testDescriptionOfTheKindOfContent(): void
    {
        $provider = $this->provider([]);

        $this->assertSame('events', $provider->getResourceKey());
        $this->assertSame('sulu_event.events', $provider->getTitle());
        $this->assertSame('su-calendar', $provider->getIcon());
        $this->assertSame('sulu_event.event.edit_tabs', $provider->getEditView());
        $this->assertSame('sulu.events.events', $provider->getSecurityContext());
    }

    public function testEntriesCarryTheChangeAndTheNameOfTheEditor(): void
    {
        $provider = $this->provider([
            ['id' => 'uuid-1', 'title' => ' Summer market ', 'workflowPlace' => 'draft', 'changed' => new \DateTimeImmutable('2026-12-01 10:30:00'), 'changerId' => 4],
            ['id' => 'uuid-2', 'title' => null, 'workflowPlace' => 'unpublished', 'changed' => new \DateTimeImmutable('2026-11-30 08:00:00'), 'changerId' => null],
            ['id' => 'uuid-3', 'title' => 'Gone editor', 'workflowPlace' => 'review', 'changed' => new \DateTimeImmutable('2026-11-29 08:00:00'), 'changerId' => 9],
        ], [4 => 'Erika Muster']);

        $this->assertSame([
            ['id' => 'uuid-1', 'title' => 'Summer market', 'workflowPlace' => 'draft', 'changed' => '2026-12-01 10:30:00', 'changerId' => 4, 'changer' => 'Erika Muster'],
            ['id' => 'uuid-2', 'title' => '', 'workflowPlace' => 'unpublished', 'changed' => '2026-11-30 08:00:00', 'changerId' => null, 'changer' => ''],
            ['id' => 'uuid-3', 'title' => 'Gone editor', 'workflowPlace' => 'review', 'changed' => '2026-11-29 08:00:00', 'changerId' => 9, 'changer' => ''],
        ], $provider->getOpenItems('de', 50));
    }

    public function testWithoutEntriesTheUsersAreNotAsked(): void
    {
        $reader = $this->createMock(EventDashboardReader::class);
        $reader->method('openItems')->willReturn([]);
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->expects($this->never())->method('findUsersById');

        $this->assertSame([], (new OpenEventsProvider($reader, $repository))->getOpenItems('de', 50));
    }
}
