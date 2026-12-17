<?php

namespace Drupal\person\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;

final class PersonThemeHooks {

  #[Hook('theme')]
  public function theme(): array {
    return [
      'person' => [
        'render element' => 'elements',
        'initial preprocess' => self::class . ':preprocessPerson',
      ],
    ];
  }

  public function preprocessPerson(array &$variables): void {
    foreach (Element::children($variables['elements']) as $key) {
      $variables['content'][$key] = $variables['elements'][$key];
    }
  }

  #[Hook('theme_suggestions_person')]
  public function themeSuggestionsPerson(array $variables): array {
    return ['person__' . $variables['elements']['#view_mode']];
  }

}
