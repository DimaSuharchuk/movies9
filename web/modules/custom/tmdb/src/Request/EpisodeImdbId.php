<?php

namespace Drupal\tmdb\Request;

use Drupal\tmdb\Api;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class EpisodeImdbId extends Request {

  public function __construct(
    private int $tv_tmdb_id,
    private int $season_number,
    private int $episode_number,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    return $api->client()
      ->getTvEpisodeApi()
      ->getExternalIds($this->tv_tmdb_id, $this->season_number, $this->episode_number);
  }

  #[\Override]
  public function prepare(array $data): array {
    return ['imdb_id' => $data['imdb_id']];
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'episode_imdb_ids',
      "{$this->tv_tmdb_id}_{$this->season_number}_$this->episode_number"
    );
  }

}
