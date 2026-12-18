<?php

namespace Drupal\tmdb\enum;

enum TmdbSearchType: string {

  case multi = 'multi';
  case movies = 'movies';
  case tv = 'tv';
  case persons = 'persons';

  public function search(): int {
    return match ($this) {
      self::multi => 0,
      self::movies => 1,
      self::tv => 2,
      self::persons => 3,
    };
  }

}
