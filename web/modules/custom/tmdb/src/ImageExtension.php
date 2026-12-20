<?php

namespace Drupal\tmdb;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ImageExtension extends AbstractExtension {

  #[\Override]
  public function getFunctions(): array {
    return [new TwigFunction('tmdb_image', [TmdbImage::class, 'url'])];
  }

}
