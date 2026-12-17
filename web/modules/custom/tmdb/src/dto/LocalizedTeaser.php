<?php

namespace Drupal\tmdb\dto;

use Drupal\mvs\enum\Language;

trait LocalizedTeaser {

  public function title(Language $lang): ?string {
    return $lang === Language::uk ? $this->title_uk : $this->title_en;
  }

  public function posterPath(Language $lang): ?string {
    $hash = $lang === Language::uk ? $this->poster_uk : $this->poster_en;

    return $hash ? "/$hash.jpg" : NULL;
  }

}
