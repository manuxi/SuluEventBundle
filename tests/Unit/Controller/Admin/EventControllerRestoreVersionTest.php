<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluEventBundle\Controller\Admin\EventController;
use Manuxi\SuluEventBundle\Domain\Event\Event\RestoredEvent;
use Manuxi\SuluEventBundle\Entity\Event;
use Manuxi\SuluEventBundle\Entity\EventDimensionContent;
use Manuxi\SuluEventBundle\ListBuilder\DoctrineListRepresentationFactory;
use Manuxi\SuluEventBundle\Repository\EventRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * A version has no route, its normalized "url" is null. Copied as it is, the null reaches the mandatory route
 * property and Sulu throws "Expected a route value for the mandatory property "url"".
 */
class EventControllerRestoreVersionTest extends TestCase
{
    public function testTheUrlOfTheVersionIsNotCopied(): void
    {
        $event = new Event();
        $restored = new EventDimensionContent($event);
        $restored->setTitle('Old title');

        $repository = $this->createMock(EventRepository::class);
        $repository->method('findByUuid')->with($event->getUuid())->willReturn($event);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->expects($this->once())->method('flush');

        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->expects($this->once())
            ->method('copy')
            ->with(
                $event,
                ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en', 'version' => 1700000000],
                $event,
                ['stage' => DimensionContentInterface::STAGE_DRAFT, 'locale' => 'en'],
                ['ignoredAttributes' => ['url']],
            )
            ->willReturn($restored);
        $contentManager->method('normalize')->willReturn(['title' => 'Old title']);

        $collector = $this->createMock(DomainEventCollectorInterface::class);
        $collector->expects($this->once())->method('collect')->with($this->isInstanceOf(RestoredEvent::class));

        $viewHandler = $this->createMock(ViewHandlerInterface::class);
        $viewHandler->method('handle')->willReturn(new Response());

        $controller = new EventController(
            $viewHandler,
            $this->createMock(TokenStorageInterface::class),
            $this->createMock(FieldDescriptorFactoryInterface::class),
            $this->createMock(DoctrineListBuilderFactoryInterface::class),
            $this->createMock(RestHelperInterface::class),
            $contentManager,
            $entityManager,
            $this->createMock(DoctrineListRepresentationFactory::class),
            $collector,
            $this->createMock(TrashManagerInterface::class),
            $this->createMock(ContentWorkflowInterface::class),
            $this->createMock(SecurityCheckerInterface::class),
        );

        $response = $controller->postTriggerAction(
            new Request(['action' => 'restore', 'version' => '1700000000', 'locale' => 'en']),
            $event->getUuid(),
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
