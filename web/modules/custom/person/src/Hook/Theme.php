<?php

namespace Drupal\person\Hook;

use Drupal\Core\Hook\Attribute\Hook;

final class Theme {

  #[Hook('theme')]
  public function theme(): array {
    return [
      'person' => [
        'variables' => [
          'profile' => [],
          'avatar' => NULL,
          'tabs' => [],
          'initial_tab' => [],
        ],
      ],
    ];
  }

}
