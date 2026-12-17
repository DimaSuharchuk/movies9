<?php

namespace Drupal\person\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityPublishedInterface;

/**
 * Provides an interface for defining Person entities.
 *
 * @ingroup person
 */
interface PersonEntityInterface extends ContentEntityInterface, EntityPublishedInterface {

  public function getTmdbId(): int;

}
