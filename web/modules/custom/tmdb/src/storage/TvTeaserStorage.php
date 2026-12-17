<?php

namespace Drupal\tmdb\storage;

use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\dto\TvTeaserUpdate;

/**
 * @extends TeaserStorage<TvTeaser>
 */
final class TvTeaserStorage extends TeaserStorage {

  protected const string TABLE = 'tmdb_tv_teaser';
  protected const string DTO = TvTeaser::class;

  public function saveMultiple(TvTeaserUpdate ...$updates): void {
    $this->synchronize($updates);
  }

}
