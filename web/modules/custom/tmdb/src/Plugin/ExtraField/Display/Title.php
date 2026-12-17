<?php

namespace Drupal\tmdb\Plugin\ExtraField\Display;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\mvs\enum\Language;
use Drupal\node\NodeInterface;
use Drupal\tmdb\Plugin\ExtraTmdbFieldDisplayBase;

/**
 * @ExtraFieldDisplay(
 *   id = "title",
 *   label = @Translation("Extra: Title"),
 *   description = "",
 *   bundles = {"node.movie", "node.tv", "person.person"}
 * )
 */
class Title extends ExtraTmdbFieldDisplayBase {

  /**
   * {@inheritDoc}
   */
  public function build(ContentEntityInterface $entity): array {
    if ($entity instanceof NodeInterface) {
      $lang = Language::from($entity->language()->getId());
      $title = $this->adapter->getNodeTeaser($entity)?->title($lang);
    }

    return ['#plain_text' => $title ?? $entity->label()];
  }

}
