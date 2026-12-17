<?php

namespace Drupal\tmdb\dto;

use Drupal\Core\StringTranslation\TranslatableMarkup;

final readonly class MediaProperty {

  public function __construct(
    public string|TranslatableMarkup $label,
    public string|int|float|array|TranslatableMarkup $value,
  ) {}

}
