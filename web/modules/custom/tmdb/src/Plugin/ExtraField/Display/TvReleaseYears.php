<?php

namespace Drupal\tmdb\Plugin\ExtraField\Display;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\tmdb\Plugin\ExtraTmdbFieldDisplayBase;

/**
 * @ExtraFieldDisplay(
 *   id = "tv_release_years",
 *   label = @Translation("Extra: Tv release years"),
 *   description = "",
 *   bundles = {"node.tv"}
 * )
 */
class TvReleaseYears extends ExtraTmdbFieldDisplayBase {

  public function build(ContentEntityInterface $entity): array {
    $teaser = $this->adapter->getNodeTeaser($entity);

    if (!$teaser?->start_year) {
      return [];
    }

    return [
      '#theme' => 'field_with_label',
      '#label' => $this->t('release years', [], ['context' => 'Field label']),
      '#content' => $teaser->start_year . '–' . $teaser->end_year,
    ];
  }

}
