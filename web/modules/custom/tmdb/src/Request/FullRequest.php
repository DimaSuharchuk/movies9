<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class FullRequest extends Request {

  public function __construct(
    private TeaserImporter $importer,
    private NodeBundle $bundle,
    private int $tmdb_id,
    private Language $lang,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    return $api->details($this->bundle, $this->tmdb_id, [
      'language' => $this->lang->value,
      'append_to_response' => 'recommendations,similar,videos,credits',
      'include_video_language' => $this->lang === Language::uk ? 'uk,en' : 'en',
    ]);
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      $this->bundle->name,
      "{$this->tmdb_id}_{$this->lang->name}"
    );
  }

  #[\Override]
  public function prepare(array $data): array {
    $this->importer->import(
      $this->lang,
      $this->bundle,
      $data['similar']['results'] ?? [],
      $data['recommendations']['results'] ?? [],
      [$data],
    );

    return [
      'common' => $this->common($data),
      'cast' => $this->fields($data['credits']['cast'] ?? [], self::CAST_FIELDS),
      'crew' => $this->fields($data['credits']['crew'] ?? [], [
        'department', 'gender', 'id', 'job', 'name', 'profile_path',
      ]),
      'videos' => $this->videos($data['videos']['results'] ?? []),
      'recommendations' => $this->related($data['recommendations'] ?? []),
      'similar' => $this->related($data['similar'] ?? []),
    ];
  }

  private function common(array $data): array {
    $common = [
      'site' => $data['homepage'],
      'overview' => $data['overview'],
      'production_companies' => $this->fields($data['production_companies'], ['logo_path', 'name']),
      'genres_ids' => array_column($data['genres'], 'id'),
    ];

    if ($this->bundle === NodeBundle::movie) {
      $common['release_date'] = $data['release_date'];
      $common['runtime'] = $data['runtime'];

      if (isset($data['belongs_to_collection']['id'])) {
        $common['collection_id'] = $data['belongs_to_collection']['id'];
      }

      return $common;
    }

    $common['created_by'] = $this->fields($data['created_by'], ['id', 'name', 'gender', 'profile_path']);
    $common['networks'] = $this->fields($data['networks'], ['name', 'logo_path']);
    $common['number_of_episodes'] = $data['number_of_episodes'];
    $common['number_of_seasons'] = $data['number_of_seasons'];
    $runtimes = $data['episode_run_time'] ?? [];

    if (is_array($runtimes) && $runtimes) {
      $common['episode_run_time'] = round(array_sum($runtimes) / count($runtimes));
    }

    return $common;
  }

  /**
   * Keep localized trailers first and sort once when writing the file.
   */
  private function videos(array $results): array {
    $videos = [];

    foreach ($results as $video) {
      if ($video['site'] === 'YouTube') {
        $videos[] = [
          'key' => $video['key'],
          'name' => $video['name'],
          'size' => $video['size'],
          'language' => $video['iso_639_1'] ?? $this->lang->value,
        ];
      }
    }

    usort($videos, function (array $a, array $b): int {
      $local_a = $a['language'] === $this->lang->value;
      $local_b = $b['language'] === $this->lang->value;

      return ($local_b <=> $local_a) ?: ($b['size'] <=> $a['size']);
    });

    return $videos;
  }

}
