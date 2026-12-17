<?php

namespace Drupal\tmdb\Plugin\ExtraField\Display;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Plugin\ExtraTmdbFieldDisplayBase;

/**
 * @ExtraFieldDisplay(
 *   id = "videos",
 *   label = @Translation("Extra: Videos"),
 *   description = "",
 *   bundles = {"node.movie", "node.tv"},
 *   replaceable = true
 * )
 */
class Videos extends ExtraTmdbFieldDisplayBase {

  /**
   * {@inheritDoc}
   */
  public function build(ContentEntityInterface $entity): array {
    $lang = Language::from($entity->language()->getId());
    $bundle = NodeBundle::from($entity->bundle());
    $videos = $this->adapter->getVideos($bundle, $entity->field_tmdb_id->value, $lang);

    if ($videos) {
      $build = [
        '#theme' => 'videos',
        '#items' => $this->buildItems($videos, $lang),
      ];
    }
    else {
      $build = [
        '#theme' => 'container_wrapper',
        '#content' => [
          '#markup' => $this->t('Unfortunately, there are no trailers.'),
        ],
      ];
    }

    return $build;
  }

  /**
   * @param array $videos
   *   Videos from TMDb API for render.
   * @param Language $lang
   *
   * @return array
   */
  private function buildItems(array $videos, Language $lang): array {
    $build = [];

    foreach ($videos as $video) {
      $build[] = [
        '#theme' => 'video',
        '#name' => $video['name'],
        '#size' => $video['size'],
        '#key' => $video['key'],
        '#video_language' => $video['language'],
        '#language' => $lang->name,
      ];
    }

    return $build;
  }

}
