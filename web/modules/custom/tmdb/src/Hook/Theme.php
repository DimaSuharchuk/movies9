<?php

namespace Drupal\tmdb\Hook;

use Drupal\Core\Hook\Attribute\Hook;

final class Theme {

  #[Hook('theme')]
  public function theme(): array {
    return [
      'tmdb_field' => [
        'variables' => [
          'content' => NULL,
          'css_class' => NULL,
        ],
      ],
      'field_with_label' => [
        'variables' => [
          'label' => NULL,
          'content' => NULL,
        ],
      ],
      'replaceable_field' => [
        'variables' => [
          'content' => NULL,
        ],
      ],
      'collection' => [
        'variables' => [
          'title' => NULL,
          'poster' => NULL,
          'items' => NULL,
        ],
      ],
      'tmdb_items_list' => [
        'variables' => [
          'title' => NULL,
          'items' => NULL,
          'use_container' => TRUE,
        ],
      ],
      'tmdb_avatars_list' => [
        'variables' => [
          'title' => NULL,
          'items' => NULL,
          'use_container' => TRUE,
        ],
      ],
      'tmdb_attachable_teasers_wrapper' => [
        'variables' => [
          'tmdb_attachable_teasers' => NULL,
        ],
      ],
      'tmdb_attachable_teasers' => [
        'variables' => [
          'type' => NULL,
          'items' => NULL,
          'page' => NULL,
          'more_button' => NULL,
        ],
      ],
      'tmdb_teasers' => [
        'variables' => [
          'items' => [],
        ],
      ],
      'tmdb_teaser' => [
        'variables' => [
          'bundle' => NULL,
          'tmdb_id' => NULL,
          'poster' => NULL,
          'imdb_rating' => NULL,
          'title' => NULL,
          'original_title' => NULL,
        ],
      ],
      'person_teaser' => [
        'variables' => [
          'tmdb_id' => NULL,
          'avatar' => NULL,
          'photo' => FALSE,
          'name' => NULL,
          'role' => NULL,
          'department' => NULL,
          'job' => NULL,
        ],
      ],
      'videos' => [
        'variables' => [
          'language' => NULL,
          'items' => NULL,
        ],
      ],
      'season' => [
        'variables' => [
          'tabs' => NULL,
          'poster_path' => NULL,
          'original_title' => NULL,
          'title' => NULL,
          'imdb_rating' => NULL,
          'episodes_count' => NULL,
          'runtime' => NULL,
          'overview' => NULL,
          'episodes' => NULL,
        ],
      ],
      'episodes' => [
        'variables' => [
          'content' => NULL,
        ],
      ],
      'episode' => [
        'variables' => [
          'still_path' => NULL,
          'original_title' => NULL,
          'title' => NULL,
          'episode_number' => NULL,
          'air_date' => NULL,
          'runtime' => NULL,
          'imdb_rating' => NULL,
          'overview' => NULL,
          'guest_stars' => NULL,
        ],
      ],
      'container_wrapper' => [
        'variables' => [
          'content' => NULL,
        ],
      ],
      'movie_mini_teaser' => [
        'variables' => [
          'tmdb_id' => NULL,
          'title' => NULL,
          'poster' => NULL,
          'year' => NULL,
        ],
      ],
      'tv_mini_teaser' => [
        'variables' => [
          'tmdb_id' => NULL,
          'title' => NULL,
          'poster' => NULL,
          'year' => NULL,
        ],
      ],
      'person_mini_teaser' => [
        'variables' => [
          'tmdb_id' => NULL,
          'name' => NULL,
          'avatar' => NULL,
          'department' => NULL,
        ],
      ],
    ];
  }

}
