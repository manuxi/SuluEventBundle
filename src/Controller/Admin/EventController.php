<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluEventBundle\Domain\Event\Event\CreatedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\ModifiedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\PublishedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\RemovedEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\RestoredEvent;
use Manuxi\SuluEventBundle\Domain\Event\Event\UnpublishedEvent;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\ListBuilder\DoctrineListRepresentationFactory;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Route('/admin/api')]
class EventController extends AbstractRestController implements SecuredControllerInterface
{
    /**
     * Permissions the request method based check of the SuluSecurityListener does not cover:
     * these actions change the live content.
     */
    private const ACTION_PERMISSIONS = [
        'publish' => PermissionTypes::LIVE,
        'unpublish' => PermissionTypes::LIVE,
        'remove_draft' => PermissionTypes::LIVE,
    ];

    public function __construct(
        ViewHandlerInterface $viewHandler,
        TokenStorageInterface $tokenStorage,
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private RestHelperInterface $restHelper,
        private ContentManagerInterface $contentManager,
        private EntityManagerInterface $entityManager,
        private DoctrineListRepresentationFactory $doctrineListRepresentationFactory,
        private DomainEventCollectorInterface $domainEventCollector,
        private TrashManagerInterface $trashManager,
        private ContentWorkflowInterface $contentWorkflow,
        private SecurityCheckerInterface $securityChecker,
    ) {
        parent::__construct($viewHandler, $tokenStorage);
    }

    #[Route(
        path: '/events.{_format}',
        name: 'sulu_event.get_events',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function cgetAction(Request $request): Response
    {
        $listKey = null;
        if ($request->query->has('selectedIds')) {
            $listKey = Event::LIST_KEY_PUBLISHED;
        }

        $filters = [];
        $parameters = $request->query->all();

        $listRepresentation = $this->doctrineListRepresentationFactory->createDoctrineListRepresentation(
            Event::RESOURCE_KEY,
            $filters,
            $parameters,
            $listKey
        );

        return $this->handleView($this->view($listRepresentation));
    }

    #[Route(
        path: '/events/{id}.{_format}',
        name: 'sulu_event.get_event',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function getAction(Request $request, string $id): Response
    {
        /** @var EventRepository $eventRepository */
        $eventRepository = $this->entityManager->getRepository(Event::class);
        /** @var Event|null $event */
        $event = $eventRepository->findByUuid($id);

        if (!$event) {
            throw new NotFoundHttpException();
        }

        $dimensionAttributes = $this->getDimensionAttributes($request);
        $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);

        return $this->handleView($this->view($this->normalize($event, $dimensionContent)));
    }

    #[Route(
        path: '/events.{_format}',
        name: 'sulu_event.post_event',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['POST']
    )]
    public function postAction(Request $request): Response
    {
        $this->checkActionPermission($request);

        $event = new Event();

        $data = $this->getData($request);
        $dimensionAttributes = $this->getDimensionAttributes($request);

        $this->entityManager->persist($event);

        /** @var EventDimensionContent $dimensionContent */
        $dimensionContent = $this->contentManager->persist($event, $data, $dimensionAttributes);

        $this->domainEventCollector->collect(new CreatedEvent($event, $data));
        $this->entityManager->flush();

        if ('publish' === $request->query->get('action')) {
            $this->contentWorkflow->apply(
                $event,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH
            );
            $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);
            $this->entityManager->flush();
            $this->domainEventCollector->collect(new PublishedEvent($event, $data));
        }

        return $this->handleView($this->view($this->normalize($event, $dimensionContent), 201));
    }

    #[Route(
        path: '/events/{id}.{_format}',
        name: 'sulu_event.put_event',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['PUT']
    )]
    public function putAction(Request $request, string $id): Response
    {
        $this->checkActionPermission($request);

        /** @var EventRepository $eventRepository */
        $eventRepository = $this->entityManager->getRepository(Event::class);
        /** @var Event|null $event */
        $event = $eventRepository->findByUuid($id);

        if (!$event) {
            throw new NotFoundHttpException();
        }

        $data = $this->getData($request);
        $dimensionAttributes = $this->getDimensionAttributes($request);

        /** @var EventDimensionContent $dimensionContent */
        $dimensionContent = $this->contentManager->persist($event, $data, $dimensionAttributes);

        if (WorkflowInterface::WORKFLOW_PLACE_PUBLISHED === $dimensionContent->getWorkflowPlace()) {
            $this->contentWorkflow->apply(
                $event,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_CREATE_DRAFT
            );
            $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);
        }

        $this->domainEventCollector->collect(new ModifiedEvent($event, $data));
        $this->entityManager->flush();

        if ('publish' === $request->query->get('action')) {
            $this->contentWorkflow->apply(
                $event,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH
            );
            $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);
            $this->domainEventCollector->collect(new PublishedEvent($event, $data));
            $this->entityManager->flush();
        }

        return $this->handleView($this->view($this->normalize($event, $dimensionContent)));
    }

    #[Route(
        path: '/events/{id}.{_format}',
        name: 'sulu_event.delete_event',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['DELETE']
    )]
    public function deleteAction(Request $request, string $id): Response
    {
        /** @var EventRepository $eventRepository */
        $eventRepository = $this->entityManager->getRepository(Event::class);
        /** @var Event|null $event */
        $event = $eventRepository->findByUuid($id);

        if (!$event) {
            throw new NotFoundHttpException();
        }

        $eventUuid = $event->getUuid();
        $eventTitle = '';

        $locale = $request->query->get('locale');
        if ($locale) {
            foreach ($event->getDimensionContents() as $dc) {
                if ($dc->getLocale() === $locale) {
                    $eventTitle = $dc->getTitle() ?? '';
                    break;
                }
            }
        }

        $this->trashManager->store(Event::RESOURCE_KEY, $event);
        $this->entityManager->remove($event);
        $this->domainEventCollector->collect(new RemovedEvent($eventUuid, $eventTitle));
        $this->entityManager->flush();

        return $this->handleView($this->view(null, 204));
    }

    #[Route(
        path: '/events/{id}.{_format}',
        name: 'sulu_event.post_trigger',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['POST']
    )]
    public function postTriggerAction(Request $request, string $id): Response
    {
        $this->checkActionPermission($request);

        $action = $request->query->get('action');

        /** @var EventRepository $eventRepository */
        $eventRepository = $this->entityManager->getRepository(Event::class);
        /** @var Event|null $event */
        $event = $eventRepository->findByUuid($id);

        if (!$event) {
            throw new NotFoundHttpException();
        }

        $dimensionAttributes = $this->getDimensionAttributes($request);
        $locale = $dimensionAttributes['locale'];

        switch ($action) {
            case 'copy_locale':
                $srcLocale = $this->getSrcLocale($request);
                $destLocales = $this->getDestLocales($request);

                // the security listener only checks the locale of the request;
                // all locales first: nothing is copied if one of them is not allowed
                $this->securityChecker->checkPermission(
                    new SecurityCondition($this->getSecurityContext(), $srcLocale),
                    PermissionTypes::VIEW,
                );
                foreach ($destLocales as $destLocale) {
                    $this->securityChecker->checkPermission(
                        new SecurityCondition($this->getSecurityContext(), $destLocale),
                        PermissionTypes::EDIT,
                    );
                }

                $options = $this->getCopyLocaleOptions($event, $srcLocale);

                foreach ($destLocales as $destLocale) {
                    $this->contentManager->copy(
                        $event,
                        [
                            'stage' => DimensionContentInterface::STAGE_DRAFT,
                            'locale' => $srcLocale,
                        ],
                        $event,
                        [
                            'stage' => DimensionContentInterface::STAGE_DRAFT,
                            'locale' => $destLocale,
                        ],
                        $options
                    );
                }

                $this->entityManager->flush();
                $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);

                return $this->handleView($this->view($this->normalize($event, $dimensionContent)));

            case 'publish':
                $this->contentWorkflow->apply(
                    $event,
                    ['locale' => $locale],
                    WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH
                );
                $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);

                $payload = $request->query->all();
                $payload['title'] = $dimensionContent->getTitle();
                $this->domainEventCollector->collect(new PublishedEvent($event, $payload));
                $this->entityManager->flush();

                return $this->handleView($this->view($this->normalize($event, $dimensionContent)));

            case 'unpublish':
                $this->contentWorkflow->apply(
                    $event,
                    ['locale' => $locale],
                    WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH
                );
                $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);

                $payload = $request->query->all();
                $payload['title'] = $dimensionContent->getTitle();
                $this->domainEventCollector->collect(new UnpublishedEvent($event, $payload));
                $this->entityManager->flush();

                return $this->handleView($this->view($this->normalize($event, $dimensionContent)));

            case 'remove_draft':
                $this->contentWorkflow->apply(
                    $event,
                    ['locale' => $dimensionAttributes['locale']],
                    WorkflowInterface::WORKFLOW_TRANSITION_REMOVE_DRAFT
                );
                $dimensionContent = $this->contentManager->resolve($event, $dimensionAttributes);

                $this->entityManager->flush();

                return $this->handleView($this->view($this->normalize($event, $dimensionContent)));

            case 'restore':
                $version = (int) $request->query->get('version');
                $dimensionContent = $this->contentManager->copy(
                    $event,
                    [
                        'stage' => $dimensionAttributes['stage'] ?? DimensionContentInterface::STAGE_DRAFT,
                        'locale' => $dimensionAttributes['locale'],
                        'version' => $version,
                    ],
                    $event,
                    [
                        'stage' => DimensionContentInterface::STAGE_DRAFT,
                        'locale' => $dimensionAttributes['locale'],
                    ],
                    // versions have no route of their own: the event keeps its current url
                    ['ignoredAttributes' => ['url']]
                );

                $payload = $request->query->all();
                $payload['title'] = $dimensionContent->getTitle();
                $this->domainEventCollector->collect(new RestoredEvent($event, $payload));
                $this->entityManager->flush();

                return $this->handleView($this->view($this->normalize($event, $dimensionContent)));

            default:
                throw new RestException('Unrecognized action: ' . $action);
        }
    }

    #[Route(
        path: '/events/{id}/versions.{_format}',
        name: 'sulu_event.get_event_versions',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function getVersionsAction(Request $request, string $id): Response
    {
        $locale = $request->query->get('locale');

        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors('events_versions');

        /** @var DoctrineListBuilder $listBuilder */
        $listBuilder = $this->listBuilderFactory->create(Event::class);
        $listBuilder->setParameter('locale', $locale);
        $listBuilder->setParameter('eventUuid', $id);
        $listBuilder->setIdField($fieldDescriptors['id']);
        $listBuilder->sort($fieldDescriptors['version'], 'DESC');
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $result = $listBuilder->execute();
        $listRepresentation = new PaginatedRepresentation(
            $result,
            'events_versions',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return $this->handleView($this->view($listRepresentation));
    }

    public function getSecurityContext(): string
    {
        return Event::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        $locale = $request->query->getString('locale', $request->getLocale());

        return '' !== $locale ? $locale : null;
    }

    private function checkActionPermission(Request $request): void
    {
        $permission = self::ACTION_PERMISSIONS[$request->query->getString('action')] ?? null;

        if (null === $permission) {
            return;
        }

        $this->securityChecker->checkPermission(
            new SecurityCondition($this->getSecurityContext(), $this->getLocale($request)),
            $permission,
        );
    }

    /**
     * The url is copied with the content, as the Sulu core does for pages and articles. Without
     * a url in the source there is nothing to copy: handing the empty value on fails, as the url
     * is mandatory. Leave it out then, like the core does when it duplicates a page.
     *
     * The webspaces stay with the target, as in the core's copy of an article: the webspace of
     * the source may not have the target locale.
     *
     * @return array{ignoredAttributes: list<string>}
     */
    private function getCopyLocaleOptions(Event $event, string $srcLocale): array
    {
        $source = $this->contentManager->resolve($event, [
            'stage' => DimensionContentInterface::STAGE_DRAFT,
            'locale' => $srcLocale,
        ]);
        $url = $this->contentManager->normalize($source)['url'] ?? null;

        $ignored = ['mainWebspace', 'additionalWebspaces'];
        if (null === $url || '' === $url) {
            $ignored[] = 'url';
        }

        return ['ignoredAttributes' => $ignored];
    }

    /**
     * Without a source the locale of the request is copied, as in the Sulu core.
     */
    private function getSrcLocale(Request $request): string
    {
        $src = \trim($request->query->getString('src'));

        if ('' !== $src) {
            return $src;
        }

        return $this->getLocale($request) ?? throw new MissingParameterException(static::class, 'locale');
    }

    /**
     * Sulu's copy dialog sends several target locales as one comma separated value.
     *
     * @return list<string>
     */
    private function getDestLocales(Request $request): array
    {
        $locales = \array_values(\array_unique(\array_filter(
            \array_map('\trim', \explode(',', $request->query->getString('dest'))),
            static fn (string $locale): bool => '' !== $locale,
        )));

        if ([] === $locales) {
            throw new MissingParameterException(static::class, 'dest');
        }

        return $locales;
    }

    protected function getDimensionAttributes(Request $request): array
    {
        return [
            'locale' => $request->query->get('locale', $request->getLocale()),
            'stage' => DimensionContentInterface::STAGE_DRAFT,
        ];
    }

    protected function getData(Request $request): array
    {
        if ('application/json' === $request->headers->get('Content-Type')) {
            return $request->toArray();
        }

        return $request->request->all();
    }

    protected function normalize(Event $event, DimensionContentInterface $dimensionContent): array
    {
        $normalized = $this->contentManager->normalize($dimensionContent);

        return array_merge($normalized, [
            'id' => $event->getUuid(),
            'uuid' => $event->getUuid(),
        ]);
    }
}
