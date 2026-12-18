<?php

namespace Drupal\imdb;

use Drupal\Core\Database\Connection;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ImdbRating {

  private array $loaded = [];

  public function __construct(
    private readonly Connection $database,
    private readonly RatingsFile $file,
    private readonly LoggerInterface $logger,
  ) {}

  public function count(): int {
    return (int) $this->database->select('imdb_rating')->countQuery()
      ->execute()->fetchField();
  }

  public function preload(array $ids): void {
    $this->getRatingMultiple($ids);
  }

  public function getRating(string $imdb_id): float {
    if (!isset($this->loaded[$imdb_id])) {
      $this->preload([$imdb_id]);
    }

    return $this->loaded[$imdb_id] ?? 0.0;
  }

  public function getRatingMultiple(array $imdb_ids): array {
    $ratings = [];
    $missing = [];

    foreach ($imdb_ids as $id) {
      if (isset($this->loaded[$id])) {
        $ratings[$id] = $this->loaded[$id];
      }
      elseif (is_string($id) && Id::valid($id)) {
        $missing[$id] = $id;
      }
    }

    if (!$missing) {
      return $ratings;
    }

    $stored = $this->database->select('imdb_rating', 'r')
      ->fields('r', ['imdb_id', 'rating'])
      ->condition('imdb_id', array_values($missing), 'IN')
      ->execute()
      ->fetchAllKeyed();

    foreach ($stored as $id => $rating) {
      $ratings[$id] = (float) $rating;
      unset($missing[$id]);
    }

    if ($missing) {
      try {
        $new = $this->file->read($missing);
      }
      catch (RuntimeException $e) {
        $this->logger->error('IMDb lookup failed: @error', ['@error' => $e->getMessage()]);
        $new = [];
      }

      $this->save($new);
      $ratings += $new ?: array_fill_keys($missing, 0.0);
    }

    $this->loaded += $ratings;

    return $ratings;
  }

  public function refresh(array $ids): void {
    $this->file->refresh();
    $ratings = $this->file->read($ids);
    $transaction = $this->database->startTransaction();

    try {
      $this->database->delete('imdb_rating')->execute();
      $this->save($ratings);
    }
    catch (\Throwable $e) {
      $transaction->rollBack();

      throw $e;
    }

    $this->loaded = $ratings;
  }

  private function save(array $ratings): void {
    foreach (array_chunk($ratings, 1000, TRUE) as $chunk) {
      $query = $this->database->upsert('imdb_rating')
        ->key('imdb_id')
        ->fields(['imdb_id', 'rating']);

      foreach ($chunk as $id => $rating) {
        $query->values([$id, $rating]);
      }

      $query->execute();
    }
  }

}
