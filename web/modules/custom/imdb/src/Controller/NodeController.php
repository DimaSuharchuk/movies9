<?php

namespace Drupal\imdb\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;

class NodeController implements ContainerInjectionInterface {

  private ?TmdbApiAdapter $adapter;

  private ?ImdbRating $imdb_rating;

  /**
   * {@inheritDoc}
   */
  public static function create(ContainerInterface $container): NodeController {
    $instance = new static();

    $instance->adapter = $container->get('tmdb.adapter');
    $instance->imdb_rating = $container->get('imdb.rating');

    return $instance;
  }

  /**
   * Returns IMDb rating of the node "movie" or "tv".
   *
   * @param string $bundle
   * @param int $tmdb_id
   *
   * @return AjaxResponse
   */
  public function nodeImdbRating(string $bundle, int $tmdb_id): AjaxResponse {
    $node_bundle = NodeBundle::tryFrom($bundle);

    return ($node_bundle && ($imdb_id = $this->adapter->getImdbId($node_bundle, $tmdb_id)))
      ? new AjaxResponse($this->imdb_rating->getRating($imdb_id))
      : new AjaxResponse();
  }

}
