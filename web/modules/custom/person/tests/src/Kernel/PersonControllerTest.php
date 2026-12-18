<?php

namespace Drupal\Tests\person\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\person\Controller\PersonController;
use Drupal\tmdb\TmdbApiAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

#[Group('person')]
#[RunTestsInSeparateProcesses]
final class PersonControllerTest extends KernelTestBase {

  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy',
    'mvs', 'imdb', 'person', 'tmdb',
  ];

  public function testProfileAndGalleryUseTmdbId(): void {
    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->exactly(2))
      ->method('getPerson')
      ->with(1336, Language::en)
      ->willReturn(['name' => 'Jet Li', 'images' => ['/photo.jpg']]);
    $this->container->set('tmdb.adapter', $adapter);
    $controller = PersonController::create($this->container);
    $page = $controller->page(1336);

    $this->assertFalse($this->container->get('entity_type.manager')->hasDefinition('person'));
    $this->assertSame('Jet Li', $page['#title']);
    $link = $page['#tabs']['gallery'];
    $this->assertSame(1336, $link['#url']->getRouteParameters()['tmdb_id']);
    $this->assertContains('core/drupal.htmx', $link['#attached']['library']);

    $gallery = $controller->tab(1336, 'gallery');
    $this->assertSame('tmdb:photo-gallery', $gallery['#content']['#component']);
    $this->assertSame(['/photo.jpg'], $gallery['#content']['#props']['images']);
  }

  public function testMissingProfile(): void {
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $adapter->method('getPerson')->willReturn([]);
    $this->container->set('tmdb.adapter', $adapter);

    $this->expectException(NotFoundHttpException::class);
    PersonController::create($this->container)->page(123);
  }

  public function testTemporaryFailure(): void {
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $adapter->method('getPerson')->willReturn(NULL);
    $this->container->set('tmdb.adapter', $adapter);

    $this->expectException(ServiceUnavailableHttpException::class);
    PersonController::create($this->container)->tab(123, 'filmography');
  }

}
