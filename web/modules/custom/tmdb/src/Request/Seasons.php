<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\Language;
use Drupal\tmdb\Api;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class Seasons extends Request {

  public function __construct(
    private int $tv_tmdb_id,
    private int $season_number,
    private Language $lang,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    return $api->client()
      ->getTvSeasonApi()
      ->getSeason($this->tv_tmdb_id, $this->season_number, [
        'language' => $this->lang->name,
      ]);
  }

  #[\Override]
  public function prepare(array $data): array {
    $season = [
      'title' => $data['name'],
      'overview' => $data['overview'],
      'poster_path' => $data['poster_path'],
    ];

    $allowed_episode_fields = [
      'air_date',
      'episode_number',
      'id',
      'name',
      'overview',
      'still_path',
      'runtime',
    ];
    $season['episodes'] = $this->fields(
      $data['episodes'],
      $allowed_episode_fields
    );

    foreach ($season['episodes'] as $key => $episode) {
      $season['episodes'][$key]['guest_stars'] = $this->fields(
        $data['episodes'][$key]['guest_stars'] ?? [],
        self::CAST_FIELDS,
      );
    }

    return $season;
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'seasons',
      "{$this->tv_tmdb_id}_{$this->season_number}_{$this->lang->name}"
    );
  }

}
