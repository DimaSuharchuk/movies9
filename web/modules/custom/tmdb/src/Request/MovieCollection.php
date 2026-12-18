<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class MovieCollection extends Request {

  public function __construct(
    private TeaserImporter $importer,
    private int $collection_id,
    private Language $lang,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    return $api->client()
      ->getCollectionsApi()
      ->getCollection($this->collection_id, [
        'language' => $this->lang->name,
      ]);
  }

  #[\Override]
  public function prepare(array $data): array {
    $this->importer->import($this->lang, NodeBundle::movie, $data['parts']);

    $dates = [];

    foreach ($data['parts'] as $part) {
      $dates[$part['id']] = ($part['release_date'] ?? '') ?: '9999-12-31';
    }

    asort($dates, SORT_STRING);

    return [
      'id' => $data['id'],
      'name' => $data['name'],
      'poster_path' => $data['poster_path'],
      'movies' => array_keys($dates),
    ];
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'movie_collection',
      "{$this->collection_id}_{$this->lang->name}"
    );
  }

}
