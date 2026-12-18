<?php

namespace Drupal\mvs\enum;

use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;

enum Language: string {

  case en = 'en';
  case uk = 'uk';

  public static function content(LanguageManagerInterface $languages): Language {
    $language = $languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);

    return self::from($language->getId());
  }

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
