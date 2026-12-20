<?php

namespace Drupal\movies\Hook;

use Drupal\Core\Hook\Attribute\Hook;

final class MoviesHooks {

  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $variables['media'] = $variables['elements']['#media'] ?? [];

    if ($variables['view_mode'] === 'teaser') {
      $node = $variables['node'];
      $variables['bundle'] = $node->getType();
      $variables['tmdb_id'] = $node->field_tmdb_id->value;
    }
  }

  #[Hook('form_user_login_form_alter')]
  public function alterLoginForm(array &$form): void {
    $form['#attached']['library'][] = 'movies/login';
  }

  // SDC metadata does not support aggregate_target in libraryOverrides.
  #[Hook('library_info_alter')]
  public function alterLibraries(array &$libraries, string $extension): void {
    if ($extension === 'snowfall') {
      $libraries['effect']['aggregate_target'] = ['css' => TRUE, 'js' => TRUE];
    }

    if ($extension !== 'core') {
      return;
    }

    $header = [
      'header',
      'search',
      'theme-switcher',
      'random-movie-button',
      'stand-with-ukraine',
    ];

    foreach ($header as $component) {
      $libraries["components.movies--$component"]['aggregate_target'] = [
        'css' => 'movies-header',
        'js' => 'movies-header',
      ];
    }

    foreach (['media-details', 'media-tabs'] as $component) {
      $libraries["components.movies--$component"]['aggregate_target']['css'] = 'movies-details';
    }

    $libraries['components.movies--youtube-preview']['aggregate_target']['css'] = TRUE;
  }

}
