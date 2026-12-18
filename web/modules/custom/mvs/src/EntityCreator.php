<?php

namespace Drupal\mvs;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\imdb\Id;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\Entity\Node;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\TvTeaser;

final readonly class EntityCreator {

  public function __construct(
    private EntityTypeManagerInterface $entity_type_manager,
    private EntityFinder $finder,
    private NodeImdbLookup $lookup,
  ) {}

  /**
   * Save both translations in one revision, keeping English as the source.
   */
  public function createNodeMovieOrTv(
    NodeBundle $bundle,
    MovieTeaser|TvTeaser $teaser,
    array $genre_ids,
    bool $approved,
  ): ?Node {
    if ($teaser->tmdb_id < 1 || !Id::valid($teaser->imdb_id ?? '')) {
      return NULL;
    }

    $genres = $this->finder->genreIds($genre_ids);

    $storage = $this->entity_type_manager->getStorage('node');
    /** @var \Drupal\node\Entity\Node $node */
    $node = $storage->create([
      'type' => $bundle->value,
      'langcode' => Language::en->value,
      'uid' => 1,
      'title' => $teaser->title_en,
      'field_tmdb_id' => $teaser->tmdb_id,
      'field_approved' => $approved,
      'field_genres' => array_values($genres),
    ]);
    $node->addTranslation(Language::uk->value, [
      'uid' => 1,
      'title' => $teaser->title_uk,
    ]);

    try {
      $node->save();
    }
    catch (EntityStorageException) {
      return NULL;
    }

    return $node;
  }

  public function updateNodeApprovedStatus(string $imdb_id): bool {
    $id = array_key_first($this->lookup->find([$imdb_id]));

    if (!$id) {
      return FALSE;
    }

    $node = $this->entity_type_manager->getStorage('node')->load($id);

    if (!$node) {
      return FALSE;
    }

    if ($node->get('field_approved')->value) {
      return TRUE;
    }

    $node->set('field_approved', TRUE);

    try {
      $node->save();
    }
    catch (EntityStorageException) {
      return FALSE;
    }

    return TRUE;
  }

}
