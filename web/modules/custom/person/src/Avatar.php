<?php

namespace Drupal\person;

use Drupal\mvs\Constant;
use Drupal\mvs\ImageBuilder;
use Drupal\tmdb\enum\TmdbImageFormat;

final class Avatar {

  use ImageBuilder;

  /**
   * Builds a TMDb portrait or a fallback avatar.
   */
  public function build(array $person, TmdbImageFormat $format): array {
    $name = $person['name'] ?? '';

    if (!empty($person['profile_path'])) {
      return $this->buildTmdbImageRenderableArray($format, $person['profile_path'], $name);
    }

    $uri = match ((int) ($person['gender'] ?? 0)) {
      Constant::GENDER_MAN => Constant::UNDEFINED_MAN_IMAGE,
      Constant::GENDER_WOMAN => Constant::UNDEFINED_WOMAN_IMAGE,
      default => Constant::UNDEFINED_PERSON_IMAGE,
    };

    return $this->buildImageRenderableArray($uri, $name, $format);
  }

}
