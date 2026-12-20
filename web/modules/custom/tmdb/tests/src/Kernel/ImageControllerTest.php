<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tmdb\Controller\ImageController;
use Drupal\tmdb\TmdbImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class ImageControllerTest extends KernelTestBase {

  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy',
    'mvs', 'imdb', 'person', 'tmdb',
  ];

  #[\Override]
  protected function setUp(): void {
    parent::setUp();
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
  }

  #[TestWith(['jpg'])]
  #[TestWith(['png'])]
  #[TestWith(['jpeg'])]
  #[TestWith(['webp'])]
  public function testWarmup(string $extension): void {
    $path = "/test.$extension";
    $url = TmdbImage::url('w185', $path);
    $full = str_replace('/w185/', '/w400/', $url);
    $this->assertSame(TmdbImage::url('w400', $path), $full);
    $this->assertStringContainsString('/images/w400/test.avif?t=', $full);
    $absolute = TmdbImage::url('w400', $path, TRUE);
    $this->assertStringEndsWith($full, rawurldecode($absolute));

    $controller = ImageController::create($this->container);
    $request = Request::create($full);

    for ($i = 0; $i < 2; $i++) {
      $response = $controller->load($request, 'w400', 'test.avif');
      $this->assertTrue($response->isRedirect("https://image.tmdb.org/t/p/w400$path"));
      $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    $queue = $this->siteDirectory . '/private/tmdb-avif';
    $this->assertFileExists("$queue/w400.test.$extension");
    $this->assertCount(1, new \FilesystemIterator($queue));
  }

  public function testDisabled(): void {
    $this->setSetting('tmdb_avif', FALSE);
    $url = TmdbImage::url('w400', '/test.jpg');
    $this->assertSame('https://image.tmdb.org/t/p/w400/test.jpg', $url);
  }

  public function testInvalidToken(): void {
    $controller = ImageController::create($this->container);
    $request = Request::create(TmdbImage::url('w400', '/other.jpg'));

    $this->expectException(NotFoundHttpException::class);
    $controller->load($request, 'w400', 'test.avif');
  }

}
