<?php

namespace Drupal\mvs;

final class Constant {

  const TMDB_IMAGE_BASE_URL = 'https://image.tmdb.org/t/p/';

  const GENDER_WOMAN = 1;

  const GENDER_MAN = 2;

  const UNDEFINED_WOMAN_IMAGE = '/themes/custom/movies/assets/undefined-woman.svg';

  const UNDEFINED_MAN_IMAGE = '/themes/custom/movies/assets/undefined-man.svg';

  const UNDEFINED_PERSON_IMAGE = '/themes/custom/movies/assets/undefined-person.svg';

  const int GENRE_ID_ANIMATION = 86;

  const EXCLUDED_GENRES_TMDB_IDS = [
    10763, // News
    10764, // Reality
    10767, // Talk
  ];

  private function __construct() {}

}
