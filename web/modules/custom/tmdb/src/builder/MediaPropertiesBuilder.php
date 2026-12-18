<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\mvs\TimeHelper;
use Drupal\node\NodeInterface;
use Drupal\tmdb\dto\MediaProperty;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\SeriesRuntime;

final class MediaPropertiesBuilder {

  use ImageBuilder;
  use StringTranslationTrait;

  public function __construct(
    private readonly DateHelper $dates,
    private readonly TimeHelper $time,
    private readonly SeriesRuntime $runtime,
  ) {}

  /**
   * @return array<string, MediaProperty>
   *   Visible properties in display order, keyed by CSS class suffix.
   */
  public function build(NodeInterface $node, array $common, MovieTeaser|TvTeaser|null $teaser, float $rating): array {
    $fields = [];

    if ($rating) {
      $fields['imdb-rating'] = new MediaProperty('imdb', $rating);
    }

    if ($imdb = $teaser?->imdb_id) {
      $fields['imdb-id'] = new MediaProperty('imdb id', $imdb);
    }

    if ($node->bundle() === NodeBundle::movie->value) {
      $fields += $this->movie($common);
    }
    else {
      $fields += $this->series($node, $common, $teaser);
    }

    $site = $common['site'] ?? '';

    if (
      preg_match('~^https?://~i', $site)
      && ($host = parse_url($site, PHP_URL_HOST))
    ) {
      $fields['site'] = new MediaProperty(
        $this->t('site', [], ['context' => 'Field label']),
        [
          '#type' => 'link',
          '#title' => $host,
          '#url' => Url::fromUri($site),
          '#attributes' => ['target' => '_blank'],
        ],
      );
    }

    if ($logos = $this->logos($common['networks'] ?? [])) {
      $fields['networks'] = new MediaProperty(
        $this->t('networks', [], ['context' => 'Field label']),
        $logos,
      );
    }

    if ($logos = $this->logos($common['production_companies'] ?? [])) {
      $fields['production-companies'] = new MediaProperty(
        $this->t('production companies', [], ['context' => 'Field label']),
        $logos,
      );
    }

    return $fields;
  }

  private function logos(array $companies): array {
    $logos = [];

    foreach ($companies as $company) {
      if (empty($company['logo_path'])) {
        continue;
      }

      $logos[] = $this->buildTmdbImageRenderableArray(
        TmdbImageFormat::w92,
        $company['logo_path'],
        $company['name'],
      );
    }

    return $logos;
  }

  private function movie(array $common): array {
    $fields = [];

    $date = $this->dates->dateStringToReleaseDateFormat($common['release_date'] ?? NULL);

    if ($date) {
      $fields['movie-release-date'] = new MediaProperty(
        $this->t('release date', [], ['context' => 'Field label']),
        $date,
      );
    }

    if ($minutes = $common['runtime'] ?? NULL) {
      $fields['runtime'] = new MediaProperty(
        $this->t('duration', [], ['context' => 'Field label']),
        $this->time->formatTimeFromMinutes($minutes),
      );
    }

    return $fields;
  }

  private function series(NodeInterface $node, array $common, ?TvTeaser $tv): array {
    $fields = [];

    if ($tv?->start_year) {
      $fields['tv-release-years'] = new MediaProperty(
        $this->t('release years', [], ['context' => 'Field label']),
        $tv->start_year . '–' . $tv->end_year,
      );
    }

    if ($seasons = $common['number_of_seasons'] ?? NULL) {
      $fields['number-of-seasons'] = new MediaProperty(
        $this->t('number of seasons', [], ['context' => 'Field label']),
        $seasons,
      );
    }

    if ($episodes = $common['number_of_episodes'] ?? NULL) {
      $fields['number-of-episodes'] = new MediaProperty(
        $this->t('number of episodes', [], ['context' => 'Field label']),
        $episodes,
      );
    }

    if ($seasons && ($duration = $this->duration($node, $common))) {
      $fields['tv-runtime'] = new MediaProperty(
        $this->t('series duration', [], ['context' => 'Field label']),
        $duration,
      );
    }

    if ($minutes = $common['episode_run_time'] ?? NULL) {
      $fields['episode-runtime'] = new MediaProperty(
        $this->t('episode runtime', [], ['context' => 'Field label']),
        '~' . $this->time->formatTimeFromMinutes($minutes),
      );
    }

    return $fields;
  }

  private function duration(NodeInterface $node, array $common): string|array|null {
    $key = $this->runtime->cacheKey($node->field_tmdb_id->value, $common);
    $minutes = $this->runtime->cached($key);

    if ($minutes !== NULL) {
      return $minutes ? $this->time->formatTimeFromMinutes($minutes) : NULL;
    }

    $url = Url::fromRoute('tmdb.series_runtime', ['node' => $node->id()], [
      'language' => $node->language(),
    ]);

    return [
      '#type' => 'container',
      '#attributes' => [
        'data-series-runtime' => $url->toString(),
        'data-seasons' => $common['number_of_seasons'],
      ],
      '#attached' => ['library' => ['tmdb/series_runtime']],
      'loader' => [
        '#type' => 'component',
        '#component' => 'movies:inline-loader',
      ],
    ];
  }

}
