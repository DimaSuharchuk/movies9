<?php

namespace Drupal\tmdb\CacheableTmdbRequest;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

class Person extends CacheableTmdbRequest {

  /**
   * @param TeaserImporter $importer
   * @param int $tmdb_id
   * @param \Drupal\mvs\enum\Language $lang
   */
  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly int $tmdb_id,
    private readonly Language $lang,
  ) {
  }

  /**
   * @inheritDoc
   */
  protected function request(): array {
    $params = [
      'language' => $this->lang->name,
      'append_to_response' => 'movie_credits,tv_credits,images',
    ];

    return $this->connect->getPeopleApi()->getPerson($this->tmdb_id, $params);
  }

  /**
   * @inheritDoc
   */
  protected function getStorageFilePath(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'person',
      "{$this->tmdb_id}_{$this->lang->name}",
    );
  }

  /**
   * @inheritDoc
   */
  protected function massageBeforeSave(array $data): array {
    $movie_credits = $data['movie_credits'] ?? [];
    $tv_credits = $data['tv_credits'] ?? [];

    $this->importer->import(
      $this->lang,
      NodeBundle::movie,
      $movie_credits['cast'] ?? [],
      $movie_credits['crew'] ?? [],
    );
    $this->importer->import(
      $this->lang,
      NodeBundle::tv,
      $tv_credits['cast'] ?? [],
      $tv_credits['crew'] ?? [],
    );

    $filtered = [
      'id' => $data['id'],
      'name' => $data['name'],
      'profile_path' => $data['profile_path'],
      'biography' => $data['biography'],
      'also_known_as' => $data['also_known_as'],
      'birthday' => $data['birthday'],
      'deathday' => $data['deathday'],
      'gender' => $data['gender'],
      'known_for_department' => $data['known_for_department'],
      'place_of_birth' => $data['place_of_birth'],
    ];

    if ($images = $this->allowedFieldsFilter($data['images']['profiles'] ?? [], ['file_path'])) {
      $filtered['images'] = array_column($images, 'file_path');
    }

    foreach (['cast', 'crew'] as $role) {
      $movies = $this->rankedIds($movie_credits[$role] ?? []);
      $tv = $this->rankedIds($tv_credits[$role] ?? []);

      $filtered['combined_credits'][$role] = array_filter([
        'movie' => $movies,
        'tv' => $tv,
      ]);
    }

    return $filtered;
  }

}
