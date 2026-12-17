<?php

namespace Drupal\tmdb;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;

class TmdbFieldLazyBuilder implements TrustedCallbackInterface {

  private TmdbApiAdapter $tmdb_adapter;

  private ImdbRating $imdb_rating;

  public function __construct(TmdbApiAdapter $adapter, ImdbRating $rating) {
    $this->tmdb_adapter = $adapter;
    $this->imdb_rating = $rating;
  }

  /**
   * Generate lazy builder placeholder for "IMDb Rating" field of node.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   *
   * @return array
   * @see TmdbFieldLazyBuilder::renderNodeImdbRatingField()
   */
  public function generateNodeImdbRatingPlaceholder(NodeBundle $bundle, int $tmdb_id): array {
    return [
      '#lazy_builder' => [
        'tmdb.tmdb_field_lazy_builder:renderNodeImdbRatingField',
        // I also add a bit of random here for JS sorting after render.
        // Because the same teaser in a few places broke the sorting.
        [$bundle->name, $tmdb_id, rand()],
      ],
      '#create_placeholder' => TRUE,
    ];
  }

  /**
   * Generate lazy builder placeholder for "Original title" field of node.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   *
   * @return array
   * @see TmdbFieldLazyBuilder::renderNodeOriginalTitleField()
   */
  public function generateNodeOriginalTitlePlaceholder(NodeBundle $bundle, int $tmdb_id): array {
    return [
      '#lazy_builder' => [
        'tmdb.tmdb_field_lazy_builder:renderNodeOriginalTitleField',
        [$bundle->name, $tmdb_id],
      ],
      '#create_placeholder' => TRUE,
    ];
  }

  /**
   * Build a renderable array for field "IMDb Rating" of node or custom
   * placeholder like lazy builder for further processing via JS.
   *
   * @param string $bundle
   * @param int $tmdb_id
   *
   * @return array
   */
  public function renderNodeImdbRatingField(string $bundle, int $tmdb_id): array {
    $imdb_id = $this->tmdb_adapter->getImdbId(NodeBundle::from($bundle), $tmdb_id, TRUE);

    if ($imdb_id) {
      return [
        '#theme' => 'field_with_label',
        '#label' => 'imdb',
        '#content' => $this->imdb_rating->getRating($imdb_id),
      ];
    }

    return $this->ratingPlaceholder($bundle, $tmdb_id);
  }

  public function ratingPlaceholder(string $bundle, int $tmdb_id): array {
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['js--node-imdb-rating-placeholder'],
        'data-bundle' => $bundle,
        'data-id' => $tmdb_id,
      ],
      'pending' => [
        '#theme' => 'field_with_label',
        '#label' => 'imdb',
        '#content' => [
          '#type' => 'component',
          '#component' => 'movies:inline-loader',
        ],
      ],
      '#attached' => [
        'library' => ['tmdb/tmdb_field_post_update'],
      ],
    ];
  }

  /**
   * Build a renderable array for field "Original title" of node or custom
   * placeholder like lazy builder for further processing via JS.
   *
   * @param string $bundle
   * @param int $tmdb_id
   *
   * @return array
   */
  public function renderNodeOriginalTitleField(string $bundle, int $tmdb_id): array {
    $teaser = $this->tmdb_adapter->getTeaser(NodeBundle::from($bundle), $tmdb_id);

    if ($teaser?->title_en) {
      return [
        '#theme' => 'tmdb_field',
        '#content' => $teaser->title_en,
        '#css_class' => 'original_title',
      ];
    }

    return $this->originalTitlePlaceholder($bundle, $tmdb_id);
  }

  public function originalTitlePlaceholder(string $bundle, int $tmdb_id): array {
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['js--node-original-title-placeholder', 'field', 'field-original-title'],
        'data-bundle' => $bundle,
        'data-id' => $tmdb_id,
      ],
      'pending' => [
        '#type' => 'component',
        '#component' => 'movies:inline-loader',
      ],
      '#attached' => [
        'library' => ['tmdb/tmdb_field_post_update'],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public static function trustedCallbacks(): array {
    return [
      'renderNodeImdbRatingField',
      'renderNodeOriginalTitleField',
    ];
  }

}
