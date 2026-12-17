<?php

namespace Drupal\tmdb;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;

class TmdbTeaser {

  use StringTranslationTrait;

  private const int RETRY_AFTER = 300;

  public function __construct(
    private readonly MovieTeaserStorage $movies,
    private readonly TvTeaserStorage $tv,
    private readonly ImdbRating $ratings,
    private readonly TimeInterface $time,
    private readonly TeaserRefresh $refresh,
    private readonly TmdbFieldLazyBuilder $tmdb_lazy,
  ) {
  }

  /**
   * Wrap TMDb teasers for right AJAX calls.
   * Use the high-level method for fields: "Recommendations" and "Similar".
   *
   * @param TmdbLocalStorageType $storage_type
   * @param int $node_id
   * @param int[] $ids
   *   TMDb IDs in display order.
   * @param NodeBundle $bundle
   * @param Language $lang
   * @param int $page
   * @param bool $more_button
   *
   * @return array
   */
  public function buildAttachableTmdbTeasersWithWrapper(TmdbLocalStorageType $storage_type, int $node_id, array $ids, NodeBundle $bundle, Language $lang, int $page, bool $more_button = FALSE): array {
    return [
      '#theme' => 'tmdb_attachable_teasers_wrapper',
      '#tmdb_attachable_teasers' => $this->buildAttachableTmdbTeasers(
        $storage_type,
        $node_id,
        $ids,
        $bundle,
        $lang,
        $page,
        $more_button
      ),
    ];
  }

  /**
   * Build TMDb teasers with ajax button for loading next "TMDb page".
   *
   * @param TmdbLocalStorageType $storage_type
   * @param int $node_id
   * @param int[] $ids
   * @param NodeBundle $bundle
   * @param Language $lang
   * @param int $page
   * @param bool $more_button
   *
   * @return array
   */
  public function buildAttachableTmdbTeasers(TmdbLocalStorageType $storage_type, int $node_id, array $ids, NodeBundle $bundle, Language $lang, int $page, bool $more_button = FALSE): array {
    $render = [
      '#theme' => 'tmdb_attachable_teasers',
      '#items' => $this->buildTmdbTeasers($ids, $bundle, $lang),
      '#page' => $page,
    ];

    if ($more_button) {
      $route = $storage_type === TmdbLocalStorageType::recommendations ? 'mvs.recommendations' : 'mvs.similar';
      $render['#more_button'] = [
        '#type' => 'link',
        '#title' => $this->t('Load more'),
        '#url' => Url::fromRoute($route, [
          'nid' => $node_id,
          'page' => ++$page,
        ]),
        '#attributes' => [
          'class' => ['use-ajax'],
        ],
      ];
    }

    return $render;
  }

  /**
   * Render the list once and pass its cache dependencies to the parent page.
   *
   * @param int[] $ids
   *   TMDb IDs in display order.
   */
  public function buildTmdbTeasers(array $ids, NodeBundle $bundle, Language $lang): array {
    if (!$ids) {
      return [];
    }

    $name = $bundle->value;
    $cards = $this->cards([$name => $ids], $lang);
    $tags = ['imdb:ratings'];
    $max_age = Cache::PERMANENT;
    $items = [];

    foreach ($ids as $id) {
      $card = $cards[$name][$id] ?? NULL;
      $tags[] = $card['tag'] ?? "tmdb_{$name}_teaser:$id";
      $max_age = Cache::mergeMaxAges($max_age, $card['ttl'] ?? self::RETRY_AFTER);

      if ($card) {
        $items[] = $card['item'];
      }
    }

    return [[
      '#theme' => 'tmdb_teasers',
      '#items' => $items,
      '#cache' => [
        'contexts' => ['languages'],
        'tags' => $tags,
        'max-age' => $max_age,
      ],
    ]];
  }

  /**
   * Load each bundle once and preload ratings across the entire batch.
   *
   * @param array<string, int[]> $groups
   *   TMDb IDs grouped by bundle.
   *
   * @return array<string, array<int, array{item: array, tag: string, ttl: int}>>
   */
  public function cards(array $groups, Language $lang): array {
    $loaded = [];
    $ratings = [];
    $cards = [];
    $now = $this->time->getRequestTime();

    foreach ($groups as $name => $ids) {
      $storage = $name === NodeBundle::movie->value ? $this->movies : $this->tv;
      $loaded[$name] = $storage->loadMultiple($ids);

      foreach ($loaded[$name] as $row) {
        if ($row->imdb_id) {
          $ratings[$row->imdb_id] = $row->imdb_id;
        }
      }
    }

    $this->ratings->preload(array_values($ratings));

    foreach ($groups as $name => $ids) {
      $bundle = NodeBundle::from($name);
      $rows = $loaded[$name];

      foreach ($ids as $id) {
        $row = $rows[$id] ?? NULL;
        $title = $row?->title($lang);
        $ttl = $row ? $row->expires - $now : 0;

        if (!$title || $ttl <= 0) {
          $this->refresh->schedule($bundle, $id, $lang);
          $ttl = self::RETRY_AFTER;
        }

        if (!$title) {
          continue;
        }

        $rating = match ($row->imdb_id) {
          NULL => $this->tmdb_lazy->ratingPlaceholder($bundle->value, $id),
          '' => '–',
          default => $this->ratings->getRating($row->imdb_id),
        };

        $original_title = NULL;

        if ($lang !== Language::en) {
          $original_title = $row->title_en
            ?? $this->tmdb_lazy->originalTitlePlaceholder($bundle->value, $id);
        }

        $item = [
          'bundle' => $bundle->value,
          'tmdb_id' => $id,
          'poster' => $row->posterPath($lang),
          'title' => $title,
          'imdb_rating' => $rating,
          'original_title' => $original_title,
        ];

        $cards[$name][$id] = [
          'item' => $item,
          'tag' => "tmdb_{$name}_teaser:$id",
          'ttl' => $ttl,
        ];
      }
    }

    return $cards;
  }

}
