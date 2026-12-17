<?php

namespace Drupal\tmdb\storage;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\enum\Omitted;

/**
 * @template T of MovieTeaser|TvTeaser
 */
abstract class TeaserStorage {

  private const int LIFETIME = 100 * 86400;

  /** @var array<int, T|null> Single lookups shared by full page fields. */
  private array $loaded = [];

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly CacheTagsInvalidatorInterface $invalidator,
  ) {
  }

  public function cacheTag(int $tmdb_id): string {
    return static::TABLE . ':' . $tmdb_id;
  }

  /**
   * @return T|null
   */
  public function load(int $id): MovieTeaser|TvTeaser|null {
    if (!array_key_exists($id, $this->loaded)) {
      $this->loaded[$id] = $this->loadMultiple([$id])[$id] ?? NULL;
    }

    return $this->loaded[$id];
  }

  /**
   * Includes expired records so callers can refresh them on demand.
   *
   * @param int[] $ids
   *
   * @return array<int, T>
   *   Teasers keyed by TMDb ID.
   */
  public function loadMultiple(array $ids): array {
    if (!$ids) {
      return [];
    }

    $result = $this->database->select(static::TABLE, 't')
      ->fields('t')
      ->condition('tmdb_id', $ids, 'IN')
      ->execute();

    $teasers = [];
    $class = static::DTO;

    while ($row = $result->fetchAssoc()) {
      $teasers[$row['tmdb_id']] = new $class(...$row);
    }

    return $teasers;
  }

  /**
   * @param MovieTeaserUpdate[]|TvTeaserUpdate[] $updates
   *   Fresh data from TMDb, including partial responses.
   */
  protected function synchronize(array $updates): void {
    $incoming = $this->mergeUpdates($updates);
    $stored = $this->loadMultiple(array_keys($incoming));
    $now = $this->time->getRequestTime();
    $expires = $now + self::LIFETIME;
    $writes = [];
    $expired = [];
    $tags = [];

    foreach ($incoming as $id => $fields) {
      unset($this->loaded[$id]);
      $current = $stored[$id] ?? NULL;

      if ($current) {
        foreach ($fields as $field => $value) {
          if ($current->$field === $value) {
            unset($fields[$field]);
          }
        }

        if (!$fields) {
          if ($current->expires <= $now) {
            $expired[] = $id;
          }

          continue;
        }

        $tags[] = $this->cacheTag($id);
      }

      // Only write supplied changes, preserving concurrent translations.
      $row = ['tmdb_id' => $id, 'expires' => $expires] + $fields;
      $columns = array_keys($row);
      $key = implode(',', $columns);
      $writes[$key] ??= $this->database->upsert(static::TABLE)
        ->key('tmdb_id')
        ->fields($columns);
      $writes[$key]->values($row);
    }

    // A failed batch must not leave changed rows with valid cache tags.
    $transaction = count($writes) > 1 ? $this->database->startTransaction() : NULL;

    try {
      foreach ($writes as $write) {
        $write->execute();
      }
    }
    catch (\Throwable $exception) {
      $transaction?->rollBack();

      throw $exception;
    }

    $transaction?->commitOrRelease();

    if ($tags) {
      $this->invalidator->invalidateTags($tags);
    }

    if ($expired) {
      $this->database->update(static::TABLE)
        ->fields(['expires' => $expires])
        ->condition('tmdb_id', $expired, 'IN')
        ->execute();
    }
  }

  /**
   * Merge overlapping credits and translations before reading existing rows.
   *
   * @param MovieTeaserUpdate[]|TvTeaserUpdate[] $updates
   */
  private function mergeUpdates(array $updates): array {
    $incoming = [];

    foreach ($updates as $update) {
      foreach ($update as $field => $value) {
        if ($field === 'tmdb_id' || $value === Omitted::Field) {
          continue;
        }

        if (
          $value !== NULL
          && ($field === 'title_uk' || $field === 'title_en')
        ) {
          $value = mb_substr($value, 0, 128);
        }

        $incoming[$update->tmdb_id][$field] = $value;
      }
    }

    return $incoming;
  }

}
