<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\TimeHelper;
use Drupal\node\NodeInterface;
use Drupal\tmdb\SeasonMetadata;
use Drupal\tmdb\SeriesRuntime;
use Drupal\tmdb\TmdbApiAdapter;

final class SeasonBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly DateHelper $dates,
    private readonly TimeHelper $time,
    private readonly SeasonMetadata $metadata,
    private readonly CreditsBuilder $credits,
  ) {}

  public function build(NodeInterface $node, int $season_number, Language $lang): array {
    $tmdb_id = (int) $node->field_tmdb_id->value;

    $seasons_count = $this->adapter
      ->getCommonFieldsByTmdbId(NodeBundle::tv, $tmdb_id, $lang)['number_of_seasons'] ?? 0;

    $season = $this->adapter->getSeason($tmdb_id, $season_number, $lang);

    if (!$season) {
      return [];
    }

    $minutes = SeriesRuntime::seasonMinutes($season['episodes']);
    $metadata = $this->metadata->load($tmdb_id, $season_number, $lang, $season['episodes']);
    $rating = $this->rating($metadata, 'season');

    if ($metadata['next'] !== NULL) {
      // The outer page URL can use a different language from this tab.
      $rating['#attributes']['data-season-metadata'] = "$lang->value/{$node->id()}/$season_number";
      $rating['#attached']['library'][] = 'tmdb/tmdb_field_post_update';
    }

    return [
      '#theme' => 'season',
      '#tabs' => $this->buildTabs($node->id(), $seasons_count, $season_number),
      '#poster_path' => $season['poster_path'],
      '#original_title' => $this->originalTitle($metadata, 'season', $lang),
      '#title' => $season['title'],
      '#imdb_rating' => $rating,
      '#episodes_count' => [
        '#theme' => 'field_with_label',
        '#label' => $this->t('number of episodes', [], ['context' => 'Field label']),
        '#content' => count($season['episodes']),
      ],
      '#runtime' => $minutes ? [
        '#theme' => 'field_with_label',
        '#label' => $this->t('season runtime', [], ['context' => 'Field label']),
        '#content' => $this->time->formatTimeFromMinutes($minutes),
      ] : NULL,
      '#overview' => $season['overview'],
      '#episodes' => $this->buildEpisodes($season['episodes'], $metadata, $lang),
    ];
  }

  private function buildTabs(int $node_id, int $count, int $current): array {
    $tabs = [];

    for ($season = 1; $season <= $count; $season++) {
      $url = Url::fromRoute('mvs.season', [
        'node_id' => $node_id,
        'season' => $season,
      ]);
      $link = [
        '#type' => 'link',
        '#title' => $this->t('@i season', ['@i' => $season], ['context' => 'Seasons tabs']),
        '#url' => $url,
      ];

      if ($season === $current) {
        $link['#attributes']['class'][] = 'active';
        $link['#attributes']['aria-current'] = 'true';
      }

      (new Htmx())
        ->get($url)
        ->target('closest .field-seasons')
        ->swap('innerHTML')
        ->sync('.field-tabs:replace')
        ->applyTo($link);

      $tabs[] = $link;
    }

    return $tabs;
  }

  private function rating(array $metadata, int|string $key): array {
    if (!isset($metadata['ratings'][$key])) {
      return [
        '#type' => 'container',
        '#attributes' => ['data-episode-rating' => $key],
        'pending' => [
          '#theme' => 'field_with_label',
          '#label' => 'imdb',
          '#content' => [
            '#type' => 'component',
            '#component' => 'movies:inline-loader',
          ],
        ],
      ];
    }

    return [
      '#theme' => 'field_with_label',
      '#label' => 'imdb',
      '#content' => $metadata['ratings'][$key] ?: '–',
    ];
  }

  private function originalTitle(array $metadata, int|string $key, Language $lang): ?array {
    if ($lang === Language::en) {
      return NULL;
    }

    if (!$metadata['titles']) {
      return [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['field', 'field-original-title'],
          'data-episode-title' => $key,
        ],
        'pending' => [
          '#type' => 'component',
          '#component' => 'movies:inline-loader',
        ],
      ];
    }

    if (empty($metadata['titles'][$key])) {
      return NULL;
    }

    return [
      '#theme' => 'tmdb_field',
      '#content' => ['#plain_text' => $metadata['titles'][$key]],
      '#css_class' => 'original_title',
    ];
  }

  private function buildEpisodes(array $list, array $metadata, Language $lang): array {
    $episodes = [];

    foreach ($list as $episode) {
      $episodes[] = $this->buildEpisode($episode, $metadata, $lang);
    }

    return [
      '#theme' => 'episodes',
      '#content' => $episodes,
    ];
  }

  private function buildEpisode(array $episode, array $metadata, Language $lang): array {
    $number = $episode['episode_number'];

    return [
      '#theme' => 'episode',
      '#still_path' => $episode['still_path'],
      '#original_title' => $this->originalTitle($metadata, $number, $lang),
      '#title' => $episode['name'],
      '#episode_number' => $this->t('episode @i', ['@i' => $number]),
      '#air_date' => $this->dates->dateStringToReleaseDateFormat($episode['air_date']),
      '#runtime' => !empty($episode['runtime']) ? [
        '#theme' => 'field_with_label',
        '#label' => $this->t('episode runtime', [], ['context' => 'Field label']),
        '#content' => $this->time->formatTimeFromMinutes($episode['runtime']),
      ] : NULL,
      '#imdb_rating' => $this->rating($metadata, $number),
      '#overview' => $episode['overview'],
      '#guest_stars' => $this->credits->people($episode['guest_stars'] ?? [], use_container: FALSE),
    ];
  }

}
