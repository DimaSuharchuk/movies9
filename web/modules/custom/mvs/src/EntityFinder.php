<?php

namespace Drupal\mvs;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\mvs\enum\NodeBundle;

final readonly class EntityFinder {

  public function __construct(
    private EntityTypeManagerInterface $entities,
  ) {}

  public function nodeId(NodeBundle $bundle, int $tmdb_id): ?int {
    $ids = $this->nodes()
      ->condition('type', [$bundle->value], 'IN')
      ->condition('field_tmdb_id', [$tmdb_id], 'IN')
      ->range(0, 1)
      ->execute();

    return reset($ids) ?: NULL;
  }

  public function randomApprovedId(): ?int {
    $ids = $this->nodes()
      ->condition('field_approved', TRUE)
      ->addTag('random_sort')
      ->range(0, 1)
      ->execute();

    return reset($ids) ?: NULL;
  }

  public function genreIds(array $tmdb_ids): array {
    return $this->entities->getStorage('taxonomy_term')->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', ['genre'], 'IN')
      ->condition('field_tmdb_id', $tmdb_ids, 'IN')
      ->execute();
  }

  public function countNodes(?NodeBundle $bundle = NULL, bool $approved = FALSE): int {
    $query = $this->nodes();

    if ($bundle) {
      $query->condition('type', [$bundle->value], 'IN');
    }

    if ($approved) {
      $query->condition('field_approved', TRUE);
    }

    return count($query->execute());
  }

  private function nodes(): QueryInterface {
    return $this->entities->getStorage('node')->getQuery()->accessCheck(FALSE);
  }

}
