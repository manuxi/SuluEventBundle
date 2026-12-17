<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Dashboard;

use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use Manuxi\SuluEventBundle\Admin\EventAdmin;
use Manuxi\SuluEventBundle\Entity\Event;
use Sulu\Component\Security\Authentication\UserRepositoryInterface;

/**
 * Adds the events that are not live as edited (never published, unpublished changes, in review) to the tile "Open drafts"
 * of manuxi/sulu-dashboard-bundle: entries in the table, "Events" in the type filter, the pen button opens the event form.
 *
 * This class is only loaded when the dashboard bundle is installed in a version with the interface (see
 * SuluEventExtension), so the dashboard stays an optional dependency ("suggest").
 */
final class OpenEventsProvider implements OpenItemsProviderInterface
{
    public const KEY = 'events';

    public function __construct(
        private readonly EventDashboardReader $reader,
        private readonly UserRepositoryInterface $users,
    ) {
    }

    public function getResourceKey(): string
    {
        return self::KEY;
    }

    public function getTitle(): string
    {
        return 'sulu_event.events';
    }

    public function getIcon(): string
    {
        return 'su-calendar';
    }

    public function getEditView(): string
    {
        return EventAdmin::EDIT_TABS_VIEW;
    }

    public function getSecurityContext(): string
    {
        return Event::SECURITY_CONTEXT;
    }

    public function getOpenItems(string $locale, int $limit): array
    {
        $events = $this->reader->openItems($locale, $limit);
        $names = $this->changerNames($events);

        $items = [];
        foreach ($events as $event) {
            $items[] = [
                'id' => $event['id'],
                'title' => trim((string) $event['title']),
                'workflowPlace' => $event['workflowPlace'],
                'changed' => $event['changed']->format('Y-m-d H:i:s'),
                'changerId' => $event['changerId'],
                'changer' => null !== $event['changerId'] ? ($names[$event['changerId']] ?? '') : '',
            ];
        }

        return $items;
    }

    /**
     * @param list<array{changerId: ?int}> $events
     *
     * @return array<int, string> user id => full name
     */
    private function changerNames(array $events): array
    {
        $ids = array_values(array_unique(array_filter(array_column($events, 'changerId'), static fn ($id): bool => null !== $id)));
        if ([] === $ids) {
            return [];
        }

        $names = [];
        foreach ($this->users->findUsersById($ids) as $user) {
            $names[(int) $user->getId()] = $user->getFullName();
        }

        return $names;
    }
}
