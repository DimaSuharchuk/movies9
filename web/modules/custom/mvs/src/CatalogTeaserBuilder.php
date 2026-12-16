<?php

namespace Drupal\mvs;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\VariationCacheInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\node\NodeInterface;

/**
 * Builds catalog cards in query order, loading only uncached nodes.
 */
final readonly class CatalogTeaserBuilder {

  public function __construct(
    private EntityTypeManagerInterface $entities,
    private VariationCacheInterface $cache,
    private RendererInterface $renderer,
    private array $rendererConfig,
    private ?ImdbRating $ratings,
  ) {}

  public function build(array $ids, string $langcode): array {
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

    $nodes = $this->entities->getStorage('node')->loadMultiple($missing);
    $ratingIds = [];

    foreach ($missing as $id) {
      /** @var \Drupal\node\Entity\Node $node */
      $node = $nodes[$id] ?? NULL;

      if (!$node || !$node->hasTranslation($langcode)) {
        unset($items[$id]);

        continue;
      }

      $nodes[$id] = $node->getTranslation($langcode);
      $ratingIds[$id] = (string) $nodes[$id]->get('field_imdb_id')->value;
    }

    $this->ratings?->preload($ratingIds);

    foreach ($ratingIds as $id => $imdbId) {
      $rating = $this->ratings?->getRating($imdbId);
      $build = $this->card($nodes[$id], $rating, $initial);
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

  private function card(NodeInterface $node, ?float $rating, CacheableMetadata $initial): array {
    $poster = $node->get('field_poster');
    $access = $poster->access('view', NULL, TRUE);

    $build = [
      '#theme' => 'tmdb_teaser',
      '#bundle' => $node->bundle(),
      '#tmdb_id' => $node->get('field_tmdb_id')->value,
      '#title' => $node->label(),
      '#poster' => $access->isAllowed() ? $poster->value : NULL,
    ];

    if ($rating) {
      $build['#imdb_rating'] = [
        '#theme' => 'field_with_label',
        '#label' => 'imdb',
        '#content' => round($rating, 1),
      ];
    }

    if (
      $node->language()->getId() !== Language::en->name
      && $node->hasTranslation(Language::en->name)
    ) {
      $build['#original_title'] = [
        '#theme' => 'tmdb_field',
        '#css_class' => 'original_title',
        '#content' => $node->getTranslation(Language::en->name)->label(),
      ];
    }

    (clone $initial)
      ->addCacheTags(['imdb:ratings'])
      ->addCacheableDependency($node)
      ->addCacheableDependency($access)
      ->applyTo($build);

    return $build;
  }

}
