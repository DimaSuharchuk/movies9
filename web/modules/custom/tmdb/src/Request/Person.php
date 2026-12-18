<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class Person extends Request {

  public function __construct(
    private TeaserImporter $importer,
    private int $tmdb_id,
    private Language $lang,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    $params = [
      'language' => $this->lang->name,
      'append_to_response' => 'movie_credits,tv_credits,images',
    ];

    return $api->client()->getPeopleApi()->getPerson($this->tmdb_id, $params);
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'person',
      "{$this->tmdb_id}_{$this->lang->name}",
    );
  }

  #[\Override]
  public function prepare(array $data): array {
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

    if ($images = $data['images']['profiles'] ?? []) {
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
