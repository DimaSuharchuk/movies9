<?php

namespace Drupal\mvs\enum;

enum Language: string {

  case en = 'en';
  case uk = 'uk';

  public function search(): int {
    return match ($this) {
      self::uk => 0,
      self::en => 1,
    };
  }

  public function locale(): string {
    return match ($this) {
      self::en => 'en_US',
      self::uk => 'uk_UA',
    };
  }

}
