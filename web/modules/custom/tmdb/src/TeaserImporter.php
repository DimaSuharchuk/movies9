<?php

namespace Drupal\tmdb;

use Drupal\imdb\Id;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\enum\Omitted;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;

/**
 * Converts fresh TMDb responses before the file cache drops teaser fields.
 */
final readonly class TeaserImporter {

  public function __construct(
    private MovieTeaserStorage $movies,
    private TvTeaserStorage $tv,
  ) {
  }

  /**
   * A mixed search supplies media_type per result. Other lists have one type.
   */
  public function import(Language $lang, ?NodeBundle $bundle, array ...$lists): void {
    $movies = [];
    $tv = [];

    foreach ($lists as $list) {
      foreach ($list as $item) {
        $type = $bundle ?? NodeBundle::tryFrom($item['media_type'] ?? '');

        if (!$type || empty($item['id'])) {
          continue;
        }

        $update = $this->update($lang, $type, $item);

        if ($update instanceof MovieTeaserUpdate) {
          $movies[] = $update;
        }
        else {
          $tv[] = $update;
        }
      }
    }

    if ($movies) {
      $this->movies->saveMultiple(...$movies);
    }

    if ($tv) {
      $this->tv->saveMultiple(...$tv);
    }
  }

  public function update(Language $lang, NodeBundle $type, array $item): MovieTeaserUpdate|TvTeaserUpdate {
    $fields = $this->localizedFields($lang, $item);

    if ($type === NodeBundle::movie) {
      return new MovieTeaserUpdate(
        $item['id'],
        ...$fields,
        imdb_id: $this->imdbId($item),
        release_year: $this->year($item, 'release_date'),
      );
    }

    return new TvTeaserUpdate(
      $item['id'],
      ...$fields,
      imdb_id: $this->imdbId($item['external_ids'] ?? []),
      start_year: $this->year($item, 'first_air_date'),
      end_year: $this->endYear($item),
    );
  }

  private function localizedFields(Language $lang, array $item): array {
    $fields = [];
    $title = $item['title'] ?? $item['name'] ?? NULL;

    if ($title !== NULL && $title !== '') {
      $fields['title_' . $lang->value] = $title;
    }

    if (array_key_exists('poster_path', $item)) {
      $path = $item['poster_path'];

      if (!$path) {
        $fields['poster_' . $lang->value] = NULL;
      }
      elseif (preg_match('~^/([a-zA-Z0-9]{1,27})\.jpg$~D', $path, $matches)) {
        $fields['poster_' . $lang->value] = $matches[1];
      }
    }

    return $fields;
  }

  private function imdbId(array $item): string|Omitted {
    if (!array_key_exists('imdb_id', $item)) {
      return Omitted::Field;
    }

    $id = $item['imdb_id'];

    // An explicit absence is known until refresh. Missing keys stay unknown.
    return $id && Id::valid($id) ? $id : '';
  }

  private function year(array $item, string $field): int|Omitted|null {
    if (!array_key_exists($field, $item)) {
      return Omitted::Field;
    }

    $date = $item[$field];

    return $date ? (int) substr($date, 0, 4) : NULL;
  }

  private function endYear(array $item): int|Omitted|null {
    return match ($item['in_production'] ?? NULL) {
      TRUE => NULL,
      FALSE => $this->year($item, 'last_air_date'),
      default => Omitted::Field,
    };
  }

}
