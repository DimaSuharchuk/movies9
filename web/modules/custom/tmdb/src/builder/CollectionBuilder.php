<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbTeaser;

final readonly class CollectionBuilder implements TrustedCallbackInterface {

  use ImageBuilder;

  public function __construct(
    private TmdbApiAdapter $adapter,
    private TmdbTeaser $teasers,
  ) {}

  public function build(int $id, Language $lang): array {
    return [
      '#theme' => 'collection',
      '#pre_render' => [[$this, 'prepareCollection']],
      '#collection_id' => $id,
      '#language' => $lang,
      '#cache' => [
        'keys' => ['tmdb', 'collection', $id, $lang->value],
        'contexts' => ['languages'],
      ],
    ];
  }

  public static function trustedCallbacks(): array {
    return ['prepareCollection'];
  }

  public function prepareCollection(array $build): array {
    $lang = $build['#language'];
    $collection = $this->adapter->getCollectionById($build['#collection_id'], $lang);

    if (!$collection) {
      return ['#markup' => '', '#cache' => ['max-age' => 0]];
    }

    $build['#title'] = $collection['name'];
    $build['#items'] = $this->teasers->buildTmdbTeasers($collection['movies'], NodeBundle::movie, $lang);

    if ($poster = $collection['poster_path']) {
      $build['#poster'] = $this->buildTmdbImageRenderableArray(
        TmdbImageFormat::w400,
        $poster,
        $collection['name'],
      );
    }

    return $build;
  }

}
