<?php

namespace Drupal\mvs\Hook;

use Drupal\Core\Hook\Attribute\Hook;

final class Theme {

  #[Hook('theme')]
  public function theme(): array {
    return [
      'mvs_catalog' => [
        'variables' => [
          'genres' => [],
          'genre_limit' => NULL,
          'selected' => [],
          'items' => [],
          'ids' => [],
          'more' => FALSE,
        ],
      ],
      'movies_language_switcher' => [
        'variables' => [
          'active_label' => NULL,
          'compact' => FALSE,
          'links' => [],
        ],
      ],
      'mvs_error_page' => [
        'variables' => [
          'error_code' => NULL,
        ],
      ],
    ];
  }

}
