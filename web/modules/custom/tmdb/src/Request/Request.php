<?php

namespace Drupal\tmdb\Request;

use Drupal\tmdb\Api;
use Drupal\tmdb\TmdbLocalStorage;
use Drupal\tmdb\TmdbLocalStorageFilePath;

abstract readonly class Request {

  protected const array CAST_FIELDS = ['character', 'gender', 'id', 'name', 'profile_path'];

  abstract public function path(): TmdbLocalStorageFilePath;

  abstract public function fetch(Api $api): array;

  public function prepare(array $data): array {
    return $data;
  }

  public function expand(array $data): array {
    return $data;
  }

  public function load(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path): ?array {
    return $storage->load($path);
  }

  public function save(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path, array $data): void {
    $storage->save($path, $data);
  }

  protected function fields(array $raw, array $allowed_fields): array {
    $purged = [];

    foreach ($raw as $i => $item) {
      foreach ($allowed_fields as $field) {
        $purged[$i][$field] = $item[$field] ?? NULL;
      }
    }

    return $purged;
  }

  protected function related(array $data): array {
    return [
      'results' => $this->rankedIds($data['results'] ?? []),
      'total_pages' => $data['total_pages'] ?? 1,
    ];
  }

  /**
   * Preserve the TMDb rating order without storing ratings on every list.
   */
  protected function rankedIds(array $items): array {
    $ratings = [];

    foreach ($items as $item) {
      $ratings[$item['id']] = $item['vote_average'] ?? 0;
    }

    arsort($ratings, SORT_NUMERIC);

    return array_keys($ratings);
  }

}
