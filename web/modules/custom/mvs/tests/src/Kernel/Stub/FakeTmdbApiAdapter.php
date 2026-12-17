<?php

namespace Drupal\Tests\mvs\Kernel\Stub;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\TmdbApiAdapter;

class FakeTmdbApiAdapter extends TmdbApiAdapter {

  public function __construct() {
  }

  public function getCommonFieldsByTmdbId(NodeBundle $bundle, int $tmdb_id, Language $lang, bool $only_cached = FALSE): ?array {
    return ['genres_ids' => [1, 2]];
  }

  public function ensureTeaser(NodeBundle $bundle, int $id, Language $lang): MovieTeaser {
    return new MovieTeaser($id, 'Fake title UA', 'Fake Title', 'uk', 'en', 'tt1234567', 2000, 0);
  }

}
