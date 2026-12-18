<?php

namespace Drupal\tmdb;

use Drupal\imdb\Id;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;

final readonly class SeasonMetadata {

  private const int MAX_FETCHES = 4;

  public function __construct(
    private TmdbApiAdapter $adapter,
    private ImdbRating $ratings,
  ) {}

  /**
   * Read local data on render. Only follow-up requests may contact TMDb.
   * Episode numbers come from the stored season, never from the client.
   */
  public function load(int $id, int $season, Language $lang, array $episodes, ?int $offset = NULL): array {
    $titles = [];
    $ids = [];
    $next = NULL;
    $fetches = 0;
    $only_cached = $offset === NULL;

    if ($lang !== Language::en && !$offset) {
      $english = $this->adapter->getSeason($id, $season, Language::en, $only_cached);

      if ($english) {
        $titles = ['season' => $english['title']] + array_column($english['episodes'], 'name', 'episode_number');
      }
      elseif ($only_cached) {
        $next = 0;
      }
    }

    $count = count($episodes);

    for ($index = $offset ?? 0; $index < $count; $index++) {
      $number = $episodes[$index]['episode_number'];
      $imdb = $this->adapter->getEpisodeImdbId($id, $season, $number, TRUE);

      if ($imdb === NULL && $only_cached) {
        $next = 0;

        continue;
      }

      if ($imdb === NULL) {
        if ($fetches >= self::MAX_FETCHES) {
          $next = $index;

          break;
        }

        $fetches++;
        $imdb = $this->adapter->getEpisodeImdbId($id, $season, $number);
      }

      $ids[$number] = $imdb;
    }

    // Earlier episodes only contribute to the final season average.
    if ($next === NULL && $offset) {
      for ($index = 0; $index < $offset; $index++) {
        $number = $episodes[$index]['episode_number'];
        $ids[$number] = $this->adapter->getEpisodeImdbId($id, $season, $number, TRUE);
      }
    }

    return [
      'titles' => $titles,
      'ratings' => $this->ratings($ids, $next === NULL),
      'next' => $next,
    ];
  }

  /**
   * @param array<int, string|null> $ids
   *   IMDb IDs keyed by episode number. Missing IDs display no rating.
   */
  private function ratings(array $ids, bool $complete): array {
    $valid = array_filter($ids, static fn(?string $id) => $id !== NULL && Id::valid($id));
    $values = $this->ratings->getRatingMultiple($valid);
    $ratings = array_map(static fn(?string $id) => $values[$id ?? ''] ?? 0, $ids);

    if ($complete) {
      $ratings['season'] = $values ? round(array_sum($values) / count($values), 2) : 0;
    }

    return $ratings;
  }

}
