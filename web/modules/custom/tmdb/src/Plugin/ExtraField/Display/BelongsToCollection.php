<?php

namespace Drupal\tmdb\Plugin\ExtraField\Display;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\mvs_extra_field\Annotation\ExtraFieldDisplay;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\Plugin\ExtraTmdbFieldDisplayBase;
use Drupal\tmdb\TmdbTeaser;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @ExtraFieldDisplay(
 *   id = "belongs_to_collection",
 *   label = @Translation("Extra: Belongs to collection"),
 *   description = "",
 *   bundles = {"node.movie"},
 *   replaceable = true
 * )
 */
class BelongsToCollection extends ExtraTmdbFieldDisplayBase implements TrustedCallbackInterface {

  use ImageBuilder;

  private ?TmdbTeaser $tmdb_teaser;

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);

    $instance->tmdb_teaser = $container->get('tmdb.tmdb_teaser');

    return $instance;
  }

  /**
   * {@inheritDoc}
   */
  public function build(ContentEntityInterface $entity): array {
    $id = $this->getCommonFieldValue('collection_id');

    if (!$id) {
      return [];
    }

    $lang = Language::from($entity->language()->getId());

    return [
      '#theme' => 'collection',
      '#pre_render' => [[$this, 'prepareCollection']],
      '#collection_id' => $id,
      '#language' => $lang,
      '#cache' => [
        'keys' => ['tmdb', 'collection', $id, $lang->value],
        'contexts' => ['languages'],
      ],
    ];
  }

  public static function trustedCallbacks(): array {
    return ['prepareCollection'];
  }

  public function prepareCollection(array $build): array {
    $lang = $build['#language'];
    $collection = $this->adapter->getCollectionById($build['#collection_id'], $lang);

    if (!$collection) {
      return ['#markup' => '', '#cache' => ['max-age' => 0]];
    }

    $build['#title'] = $collection['name'];
    $build['#items'] = $this->tmdb_teaser->buildTmdbTeasers($collection['movies'], NodeBundle::movie, $lang);

    if ($poster = $collection['poster_path']) {
      $build['#poster'] = $this->buildTmdbImageRenderableArray(
        TmdbImageFormat::w400,
        $poster,
        $collection['name'],
      );
    }

    return $build;
  }

}
