<?php

namespace Drupal\tmdb;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;

class TmdbTeaser implements TrustedCallbackInterface {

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
   * Return a single cacheable list for the existing item wrappers.
   *
   * @param int[] $ids
   *   TMDb IDs in display order.
   */
  public function buildTmdbTeasers(array $ids, NodeBundle $bundle, Language $lang): array {
    if (!$ids) {
      return [];
    }

    $list_key = hash('xxh128', implode(',', $ids));

    return [[
      '#theme' => 'tmdb_teasers',
      '#pre_render' => [[$this, 'prepareList']],
      '#ids' => $ids,
      '#bundle' => $bundle,
      '#language' => $lang,
      '#cache' => [
        'keys' => ['tmdb', 'list', $bundle->value, $lang->value, $list_key],
        'contexts' => ['languages'],
        'tags' => ['imdb:ratings'],
      ],
    ]];
  }

  public static function trustedCallbacks(): array {
    return ['prepareList'];
  }

  /**
   * Resolve the complete list only after a render cache miss.
   */
  public function prepareList(array $build): array {
    $bundle = $build['#bundle'];
    $lang = $build['#language'];
    $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;
    $rows = $storage->loadMultiple($build['#ids']);

    $this->ratings->preload(array_filter(array_column($rows, 'imdb_id')));

    $title_field = 'title_' . $lang->value;
    $poster_field = 'poster_' . $lang->value;
    $now = $this->time->getRequestTime();
    $items = [];
    $max_age = Cache::PERMANENT;

    foreach ($build['#ids'] as $id) {
      $row = $rows[$id] ?? NULL;
      $title = $row->$title_field ?? NULL;
      $ttl = $row ? $row->expires - $now : 0;

      if (!$title || $ttl <= 0) {
        $this->refresh->schedule($bundle, $id, $lang);
        $ttl = self::RETRY_AFTER;
      }

      $max_age = Cache::mergeMaxAges($max_age, $ttl);
      $build['#cache']['tags'][] = $storage->cacheTag($id);

      if (!$title) {
        continue;
      }

      $hash = $row->$poster_field;
      $rating = $row->imdb_id
        ? $this->ratings->getRating($row->imdb_id)
        : $this->tmdb_lazy->ratingPlaceholder($bundle->value, $id);
      $original_title = NULL;

      if ($lang !== Language::en) {
        $original_title = $row->title_en
          ?? $this->tmdb_lazy->originalTitlePlaceholder($bundle->value, $id);
      }

      $items[] = [
        'bundle' => $bundle->value,
        'tmdb_id' => $id,
        'poster' => $hash ? "/$hash.jpg" : NULL,
        'title' => $title,
        'imdb_rating' => $rating,
        'original_title' => $original_title,
      ];
    }

    $build['#items'] = $items;
    $build['#cache']['max-age'] = $max_age;

    return $build;
  }

}
