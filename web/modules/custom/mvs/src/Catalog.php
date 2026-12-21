<?php

namespace Drupal\mvs;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\builder\TeaserBuilder;

/**
 * Selects one random batch of published teasers in the content language.
 */
final readonly class Catalog {

  private const int SIZE = 24;

  public function __construct(
    private Connection $database,
    private EntityTypeManagerInterface $entities,
    private CacheBackendInterface $cache,
    private TeaserBuilder $teasers,
    private ModuleHandlerInterface $modules,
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
    $nodes = $this->select($section, $langcode, $genres, $seen);
    $more = count($nodes) > self::SIZE;
    $items = $this->cards(array_slice($nodes, 0, self::SIZE, TRUE), Language::from($langcode));

    return [
      'items' => $items ? [
        '#theme' => 'tmdb_teasers',
        '#first_batch' => !$seen,
        '#items' => $items,
      ] : [],
      'ids' => array_keys($items),
      'more' => $more,
    ];
  }

  /**
   * Returns up to one extra candidate to detect another page.
   *
   * @return array<int, array{string, int}>
   *   Bundle and TMDb ID keyed by node ID.
   */
  private function select(string $section, string $langcode, array $genres, array $seen): array {
    // Keep arbitrary filter combinations and per-account grants out of cache.
    if ($genres || $this->modules->hasImplementations('node_grants')) {
      $query = $this->query($section, $langcode, $genres);

      if ($seen) {
        $query->condition('n.nid', $seen, 'NOT IN');
      }

      return self::candidates($query->orderRandom()->range(0, self::SIZE + 1));
    }

    $cid = "mvs:catalog:$section:$langcode";

    if ($cached = $this->cache->get($cid)) {
      $pool = $cached->data;
    }
    else {
      $pool = self::candidates($this->query($section, $langcode, []));
      $this->cache->set($cid, $pool, Cache::PERMANENT, ['node_list']);
    }

    foreach ($seen as $id) {
      unset($pool[$id]);
    }

    $ids = count($pool) > self::SIZE
      ? array_rand($pool, self::SIZE + 1)
      : array_keys($pool);
    shuffle($ids);
    $nodes = [];

    foreach ($ids as $id) {
      $nodes[$id] = $pool[$id];
    }

    return $nodes;
  }

  private static function candidates(SelectInterface $query): array {
    $nodes = [];

    foreach ($query->execute() as $node) {
      $nodes[$node->nid] = [$node->type, (int) $node->tmdb_id];
    }

    return $nodes;
  }

  private function query(string $section, string $langcode, array $genres): SelectInterface {
    $query = $this->database->select('node_field_data', 'n')
      ->addTag('node_access')
      ->addMetaData('langcode', $langcode)
      ->fields('n', ['nid', 'type'])
      ->condition('n.status', 1)
      ->condition('n.langcode', $langcode)
      ->condition('n.type', self::bundles($section), 'IN');

    $query->innerJoin('node__field_tmdb_id', 'm', 'm.entity_id = n.nid AND m.deleted = 0');
    $query->addField('m', 'field_tmdb_id_value', 'tmdb_id');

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

    return $query;
  }

  /**
   * Load by bundle, then restore query order and keep node IDs for pagination.
   */
  private function cards(array $nodes, Language $lang): array {
    $groups = [];
    $items = [];

    foreach ($nodes as [$type, $tmdb_id]) {
      $groups[$type][] = $tmdb_id;
    }

    $cards = $this->teasers->cards($groups, $lang);

    foreach ($nodes as $id => [$type, $tmdb_id]) {
      if (isset($cards[$type][$tmdb_id])) {
        $items[$id] = $cards[$type][$tmdb_id];
      }
    }

    return $items;
  }

}
