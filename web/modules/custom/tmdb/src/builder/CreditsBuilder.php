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

  public function cast(array $cast): array {
    return $this->people($cast);
  }

  public function crew(array $crew, array $creators, bool $tv): array {
    $build = [];

    if ($creators) {
      $build['creators'] = $this->people($creators);
      $build['creators']['#title'] = $this->t('Created by', [], ['context' => 'Field label']);
    }

    if ($crew) {
      $this->sortByJob($crew);
      $build['crew'] = $this->people($crew);

      if ($tv) {
        $build['crew']['#title'] = $this->t('Crew', [], ['context' => 'Field label']);
      }
    }

    return $build;
  }

  private function people(array $people): array {
    $items = [];

    foreach ($people as $person) {
      $items[] = [
        '#theme' => 'person_teaser',
        '#tmdb_id' => $person['id'],
        '#avatar' => $this->avatar->build($person, TmdbImageFormat::w185),
        '#photo' => (bool) $person['profile_path'],
        '#name' => $person['name'],
        '#role' => $person['character'] ?? NULL,
        '#department' => $person['department'] ?? NULL,
        '#job' => $person['job'] ?? NULL,
      ];
    }

    return [
      '#theme' => 'tmdb_avatars_list',
      '#items' => $items,
    ];
  }

  private function sortByJob(array &$crew): void {
    $order = Yaml::decode(file_get_contents(__DIR__ . '/../../files/departments.yaml'));
    $departments = array_flip(array_keys($order));
    $jobs = array_flip(array_merge(...array_values($order)));

    usort($crew, static function (array $a, array $b) use ($departments, $jobs): int {
      if ($a['department'] === $b['department']) {
        return ($jobs[$a['job']] ?? 0) <=> ($jobs[$b['job']] ?? 0);
      }

      return ($departments[$a['department']] ?? 0) <=> ($departments[$b['department']] ?? 0);
    });
  }

}
