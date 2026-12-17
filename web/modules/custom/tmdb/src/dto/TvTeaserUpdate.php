<?php

namespace Drupal\tmdb\dto;

use Drupal\tmdb\enum\Omitted;

final readonly class TvTeaserUpdate {

  public function __construct(
    public int $tmdb_id,
    public string|Omitted|null $title_uk = Omitted::Field,
    public string|Omitted|null $title_en = Omitted::Field,
    public string|Omitted|null $poster_uk = Omitted::Field,
    public string|Omitted|null $poster_en = Omitted::Field,
    public string|Omitted|null $imdb_id = Omitted::Field,
    public int|Omitted|null $start_year = Omitted::Field,
    public int|Omitted|null $end_year = Omitted::Field,
  ) {
  }

}
