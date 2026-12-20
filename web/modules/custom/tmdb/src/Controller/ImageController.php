<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\StreamWrapper\PrivateStream;
use Drupal\mvs\Constant;
use Drupal\tmdb\TmdbImage;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Apache serves existing AVIFs directly. Only misses reach this controller.
 */
final readonly class ImageController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private FileSystemInterface $files,
    #[Autowire(service: 'logger.channel.tmdb')]
    private LoggerInterface $logger,
  ) {}

  public function load(Request $request, string $size, string $filename): TrustedRedirectResponse {
    $file = TmdbImage::source($filename, $request->query->getString('t'));

    if ($file === NULL) {
      throw new NotFoundHttpException();
    }

    if (TmdbImage::enabled()) {
      $this->enqueue("$size.$file");
    }

    // The next visit should check the local file again.
    return new TrustedRedirectResponse(
      Constant::TMDB_IMAGE_BASE_URL . "$size/$file",
      302,
      ['Cache-Control' => 'private, no-store'],
    );
  }

  private function enqueue(string $name): void {
    $queue = PrivateStream::basePath() . '/tmdb-avif';
    $job = "$queue/$name";

    if (is_file($job)) {
      return;
    }

    // Exclusive creation deduplicates simultaneous misses.
    $create = FileSystemInterface::CREATE_DIRECTORY;

    if ($this->files->prepareDirectory($queue, $create)) {
      $handle = @fopen($job, 'x');

      if ($handle) {
        fclose($handle);

        return;
      }
    }

    if (!is_file($job)) {
      $this->logger->warning('Could not queue @job.', ['@job' => $job]);
    }
  }

}
