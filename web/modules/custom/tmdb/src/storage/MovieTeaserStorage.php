<?php

namespace Drupal\tmdb\storage;

use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\MovieTeaserUpdate;

/**
 * @extends TeaserStorage<MovieTeaser>
 */
final class MovieTeaserStorage extends TeaserStorage {

  protected const string TABLE = 'tmdb_movie_teaser';
  protected const string DTO = MovieTeaser::class;

  public function saveMultiple(MovieTeaserUpdate ...$updates): void {
    $this->synchronize($updates);
  }

}
