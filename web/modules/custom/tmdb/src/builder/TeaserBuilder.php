<?php

namespace Drupal\tmdb\builder;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\TeaserRefresh;
use Drupal\tmdb\Teasers;

final class TeaserBuilder {

  use StringTranslationTrait;

  private const int RETRY_AFTER = 300;

  public function __construct(
    private readonly Teasers $teasers,
    private readonly ImdbRating $ratings,
    private readonly TimeInterface $time,
    private readonly TeaserRefresh $refresh,
  ) {
  }

  public function suggestions(
    TmdbLocalStorageType $type,
    int $node_id,
    NodeBundle $bundle,
    Language $lang,
    array $data,
    int $page = 1,
  ): array {
    $build = [
      '#theme' => 'tmdb_attachable_teasers',
      '#items' => $this->build($data['results'] ?? [], $bundle, $lang),
    ];

    if (($data['total_pages'] ?? 1) <= $page) {
      return $build;
    }

    $url = Url::fromRoute("mvs.$type->value", [
      'nid' => $node_id,
      'page' => $page + 1,
    ]);
    $build['#more_button'] = [
      '#type' => 'link',
      '#title' => $this->t('Load more'),
      '#url' => $url,
    ];

    (new Htmx())
      ->get($url)
      ->target('closest .more-button-wrapper')
      ->swap('outerHTML')
      ->sync('.field-tabs:drop')
      ->applyTo($build['#more_button']);

    return $build;
  }

  /**
   * Render the list once and pass its cache dependencies to the parent page.
   *
   * @param int[] $ids
   *   TMDb IDs in display order.
   */
  public function build(array $ids, NodeBundle $bundle, Language $lang): array {
    if (!$ids) {
      return [];
    }

    $name = $bundle->value;
    $cache = new CacheableMetadata();
    $cache->setCacheContexts(['languages']);
    $cards = $this->cards([$name => $ids], $lang, $cache);
    $storage = $this->teasers->storage($bundle);
    $tags = ['imdb:ratings'];
    $items = [];

    foreach ($ids as $id) {
      $tags[] = $storage->cacheTag($id);

      if (isset($cards[$name][$id])) {
        $items[] = $cards[$name][$id];
      }
    }

    $cache->addCacheTags($tags);
    $build = [
      '#theme' => 'tmdb_teasers',
      '#items' => $items,
    ];
    $cache->applyTo($build);

    return [$build];
  }

  /**
   * Load each bundle once and preload ratings across the entire batch.
   *
   * @param array<string, int[]> $groups
   *   TMDb IDs grouped by bundle.
   *
   * @return array<string, array<int, array>>
   *   Cards keyed by bundle and TMDb ID, in display order.
   */
  public function cards(array $groups, Language $lang, ?CacheableMetadata $cache = NULL): array {
    $loaded = [];
    $imdb_ids = [];
    $cards = [];
    $now = $this->time->getRequestTime();

    foreach ($groups as $name => $ids) {
      $loaded[$name] = $this->teasers->storage(NodeBundle::from($name))->loadMultiple($ids);

      foreach ($loaded[$name] as $row) {
        if ($row->imdb_id) {
          $imdb_ids[$row->imdb_id] = $row->imdb_id;
        }
      }
    }

    $ratings = $this->ratings->getRatingMultiple(array_values($imdb_ids));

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

        $cache?->mergeCacheMaxAge($ttl);

        if (!$title) {
          continue;
        }

        $rating = match ($row->imdb_id) {
          NULL => $this->placeholder($name, $id, rating: TRUE),
          '' => '–',
          default => $ratings[$row->imdb_id] ?? 0.0,
        };

        $original_title = NULL;

        if ($lang !== Language::en) {
          $original_title = $row->title_en
            ?? $this->placeholder($name, $id, rating: FALSE);
        }

        $cards[$name][$id] = [
          'bundle' => $bundle->value,
          'tmdb_id' => $id,
          'poster' => $row->posterPath($lang),
          'title' => $title,
          'imdb_rating' => $rating,
          'original_title' => $original_title,
        ];
      }
    }

    return $cards;
  }

  private function placeholder(string $bundle, int $id, bool $rating): array {
    $loader = ['#type' => 'component', '#component' => 'movies:inline-loader'];

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => $rating
          ? ['js--node-imdb-rating-placeholder']
          : ['js--node-original-title-placeholder', 'field', 'field-original-title'],
        'data-bundle' => $bundle,
        'data-id' => $id,
      ],
      'pending' => $rating
        ? ['#theme' => 'field_with_label', '#label' => 'imdb', '#content' => $loader]
        : $loader,
      '#attached' => ['library' => ['tmdb/tmdb_field_post_update']],
    ];
  }

}
