<?php

namespace Drupal\tmdb\CacheableTmdbRequest;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorageFilePath;
use Tmdb\Exception\UnexpectedResponseException;

class FullRequest extends CacheableTmdbRequest {

  /**
   * @param TeaserImporter $importer
   * @param \Drupal\mvs\enum\NodeBundle $bundle
   * @param int $tmdb_id
   * @param \Drupal\mvs\enum\Language $lang
   */
  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly NodeBundle $bundle,
    private readonly int $tmdb_id,
    private readonly Language $lang,
  ) {
  }

  /**
   * Fetch a summary without creating a page file or importing related lists.
   */
  public function fetchTeaser(): MovieTeaserUpdate|TvTeaserUpdate {
    $this->connect = $this->createClient();
    $data = $this->details(['language' => $this->lang->value]);

    if (($data['id'] ?? NULL) !== $this->tmdb_id) {
      throw new UnexpectedResponseException('Missing or mismatched TMDb ID.');
    }

    return $this->importer->update($this->lang, $this->bundle, $data);
  }

  protected function request(): array {
    return $this->details([
      'language' => $this->lang->value,
      'append_to_response' => 'recommendations,similar,videos,credits',
      'include_video_language' => $this->lang === Language::uk ? 'uk,en' : 'en',
    ]);
  }

  private function details(array $options): array {
    $api = $this->nodeApi($this->bundle);

    if ($this->bundle === NodeBundle::movie) {
      return $api->getMovie($this->tmdb_id, $options);
    }

    $options['append_to_response'] = isset($options['append_to_response'])
      ? $options['append_to_response'] . ',external_ids'
      : 'external_ids';

    return $api->getTvshow($this->tmdb_id, $options);
  }

  /**
   * @inheritDoc
   */
  protected function getStorageFilePath(): TmdbLocalStorageFilePath {
    return new TmdbLocalStorageFilePath(
      $this->bundle->name,
      "{$this->tmdb_id}_{$this->lang->name}"
    );
  }

  /**
   * @inheritDoc
   */
  protected function massageBeforeSave(array $data): array {
    $this->importer->import(
      $this->lang,
      $this->bundle,
      $data['similar']['results'] ?? [],
      $data['recommendations']['results'] ?? [],
      [$data],
    );

    $common = NodeBundle::movie === $this->bundle ? $this->purgeMovieCommonFields($data) : $this->purgeTvCommonFields($data);
    $cast = $this->purgeCastFields($data);
    $crew = $this->purgeCrewFields($data);
    $videos = $this->purgeVideosFields($data);
    $recommendations = $this->purgeRecommendationsFields($data['recommendations'] ?? []);
    $similar = $this->purgeRecommendationsFields($data['similar'] ?? []);

    return [
      'common' => $common,
      'cast' => $cast,
      'crew' => $crew,
      'videos' => $videos,
      'recommendations' => $recommendations,
      'similar' => $similar,
    ];
  }

  /**
   * Purge common fields of the movie.
   *
   * @param array $data
   *
   * @return array
   */
  private function purgeMovieCommonFields(array $data): array {
    // Add simple fields.
    $filtered = [
      'site' => $data['homepage'],
      'overview' => $data['overview'],
      'production_companies' => $this->allowedFieldsFilter($data['production_companies'], [
        'logo_path',
        'name',
      ]),
      'release_date' => $data['release_date'],
      'runtime' => $data['runtime'],
    ];
    // Check and add collection ID if the movie belongs to some.
    if ($data['belongs_to_collection']) {
      $filtered['collection_id'] = $data['belongs_to_collection']['id'];
    }
    // Collect only genres' IDs.
    $filtered['genres_ids'] = array_column($data['genres'], 'id');

    return $filtered;
  }

  /**
   * Purge common fields of the TV show.
   *
   * @param array[] $data
   *
   * @return array[]
   */
  private function purgeTvCommonFields(array $data): array {
    // Add simple fields.
    $filtered = [
      'created_by' => $this->allowedFieldsFilter($data['created_by'], [
        'id',
        'name',
        'gender',
        'profile_path',
      ]),
      'site' => $data['homepage'],
      'networks' => $this->allowedFieldsFilter($data['networks'], [
        'name',
        'logo_path',
      ]),
      'number_of_episodes' => $data['number_of_episodes'],
      'number_of_seasons' => $data['number_of_seasons'],
      'overview' => $data['overview'],
      'production_companies' => $this->allowedFieldsFilter($data['production_companies'], [
        'logo_path',
        'name',
      ]),
    ];
    // Collect only genres' IDs.
    $filtered['genres_ids'] = array_column($data['genres'], 'id');
    // Get average episode runtime.
    if ($time_arr = $data['episode_run_time']) {
      if (is_array($time_arr)) {
        $filtered['episode_run_time'] = round(array_sum($time_arr) / count($time_arr));
      }
    }

    return $filtered;
  }

  /**
   * Purge fields of cast arrays.
   *
   * @param array[] $data
   *
   * @return array[]
   */
  private function purgeCastFields(array $data): array {
    $allowed_fields = [
      'character',
      'gender',
      'id',
      'name',
      'profile_path',
    ];

    return $this->allowedFieldsFilter($data['credits']['cast'] ?? [], $allowed_fields);
  }

  /**
   * Purge fields of crew arrays.
   *
   * @param array[] $data
   *
   * @return array[]
   */
  private function purgeCrewFields(array $data): array {
    $allowed_fields = [
      'department',
      'gender',
      'id',
      'job',
      'name',
      'profile_path',
    ];

    return $this->allowedFieldsFilter($data['credits']['crew'] ?? [], $allowed_fields);
  }

  /**
   * Keep localized trailers first and sort once when writing the file.
   */
  private function purgeVideosFields(array $data): array {
    $videos = [];

    foreach ($data['videos']['results'] ?? [] as $video) {
      if ($video['site'] === 'YouTube') {
        $videos[] = [
          'key' => $video['key'],
          'name' => $video['name'],
          'size' => $video['size'],
          'language' => $video['iso_639_1'] ?? $this->lang->value,
        ];
      }
    }

    usort($videos, function (array $a, array $b): int {
      $local_a = $a['language'] === $this->lang->value;
      $local_b = $b['language'] === $this->lang->value;

      return ($local_b <=> $local_a) ?: ($b['size'] <=> $a['size']);
    });

    return $videos;
  }

}
