<?php

namespace Drupal\tmdb\builder;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\person\Avatar;
use Drupal\tmdb\enum\TmdbImageFormat;

final class CreditsBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly Avatar $avatar,
  ) {}

  public function crew(array $crew, array $creators, bool $tv): array {
    $build = [];

    if ($items = $this->people($creators)) {
      $build['creators'] = $items;
      $build['creators']['#title'] = $this->t('Created by', [], ['context' => 'Field label']);
    }

    if ($crew) {
      $this->sortByJob($crew);
      $build['crew'] = $this->people($crew);

      if ($tv && $build['crew']) {
        $build['crew']['#title'] = $this->t('Crew', [], ['context' => 'Field label']);
      }
    }

    return $build;
  }

  public function people(array $people, bool $use_container = TRUE): array {
    $items = [];
    $has_missing_photos = FALSE;

    foreach ($people as $person) {
      if (empty($person['id'])) {
        continue;
      }

      $photo = !empty($person['profile_path']);
      $has_missing_photos = $has_missing_photos || !$photo;
      $items[] = [
        '#theme' => 'person_teaser',
        '#tmdb_id' => $person['id'],
        '#avatar' => $this->avatar->build($person, TmdbImageFormat::w185),
        '#photo' => $photo,
        '#name' => $person['name'],
        '#role' => $person['character'] ?? NULL,
        '#department' => $person['department'] ?? NULL,
        '#job' => $person['job'] ?? NULL,
      ];
    }

    if (!$items) {
      return [];
    }

    return [
      '#theme' => 'tmdb_avatars_list',
      '#use_container' => $use_container,
      '#has_missing_photos' => $has_missing_photos,
      '#items' => $items,
    ];
  }

  private function sortByJob(array &$crew): void {
    $order = file_get_contents(__DIR__ . '/../../files/departments.yaml')
      |> Yaml::decode(...);
    $departments = array_keys($order) |> array_flip(...);
    $jobs = array_flip(array_merge(...array_values($order)));

    usort($crew, static function (array $a, array $b) use ($departments, $jobs): int {
      if ($a['department'] === $b['department']) {
        return ($jobs[$a['job']] ?? 0) <=> ($jobs[$b['job']] ?? 0);
      }

      return ($departments[$a['department']] ?? 0) <=> ($departments[$b['department']] ?? 0);
    });
  }

}
