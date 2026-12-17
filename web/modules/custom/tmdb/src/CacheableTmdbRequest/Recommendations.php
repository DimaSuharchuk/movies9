<?php

namespace Drupal\tmdb\CacheableTmdbRequest;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;

class Recommendations extends CacheableTmdbRequest {

  /**
   * @param TeaserImporter $importer
   * @param \Drupal\mvs\enum\NodeBundle $bundle
   * @param int $tmdb_id
   * @param \Drupal\mvs\enum\Language $lang
   * @param int $page
   */
  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly NodeBundle $bundle,
    private readonly int $tmdb_id,
    private readonly Language $lang,
    private readonly int $page,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  protected function request(): array {
    return $this
      ->nodeApi($this->bundle)
      ->getRecommendations($this->tmdb_id, [
          'language' => $this->lang->name,
          'page' => $this->page,
        ]
      );
  }

  /**
   * {@inheritDoc}
   */
  protected function massageBeforeSave(array $data): array {
    if (!isset($data['results'])) {
      return [];
    }

    $this->importer->import($this->lang, $this->bundle, $data['results']);

    return $this->purgeRecommendationsFields($data);
  }

  /**
   * {@inheritDoc}
   */
  protected function getStorageFilePath(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      'recommendations',
      "{$this->tmdb_id}_$this->page",
      [
        $this->lang->name,
        $this->bundle->name,
      ]
    );
  }

}
