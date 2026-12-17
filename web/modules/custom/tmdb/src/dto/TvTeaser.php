<?php

namespace Drupal\tmdb\dto;

final readonly class TvTeaser {

  use LocalizedTeaser;

  public function __construct(
    public int $tmdb_id,
    public ?string $title_uk,
    public ?string $title_en,
    public ?string $poster_uk,
    public ?string $poster_en,
    public ?string $imdb_id,
    public ?int $start_year,
    public ?int $end_year,
    public int $expires,
  ) {
  }

}
