<?php

namespace Drupal\tmdb;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\TimeHelper;
use Drupal\node\Entity\Node;
use Drupal\person\Avatar;
use Drupal\tmdb\enum\TmdbImageFormat;

/**
 * Class responsible for building season content and nested episode lists.
 */
class SeasonBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly DateHelper $date_helper,
    private readonly TimeHelper $time_helper,
    private readonly SeasonMetadata $metadata,
    private readonly Avatar $person_avatar,
  ) {
  }

  /**
   * Build all season content + nested episodes list.
   *
   * @param Node $node
   *   Node "tv".
   * @param int $season_number
   *   Number of season.
   * @param Language $lang
   *
   * @return array
   */
  public function buildSeason(Node $node, int $season_number, Language $lang): array {
    $tmdb_id = $node->{'field_tmdb_id'}->value;

    $seasons_count = $this->adapter
      ->getCommonFieldsByTmdbId(NodeBundle::tv, $tmdb_id, $lang)['number_of_seasons'] ?? 0;

    $season = $this->adapter->getSeason($tmdb_id, $season_number, $lang);

    // If the seasons are out of order, then it could be some kind of custom
    // show, don't output anything.
    if (!$season) {
      return [];
    }

    $minutes = SeriesRuntime::seasonMinutes($season['episodes']);
    $metadata = $this->metadata->load($tmdb_id, $season_number, $lang, $season['episodes']);
    $rating = $this->rating($metadata, 'season');

    if ($metadata['next'] !== NULL) {
      // The outer page URL can use a different language from this AJAX tab.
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
        '#content' => $this->time_helper->formatTimeFromMinutes($minutes),
      ] : NULL,
      '#overview' => $season['overview'],
      '#episodes' => $this->buildEpisodes($season['episodes'], $metadata, $lang),
    ];
  }

  /**
   * Build a navigation menu for seasons.
   *
   * @param int $node_id
   *   Node "tv" ID.
   * @param int $seasons_count
   *   Number of seasons in TV.
   * @param int $current_tab
   *   Number of current tab for add CSS class "active" for it.
   *
   * @return array
   */
  private function buildTabs(int $node_id, int $seasons_count, int $current_tab): array {
    $tabs = [];

    for ($i = 1; $i <= $seasons_count; $i++) {
      $tabs[] = $this->buildAjaxLink(
        $node_id,
        $i,
        $this->t('@i season', ['@i' => $i], ['context' => 'Seasons tabs']),
        $current_tab == $i
      );
    }

    return $tabs;
  }

  /**
   * Create an ajax link for season tabs nav.
   *
   * @param int $node_id
   *   Node "tv" ID.
   * @param string $season
   *   Season number.
   * @param string $link_title
   *   Title of tab shown on the page.
   * @param bool $is_active
   *   Is current tab an active tab.
   *
   * @return array
   *   Renderable array of an ajax link.
   */
  private function buildAjaxLink(int $node_id, string $season, string $link_title, bool $is_active = FALSE): array {
    return [
      '#type' => 'link',
      '#title' => $this->t($link_title, [], ['context' => 'Extra tabs']),
      '#url' => Url::fromRoute('mvs.season_tabs_ajax_handler', [
        'node_id' => $node_id,
        'season' => $season,
      ]),
      '#attributes' => [
        'class' => ['use-ajax', $is_active ? 'active' : ''],
      ],
    ];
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
    // Prepare guest stars.
    $stars = [];

    foreach ($episode['guest_stars'] as $star) {
      if (!$star['id']) {
        // Skip the person without ID (because it sometimes comes from the API),
        // because it's impossible to create a link to this entity.
        continue;
      }

      $stars[] = [
        '#theme' => 'person_teaser',
        '#tmdb_id' => $star['id'],
        '#avatar' => $this->person_avatar->build($star, TmdbImageFormat::w185),
        '#photo' => (bool) $star['profile_path'],
        '#name' => $star['name'],
        '#role' => $star['character'],
      ];
    }

    $stars_wrapper = NULL;

    if ($stars) {
      $stars_wrapper = [
        '#theme' => 'tmdb_avatars_list',
        '#items' => $stars,
        '#use_container' => FALSE,
      ];
    }

    // Build episode.
    return [
      '#theme' => 'episode',
      '#still_path' => $episode['still_path'],
      '#original_title' => $this->originalTitle($metadata, $episode['episode_number'], $lang),
      '#title' => $episode['name'],
      '#episode_number' => $this->t('episode @i', ['@i' => $episode['episode_number']]),
      '#air_date' => $this->date_helper->dateStringToReleaseDateFormat($episode['air_date']),
      '#runtime' => !empty($episode['runtime']) ? [
        '#theme' => 'field_with_label',
        '#label' => $this->t('episode runtime', [], ['context' => 'Field label']),
        '#content' => $this->time_helper->formatTimeFromMinutes($episode['runtime']),
      ] : NULL,
      '#imdb_rating' => $this->rating($metadata, $episode['episode_number']),
      '#overview' => $episode['overview'],
      '#guest_stars' => $stars_wrapper,
    ];
  }

}
