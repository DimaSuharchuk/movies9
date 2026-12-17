<?php

namespace Drupal\mvs;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\mvs\enum\EntityBundle;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TmdbApiAdapter;

readonly class EntityHelper {

  public function __construct(
    private EntityFinder $finder,
    private TmdbApiAdapter $adapter,
    private EntityCreator $creator,
    private LockBackendInterface $lock,
  ) {}

  /**
   * Create node in all languages if node with TMDb ID doesn't exist.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param bool $approved_status
   *   Field "Approved".
   *
   * @return int|null
   *   Node ID if node for all languages has been successfully created.
   */
  public function prepareNode(NodeBundle $bundle, int $tmdb_id, bool $approved_status = FALSE): ?int {
    $node_id = $this->findNodeId($bundle, $tmdb_id);

    if ($node_id) {
      return $node_id;
    }

    // Genres are shared across translations. Only the Ukrainian page needs
    // the full payload here, English metadata may already be in the teaser.
    $common = $this->adapter->getCommonFieldsByTmdbId($bundle, $tmdb_id, Language::uk);
    $genres = $common['genres_ids'] ?? [];

    if (!$genres || array_intersect(Constant::EXCLUDED_GENRES_TMDB_IDS, $genres)) {
      return NULL;
    }

    $teaser = $this->adapter->ensureTeaser($bundle, $tmdb_id, Language::en);

    if (!$teaser?->title_en || !$teaser->title_uk || !$teaser->imdb_id) {
      return NULL;
    }

    // Another request may have created the node while we waited for TMDb.
    $key = "mvs.create_node.$bundle->name.$tmdb_id";

    if (!$this->lock->acquire($key)) {
      $this->lock->wait($key);

      return $this->findNodeId($bundle, $tmdb_id);
    }

    try {
      return $this->findNodeId($bundle, $tmdb_id)
        ?? $this->creator->createNodeMovieOrTv($bundle, $teaser, $genres, $approved_status)?->id();
    }
    finally {
      $this->lock->release($key);
    }
  }

  private function findNodeId(NodeBundle $bundle, int $tmdb_id): ?int {
    return $this->finder->findNodes()
      ->byBundle(EntityBundle::from($bundle->name))
      ->byTmdbId($tmdb_id)
      ->reduce()
      ->execute() ?: NULL;
  }

}
