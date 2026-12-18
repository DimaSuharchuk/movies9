<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\TmdbLocalStorageFilePath;
use Tmdb\Exception\TmdbApiException;

final readonly class FindByImdbId extends Request {

  public function __construct(private string $imdb_id) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    $response = $api->client()->getFindApi()
      ->findBy($this->imdb_id, ['external_source' => 'imdb_id']);

    foreach ($response as $key => $items) {
      $bundle = match ($key) {
        'movie_results' => NodeBundle::movie,
        'tv_results' => NodeBundle::tv,
        default => NULL,
      };

      if ($bundle && isset($items[0]['id'])) {
        return ['type' => $bundle->name, 'tmdb_id' => $items[0]['id']];
      }
    }

    throw new TmdbApiException(
      TmdbApiException::STATUS_RESOURCE_NOT_FOUND,
      sprintf('Find API not found results for IMDB ID "%s".', $this->imdb_id)
    );
  }

  #[\Override]
  public function expand(array $data): array {
    $data['type'] = NodeBundle::tryFrom($data['type']);

    return $data;
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath('get_tmdb_id_from_imdb_id', $this->imdb_id);
  }

}
