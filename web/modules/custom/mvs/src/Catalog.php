<?php

namespace Drupal\mvs;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Selects one random batch of published teasers in the interface language.
 */
final readonly class Catalog {

  private const int SIZE = 24;

  public function __construct(
    private Connection $database,
    private EntityTypeManagerInterface $entities,
    private CacheBackendInterface $cache,
    private CatalogTeaserBuilder $teasers,
  ) {}

  public function genres(string $section, string $langcode): array {
    $cid = "mvs:genres:$section:$langcode";

    if ($cached = $this->cache->get($cid)) {
      return $cached->data;
    }

    $genres = [];
    $storage = $this->entities->getStorage('taxonomy_term');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('vid', 'genre')
      ->condition('field_used_in', self::bundles($section), 'IN')
      ->execute();

    /** @var \Drupal\taxonomy\Entity\Term $term */
    foreach ($storage->loadMultiple($ids) as $id => $term) {
      if ($section !== 'home' && $id === Constant::GENRE_ID_ANIMATION) {
        continue;
      }

      if ($term->hasTranslation($langcode)) {
        $term = $term->getTranslation($langcode);
      }

      if ($term->isPublished()) {
        $genres[$id] = $term->label();
      }
    }

    asort($genres);

    $this->cache->set($cid, $genres, Cache::PERMANENT, ['taxonomy_term_list']);

    return $genres;
  }

  private static function bundles(string $section): array {
    return in_array($section, ['movie', 'tv'], TRUE) ? [$section] : [
      'movie',
      'tv',
    ];
  }

  public function batch(string $section, string $langcode, array $genres, array $seen): array {
    $query = $this->database->select('node_field_data', 'n')
      ->addTag('node_access')
      ->addMetaData('langcode', $langcode)
      ->fields('n', ['nid'])
      ->condition('n.status', 1)
      ->condition('n.langcode', $langcode)
      ->condition('n.type', self::bundles($section), 'IN');

    if ($seen) {
      $query->condition('n.nid', $seen, 'NOT IN');
    }

    // Each genre must match. EXISTS avoids duplicate rows on multivalue fields.
    if ($section !== 'home') {
      $genres[] = Constant::GENRE_ID_ANIMATION;
    }

    foreach ($genres as $tid) {
      $match = $this->database->select('node__field_genres', 'g')
        ->fields('g', ['entity_id'])
        ->where('g.entity_id = n.nid')
        ->condition('g.deleted', 0)
        ->condition('g.field_genres_target_id', $tid);

      if (
        $tid === Constant::GENRE_ID_ANIMATION
        && $section !== 'animation'
        && $section !== 'home'
      ) {
        $query->notExists($match);
      }
      else {
        $query->exists($match);
      }
    }

    $ids = $query
      ->orderRandom()
      ->range(0, self::SIZE + 1)
      ->execute()
      ->fetchCol();
    $more = count($ids) > self::SIZE;
    $items = $this->teasers->build(array_slice($ids, 0, self::SIZE), $langcode);

    return [
      'items' => $items,
      'ids' => array_keys($items),
      'more' => $more,
    ];
  }

}
