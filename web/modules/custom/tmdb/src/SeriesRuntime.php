<?php

namespace Drupal\tmdb;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;

/**
 * Sum episode minutes outside the page request, resuming long series in batches.
 */
final readonly class SeriesRuntime {

  private const int MAX_FETCHES = 3;
  private const int PROGRESS_TTL = 3600;
  private const int RESULT_TTL = 86400;

  public function __construct(
    private TmdbApiAdapter $adapter,
    private CacheBackendInterface $cache,
    private LockBackendInterface $lock,
    private TimeInterface $time,
  ) {}

  public static function seasonMinutes(array $episodes): int {
    return array_sum(array_column($episodes, 'runtime'));
  }

  private function cacheKey(int $id, array $common): string {
    $seasons = $common['number_of_seasons'];
    $episodes = $common['number_of_episodes'] ?? 0;

    return "tmdb:runtime:$id:$seasons:$episodes";
  }

  public function cached(int $id, array $common): ?int {
    return $this->cache->get($this->cacheKey($id, $common))->data ?? NULL;
  }

  /**
   * NULL means pending, zero means there is no duration to display.
   */
  public function calculate(int $id, Language $lang): ?int {
    $common = $this->adapter->getCommonFieldsByTmdbId(NodeBundle::tv, $id, $lang, TRUE);
    $count = $common['number_of_seasons'] ?? 0;

    if (!$count) {
      return 0;
    }

    $minutes = $this->cached($id, $common);

    if ($minutes !== NULL) {
      return $minutes;
    }

    $key = $this->cacheKey($id, $common);

    if (!$this->lock->acquire($key, 60)) {
      return NULL;
    }

    try {
      return $this->batch($key, $id, $count, $lang);
    }
    finally {
      $this->lock->release($key);
    }
  }

  private function batch(string $key, int $id, int $count, Language $lang): ?int {
    $progress = "$key:progress";
    [$next, $minutes] = $this->cache->get($progress)->data ?? [1, 0];
    $other = $lang === Language::uk ? Language::en : Language::uk;
    $fetches = 0;
    $now = $this->time->getRequestTime();

    for ($number = $next; $number <= $count; $number++) {
      // Episode runtimes are the same in both translations.
      $season = $this->adapter->getSeason($id, $number, $lang, TRUE)
        ?? $this->adapter->getSeason($id, $number, $other, TRUE);

      if (!$season) {
        if ($fetches >= self::MAX_FETCHES) {
          $this->cache->set($progress, [$number, $minutes], $now + self::PROGRESS_TTL);

          return NULL;
        }

        $fetches++;
        $season = $this->adapter->getSeason($id, $number, $lang);

        if (!$season) {
          return 0;
        }
      }

      $minutes += self::seasonMinutes($season['episodes']);
    }

    $this->cache->set($key, $minutes, $now + self::RESULT_TTL);

    if ($next > 1) {
      $this->cache->delete($progress);
    }

    return $minutes;
  }

}
