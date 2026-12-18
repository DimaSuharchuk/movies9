<?php

namespace Drupal\imdb;

final class Id {

  public const string PATTERN = 'tt[0-9]{7,8}';

  public static function valid(string $id): bool {
    return preg_match('/^' . self::PATTERN . '$/D', $id) === 1;
  }

}
