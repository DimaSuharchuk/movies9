<?php

namespace Drupal\mvs;

final class Constant {

  public const string TMDB_IMAGE_BASE_URL = 'https://image.tmdb.org/t/p/';

  public const int GENDER_WOMAN = 1;

  public const int GENDER_MAN = 2;

  public const string UNDEFINED_WOMAN_IMAGE = '/themes/custom/movies/assets/undefined-woman.svg';

  public const string UNDEFINED_MAN_IMAGE = '/themes/custom/movies/assets/undefined-man.svg';

  public const string UNDEFINED_PERSON_IMAGE = '/themes/custom/movies/assets/undefined-person.svg';

  public const int GENRE_ID_ANIMATION = 86;

  public const array EXCLUDED_GENRES_TMDB_IDS = [
    10763, // News
    10764, // Reality
    10767, // Talk
  ];

  private function __construct() {}

}
