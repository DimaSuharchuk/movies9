<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\person\Avatar;
use Drupal\tmdb\enum\TmdbImageFormat;

final class SearchMiniTeaserBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly Avatar $avatar,
  ) {}

  public function build(array $items): array {
    $build = [];

    foreach ($items as $item) {
      $type = $item['type'];

      if ($type === 'person') {
        $build[] = $this->person($item);
      }
      elseif ($type === 'movie' || $type === 'tv') {
        $build[] = [
          '#theme' => 'media_mini_teaser',
          '#bundle' => $type,
          '#tmdb_id' => $item['id'],
          '#title' => $item['label'],
          '#poster' => $item['poster'],
          '#year' => $item['year'],
        ];
      }
    }

    return $build;
  }

  private function person(array $person): array {
    $department = $person['known_for_department'] ?? NULL;

    return [
      '#theme' => 'person_mini_teaser',
      '#tmdb_id' => $person['id'],
      '#name' => $person['name'],
      '#avatar' => $this->avatar->build($person, TmdbImageFormat::w92),
      '#department' => $department ? $this->t($department, [], ['context' => 'known for']) : '',
    ];
  }

}
