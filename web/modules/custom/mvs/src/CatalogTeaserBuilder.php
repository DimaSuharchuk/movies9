<?php

namespace Drupal\mvs;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\VariationCacheInterface;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\TmdbTeaser;

/**
 * Builds catalog cards in query order, loading only uncached teasers.
 */
final readonly class CatalogTeaserBuilder {

  public function __construct(
    private TmdbTeaser $teasers,
    private VariationCacheInterface $cache,
    private RendererInterface $renderer,
    private array $rendererConfig,
  ) {}

  public function build(array $nodes, string $langcode): array {
    $ids = array_keys($nodes);
    $initial = new CacheableMetadata()->setCacheContexts($this->rendererConfig['required_cache_contexts']);
    $lookups = [];
    $items = array_fill_keys($ids, NULL);

    foreach ($ids as $id) {
      $lookups[$id] = [['mvs', 'catalog_card', $id, $langcode], $initial];
    }

    $cached = $this->cache->getMultiple($lookups);

    foreach ($cached as $id => $entry) {
      $items[$id] = $entry->data;
    }

    $missing = array_keys(array_diff_key($lookups, $cached));

    if (!$missing) {
      return $items;
    }

    $groups = [];

    foreach ($missing as $id) {
      $node = $nodes[$id];
      $groups[$node->type][] = (int) $node->tmdb_id;
    }

    $cards = $this->teasers->cards($groups, Language::from($langcode));

    foreach ($missing as $id) {
      $node = $nodes[$id];
      $card = $cards[$node->type][$node->tmdb_id] ?? NULL;

      if (!$card) {
        unset($items[$id]);

        continue;
      }

      $build = [
        '#theme' => 'tmdb_teasers',
        '#items' => [$card['item']],
        '#cache' => [
          'contexts' => $initial->getCacheContexts(),
          'tags' => ["node:$id", 'imdb:ratings', $card['tag']],
          'max-age' => $card['ttl'],
        ],
      ];

      $items[$id] = $this->renderCard($build, $lookups[$id][0], $initial);
    }

    return $items;
  }

  /**
   * Store the rendered card and its bubbled metadata for both GET and POST.
   */
  private function renderCard(array $build, array $keys, CacheableMetadata $initial): array {
    $context = new RenderContext();
    $html = $this->renderer->executeInRenderContext(
      $context,
      fn() => $this->renderer->render($build),
    );

    $metadata = $context->pop();
    $metadata->addCacheTags(['rendered']);
    $item = ['#markup' => $html];
    $metadata->applyTo($item);
    $this->cache->set($keys, $item, $metadata, $initial);

    return $item;
  }

}
