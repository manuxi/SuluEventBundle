<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluEventBundle\Admin\EventAdmin;
use Manuxi\SuluEventBundle\Controller\Admin\EventController;
use Manuxi\SuluEventBundle\Controller\Admin\LocationController;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\ListBuilder\DoctrineListRepresentationFactory;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The admin API of events and locations is only open to roles with the events permission.
 * Sulu checks it in the SuluSecurityListener, but only for controllers with the SecuredControllerInterface.
 */
class AdminControllerSecurityTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function controllerProvider(): array
    {
        return [
            'events' => [EventController::class],
            'locations' => [LocationController::class],
        ];
    }

    /**
     * @dataProvider controllerProvider
     *
     * @param class-string $class
     */
    public function testControllerIsSecured(string $class): void
    {
        $this->assertTrue(
            is_subclass_of($class, SecuredControllerInterface::class),
            $class . ' must implement the SecuredControllerInterface, otherwise Sulu checks no permissions'
        );
    }

    /**
     * @dataProvider controllerProvider
     *
     * @param class-string $class
     */
    public function testSecurityContextIsTheOneOfTheAdmin(string $class): void
    {
        /** @var SecuredControllerInterface $controller */
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        $this->assertSame('sulu.events.events', $controller->getSecurityContext());
        $this->assertArrayHasKey(
            $controller->getSecurityContext(),
            $this->adminSecurityContexts(),
            'the context must be one the role management offers'
        );
    }

    public function testAdminOffersAllPermissionsTheApiChecks(): void
    {
        $this->assertSame(
            [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE, PermissionTypes::LIVE],
            $this->adminSecurityContexts()[Event::SECURITY_CONTEXT]
        );
    }

    public function testEventLocaleComesFromTheQueryWithTheRequestLocaleAsFallback(): void
    {
        $controller = (new \ReflectionClass(EventController::class))->newInstanceWithoutConstructor();

        $this->assertSame('de', $controller->getLocale(new Request(['locale' => 'de'])));

        $request = new Request();
        $request->setLocale('fr');
        $this->assertSame('fr', $controller->getLocale($request));
    }

    public function testLocationLocaleIsOnlySetWhenTheRequestNamesOne(): void
    {
        $controller = (new \ReflectionClass(LocationController::class))->newInstanceWithoutConstructor();

        $this->assertSame('de', $controller->getLocale(new Request(['locale' => 'de'])));
        $this->assertNull($controller->getLocale(new Request()));
        $this->assertNull($controller->getLocale(new Request(['locale' => ''])));
    }

    /**
     * @return array<string, array{class-string, string, string, string}>
     */
    public static function listenerProvider(): array
    {
        return [
            'event list' => [EventController::class, 'cgetAction', 'GET', PermissionTypes::VIEW],
            'event create' => [EventController::class, 'postAction', 'POST', PermissionTypes::ADD],
            'event update' => [EventController::class, 'putAction', 'PUT', PermissionTypes::EDIT],
            'event delete' => [EventController::class, 'deleteAction', 'DELETE', PermissionTypes::DELETE],
            'event trigger' => [EventController::class, 'postTriggerAction', 'POST', PermissionTypes::EDIT],
            'location list' => [LocationController::class, 'cgetAction', 'GET', PermissionTypes::VIEW],
            'location create' => [LocationController::class, 'postAction', 'POST', PermissionTypes::ADD],
            'location update' => [LocationController::class, 'putAction', 'PUT', PermissionTypes::EDIT],
            'location delete' => [LocationController::class, 'deleteAction', 'DELETE', PermissionTypes::DELETE],
        ];
    }

    /**
     * @dataProvider listenerProvider
     *
     * @param class-string $class
     */
    public function testSuluSecurityListenerChecksTheEventsContext(string $class, string $action, string $method, string $permission): void
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->once())
            ->method('checkPermission')
            ->with(
                $this->callback(static fn (SecurityCondition $condition): bool => 'sulu.events.events' === $condition->getSecurityContext()
                    && 'de' === $condition->getLocale()),
                $permission
            )
            ->willThrowException(new AccessDeniedException());

        $request = Request::create('/admin/api/x?locale=de', $method);
        $event = new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            [$controller, $action],
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );

        $this->expectException(AccessDeniedException::class);
        (new SuluSecurityListener($securityChecker))->onKernelController($event);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function liveActionProvider(): array
    {
        return [
            'publish' => ['publish'],
            'unpublish' => ['unpublish'],
            'remove draft' => ['remove_draft'],
        ];
    }

    /**
     * @dataProvider liveActionProvider
     */
    public function testLiveActionsNeedTheLivePermission(string $action): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->once())
            ->method('checkPermission')
            ->with(
                $this->callback(static fn (SecurityCondition $condition): bool => 'sulu.events.events' === $condition->getSecurityContext()
                    && 'de' === $condition->getLocale()),
                PermissionTypes::LIVE
            )
            ->willThrowException(new AccessDeniedException());

        $this->expectException(AccessDeniedException::class);
        $this->eventController($entityManager, $securityChecker)
            ->postTriggerAction(new Request(['action' => $action, 'locale' => 'de']), 'uuid-1');
    }

    public function testPublishOnSaveNeedsTheLivePermission(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');
        $entityManager->expects($this->never())->method('persist');

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->exactly(2))
            ->method('checkPermission')
            ->with($this->isInstanceOf(SecurityCondition::class), PermissionTypes::LIVE)
            ->willThrowException(new AccessDeniedException());

        $controller = $this->eventController($entityManager, $securityChecker);

        try {
            $controller->postAction(new Request(['action' => 'publish', 'locale' => 'de']));
            $this->fail('creating and publishing without the live permission must be denied');
        } catch (AccessDeniedException) {
        }

        $this->expectException(AccessDeniedException::class);
        $controller->putAction(new Request(['action' => 'publish', 'locale' => 'de']), 'uuid-1');
    }

    public function testOtherTriggerActionsNeedNoExtraPermission(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willThrowException(new \LogicException('reached the action'));

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->never())->method('checkPermission');

        $this->expectExceptionMessage('reached the action');
        $this->eventController($entityManager, $securityChecker)
            ->postTriggerAction(new Request(['action' => 'copy_locale', 'locale' => 'de']), 'uuid-1');
    }

    public function testCopyLocaleCopiesIntoEveryLocaleOfTheList(): void
    {
        $copied = [];
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        // view in the source and edit once per target
        $securityChecker->expects($this->exactly(3))->method('checkPermission')->willReturn(true);

        // Sulu's copy dialog sends several locales as one value
        $response = $this->copyLocale(['src' => 'de', 'dest' => ' en, fr,en,'], $securityChecker, $copied);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([['de', 'en'], ['de', 'fr']], $copied);
    }

    public function testCopyLocaleTakesTheUrlAlongButNotTheWebspaces(): void
    {
        $copied = [];
        $options = [];
        $this->copyLocale(['src' => 'fr', 'dest' => 'en'], $this->createStub(SecurityCheckerInterface::class), $copied, '/events/concert', $options);

        // the webspace of the source may not have the target locale
        $this->assertSame([['ignoredAttributes' => ['mainWebspace', 'additionalWebspaces']]], $options);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function emptyUrlProvider(): array
    {
        return [
            'no route, normalized to null' => [null],
            'empty url' => [''],
        ];
    }

    /**
     * The url field is mandatory: handing an empty one on ends in a 500 error.
     *
     * @dataProvider emptyUrlProvider
     */
    public function testCopyLocaleLeavesOutAnEmptyUrl(?string $url): void
    {
        $copied = [];
        $options = [];
        $this->copyLocale(['src' => 'fr', 'dest' => 'en,nl'], $this->createStub(SecurityCheckerInterface::class), $copied, $url, $options);

        $this->assertSame([['fr', 'en'], ['fr', 'nl']], $copied);
        $ignored = ['ignoredAttributes' => ['mainWebspace', 'additionalWebspaces', 'url']];
        $this->assertSame([$ignored, $ignored], $options);
    }

    public function testCopyLocaleNeedsEditInEveryTargetLocale(): void
    {
        $checked = [];
        $copied = [];
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            function (SecurityCondition $condition, string $permission) use (&$checked): bool {
                $checked[] = [$condition->getLocale(), $permission];
                if ('fr' === $condition->getLocale()) {
                    throw new AccessDeniedException();
                }

                return true;
            }
        );

        try {
            $this->copyLocale(['src' => 'de', 'dest' => 'en,fr'], $securityChecker, $copied);
            $this->fail('copying into a locale without edit permission must be denied');
        } catch (AccessDeniedException) {
        }

        $this->assertSame([['de', PermissionTypes::VIEW], ['en', PermissionTypes::EDIT], ['fr', PermissionTypes::EDIT]], $checked);
        $this->assertSame([], $copied, 'nothing may be copied when one target is not allowed');
    }

    public function testCopyLocaleNeedsViewInTheSourceLocale(): void
    {
        $checked = [];
        $copied = [];
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            function (SecurityCondition $condition, string $permission) use (&$checked): bool {
                $checked[] = [$condition->getLocale(), $permission];

                throw new AccessDeniedException();
            }
        );

        try {
            $this->copyLocale(['src' => 'fr', 'dest' => 'en'], $securityChecker, $copied);
            $this->fail('reading a locale without view permission must be denied');
        } catch (AccessDeniedException) {
        }

        $this->assertSame([['fr', PermissionTypes::VIEW]], $checked);
        $this->assertSame([], $copied);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function missingSourceProvider(): array
    {
        return [
            'no src' => [['dest' => 'en']],
            'empty src' => [['src' => '', 'dest' => 'en']],
            'only spaces' => [['src' => '  ', 'dest' => 'en']],
        ];
    }

    /**
     * As in Sulu's core: without a source the locale of the request is copied.
     *
     * @dataProvider missingSourceProvider
     *
     * @param array<string, string> $query
     */
    public function testCopyLocaleTakesTheRequestLocaleWithoutASource(array $query): void
    {
        $copied = [];
        $response = $this->copyLocale($query, $this->createStub(SecurityCheckerInterface::class), $copied);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([['de', 'en']], $copied);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function missingCopyParameterProvider(): array
    {
        return [
            'no dest' => [['src' => 'de'], 'dest'],
            'empty dest' => [['src' => 'de', 'dest' => ''], 'dest'],
            'only commas and spaces' => [['src' => 'de', 'dest' => ' , '], 'dest'],
            'no src and an empty locale' => [['dest' => 'en', 'locale' => ''], 'locale'],
            'empty src and an empty locale' => [['src' => ' ', 'dest' => 'en', 'locale' => ''], 'locale'],
        ];
    }

    /**
     * @dataProvider missingCopyParameterProvider
     *
     * @param array<string, string> $query
     */
    public function testCopyLocaleNeedsSourceAndTarget(array $query, string $missing): void
    {
        $copied = [];

        try {
            $this->copyLocale($query, $this->createStub(SecurityCheckerInterface::class), $copied);
            $this->fail('a request without ' . $missing . ' must be rejected');
        } catch (MissingParameterException $exception) {
            // Sulu answers this exception with 400
            $this->assertSame($missing, $exception->getName());
        }

        $this->assertSame([], $copied);
    }

    public function testLocationMediaLocaleFallsBackToTheRequestLocale(): void
    {
        $controller = (new \ReflectionClass(LocationController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(LocationController::class, 'getMediaLocale');

        $request = new Request();
        $request->setLocale('de');
        $this->assertSame('de', $method->invoke($controller, $request));

        $request->query->set('locale', 'fr');
        $this->assertSame('fr', $method->invoke($controller, $request));
    }

    /**
     * @param array<string, string>          $query
     * @param list<array{string, string}>    $copied    source and target locale of every copy
     * @param ?string                        $sourceUrl normalized url of the source locale "fr"
     * @param list<array<string, mixed>>     $options   copy options of every copy
     */
    private function copyLocale(
        array $query,
        SecurityCheckerInterface $securityChecker,
        array &$copied,
        ?string $sourceUrl = '/events/x',
        array &$options = [],
    ): Response {
        $repository = $this->createStub(EventRepository::class);
        $repository->method('findByUuid')->willReturn(new Event());
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        $dimensionContent = $this->createStub(DimensionContentInterface::class);
        $sourceContent = $this->createStub(DimensionContentInterface::class);
        $contentManager = $this->createStub(ContentManagerInterface::class);
        $contentManager->method('copy')->willReturnCallback(
            function (object $source, array $from, object $target, array $to, array $copyOptions = []) use (&$copied, &$options, $dimensionContent) {
                $copied[] = [$from['locale'], $to['locale']];
                $options[] = $copyOptions;

                return $dimensionContent;
            }
        );
        $contentManager->method('resolve')->willReturnCallback(
            static fn (object $event, array $attributes) => 'fr' === $attributes['locale'] ? $sourceContent : $dimensionContent
        );
        $contentManager->method('normalize')->willReturnCallback(
            static fn (object $content): array => $content === $sourceContent ? ['url' => $sourceUrl] : ['url' => '/events/x']
        );

        $viewHandler = $this->createStub(ViewHandlerInterface::class);
        $viewHandler->method('handle')->willReturn(new Response());

        return $this->eventController($entityManager, $securityChecker, $contentManager, $viewHandler)
            ->postTriggerAction(new Request(\array_merge(['action' => 'copy_locale', 'locale' => 'de'], $query)), 'uuid-1');
    }

    /**
     * @return array<string, string[]>
     */
    private function adminSecurityContexts(): array
    {
        /** @var EventAdmin $admin */
        $admin = (new \ReflectionClass(EventAdmin::class))->newInstanceWithoutConstructor();
        $contexts = $admin->getSecurityContexts();

        return $contexts[EventAdmin::SULU_ADMIN_SECURITY_SYSTEM]['Events'];
    }

    private function eventController(
        EntityManagerInterface $entityManager,
        SecurityCheckerInterface $securityChecker,
        ?ContentManagerInterface $contentManager = null,
        ?ViewHandlerInterface $viewHandler = null,
    ): EventController
    {
        return new EventController(
            $viewHandler ?? $this->createStub(ViewHandlerInterface::class),
            $this->createStub(TokenStorageInterface::class),
            $this->createStub(FieldDescriptorFactoryInterface::class),
            $this->createStub(DoctrineListBuilderFactoryInterface::class),
            $this->createStub(RestHelperInterface::class),
            $contentManager ?? $this->createStub(ContentManagerInterface::class),
            $entityManager,
            $this->createStub(DoctrineListRepresentationFactory::class),
            $this->createStub(DomainEventCollectorInterface::class),
            $this->createStub(TrashManagerInterface::class),
            $this->createStub(ContentWorkflowInterface::class),
            $securityChecker,
        );
    }
}
