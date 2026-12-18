<?php

namespace Drupal\tmdb\storage;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\enum\TmdbSearchType;

final readonly class SearchStorage {

  public function __construct(
    private Connection $database,
    private TimeInterface $time,
  ) {}

  public function fresh(string $phrase, Language $lang, TmdbSearchType $type): bool {
    $expires = $this->database->select('tmdb_search_index', 's')
      ->fields('s', ['expires'])
      ->condition('phrase', $phrase)
      ->condition('langcode', $lang->search())
      ->condition('search_type', $type->search())
      ->execute()
      ->fetchField();

    return $expires > $this->time->getRequestTime();
  }

  public function refresh(string $phrase, Language $lang, TmdbSearchType $type): void {
    $this->database->merge('tmdb_search_index')
      ->keys([
        'phrase' => $phrase,
        'langcode' => $lang->search(),
        'search_type' => $type->search(),
      ])
      ->fields(['expires' => $this->time->getRequestTime() + 30 * 86400])
      ->execute();
  }

}
