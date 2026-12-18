<?php

namespace Drupal\mvs;

use Drupal\tmdb\enum\TmdbImageFormat;

trait ImageBuilder {

  public function buildTmdbImageRenderableArray(TmdbImageFormat $format, string $tmdb_image_path, string $alt): array {
    $uri = Constant::TMDB_IMAGE_BASE_URL . $format->name . $tmdb_image_path;

    return $this->buildImageRenderableArray($uri, $alt, $format);
  }

  public function buildImageRenderableArray(string $uri, ?string $alt = '', ?TmdbImageFormat $format = NULL): array {
    $build = [
      '#theme' => 'image',
      '#uri' => $uri,
    ];

    if ($alt !== NULL && $alt !== '') {
      $build['#title'] = $alt;
      $build['#alt'] = $alt;
    }

    if ($format && $format !== TmdbImageFormat::original) {
      $build['#width'] = (int) $format->value;
      $build['#height'] = (int) round($build['#width'] * 1.5);
    }

    return $build;
  }

}
