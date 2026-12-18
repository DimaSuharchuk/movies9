<?php

namespace Drupal\tmdb\builder;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbTeaser;

final readonly class CollectionBuilder {

  use ImageBuilder;

  public function __construct(
    private TmdbApiAdapter $adapter,
    private TmdbTeaser $teasers,
  ) {}

  public function build(int $id, Language $lang): array {
    $collection = $this->adapter->getCollectionById($id, $lang);

    if (!$collection) {
      return ['#markup' => '', '#cache' => ['max-age' => 0]];
    }

    $build = [
      '#theme' => 'collection',
      '#title' => $collection['name'],
      '#items' => $this->teasers->buildTmdbTeasers($collection['movies'], NodeBundle::movie, $lang),
    ];

    if ($poster = $collection['poster_path'] ?? NULL) {
      $build['#poster'] = $this->buildTmdbImageRenderableArray(
        TmdbImageFormat::w400,
        $poster,
        $collection['name'],
      );
    }

    return $build;
  }

}
