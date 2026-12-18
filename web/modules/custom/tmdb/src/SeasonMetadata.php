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
    $ratings = [];
    $next = NULL;
    $fetches = 0;

    if ($lang !== Language::en && !$offset) {
      $english = $this->adapter->getSeason($id, $season, Language::en, $offset === NULL);

      if ($english) {
        $titles = ['season' => $english['title']] + array_column($english['episodes'], 'name', 'episode_number');
      }
      elseif ($offset === NULL) {
        $next = 0;
      }
    }

    $count = count($episodes);

    for ($index = $offset ?? 0; $index < $count; $index++) {
      $number = $episodes[$index]['episode_number'];
      $imdb = $this->adapter->getEpisodeImdbId($id, $season, $number, TRUE);

      if ($imdb === NULL && $offset === NULL) {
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

      if ($imdb && Id::valid($imdb)) {
        $ids[$number] = $imdb;
      }
      else {
        $ratings[$number] = 0;
      }
    }

    // Only the final batch needs previous episodes for the season average.
    if ($next === NULL && $offset) {
      for ($index = 0; $index < $offset; $index++) {
        $number = $episodes[$index]['episode_number'];
        $imdb = $this->adapter->getEpisodeImdbId($id, $season, $number, TRUE);

        if ($imdb && Id::valid($imdb)) {
          $ids[$number] = $imdb;
        }
        else {
          $ratings[$number] = 0;
        }
      }
    }

    $values = $this->ratings->getRatingMultiple($ids);

    foreach ($ids as $number => $imdb) {
      $ratings[$number] = $values[$imdb] ?? 0;
    }

    if ($next === NULL) {
      $ratings['season'] = $values ? round(array_sum($values) / count($values), 2) : 0;
    }

    return [
      'titles' => $titles,
      'ratings' => $ratings,
      'next' => $next,
    ];
  }

}
