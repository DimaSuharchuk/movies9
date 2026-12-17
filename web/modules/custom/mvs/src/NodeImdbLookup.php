<?php

namespace Drupal\mvs;

use Drupal\Core\Database\Connection;
use Drupal\mvs\enum\NodeBundle;

/**
 * Resolve IMDb IDs only for titles that have a local node.
 */
final readonly class NodeImdbLookup {

  public function __construct(
    private Connection $database,
  ) {}

  /**
   * @return array<int, string>
   *   IMDb IDs keyed by node ID.
   */
  public function find(?array $ids = NULL, bool $approved = FALSE): array {
    if ($ids === []) {
      return [];
    }

    $query = NULL;

    foreach (NodeBundle::cases() as $bundle) {
      $part = $this->database->select("tmdb_{$bundle->value}_teaser", 't');
      $part->innerJoin('node__field_tmdb_id', 'n', 'n.field_tmdb_id_value = t.tmdb_id');
      $part->fields('n', ['entity_id'])
        ->fields('t', ['imdb_id'])
        ->condition('n.bundle', $bundle->value)
        ->condition('n.deleted', 0)
        ->condition('t.imdb_id', '', '<>');

      if ($ids) {
        $part->condition('t.imdb_id', $ids, 'IN');
      }

      if ($approved) {
        $part->innerJoin('node__field_approved', 'a', 'a.entity_id = n.entity_id');
        $part->condition('a.field_approved_value', 1)
          ->condition('a.deleted', 0);
      }

      if ($query) {
        $query->union($part, 'ALL');
      }
      else {
        $query = $part;
      }
    }

    return $query->execute()->fetchAllKeyed();
  }

}
