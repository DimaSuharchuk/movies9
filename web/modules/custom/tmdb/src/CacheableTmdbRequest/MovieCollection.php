<?php

namespace Drupal\tmdb\CacheableTmdbRequest;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

class MovieCollection extends CacheableTmdbRequest {

  /**
   * @param TeaserImporter $importer
   * @param int $collection_id
   * @param \Drupal\mvs\enum\Language $lang
   */
  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly int $collection_id,
    private readonly Language $lang,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  protected function request(): array {
    return $this->connect
      ->getCollectionsApi()
      ->getCollection($this->collection_id, [
        'language' => $this->lang->name,
      ]);
  }

  /**
   * {@inheritDoc}
   */
  protected function massageBeforeSave(array $data): array {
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

  /**
   * {@inheritDoc}
   */
  protected function getStorageFilePath(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'movie_collection',
      "{$this->collection_id}_{$this->lang->name}"
    );
  }

}
