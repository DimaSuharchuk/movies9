<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\SeasonMetadata;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class SeasonMetadataController implements ContainerInjectionInterface {

  public function __construct(
    private TmdbApiAdapter $adapter,
    private SeasonMetadata $metadata,
  ) {}

  public static function create(ContainerInterface $container): SeasonMetadataController {
    return new self(
      $container->get('tmdb.adapter'),
      $container->get('tmdb.season_metadata'),
    );
  }

  public function load(string $langcode, NodeInterface $node, int $season, int $offset): JsonResponse {
    if ($node->bundle() !== NodeBundle::tv->value) {
      throw new NotFoundHttpException();
    }

    $id = (int) $node->field_tmdb_id->value;
    $lang = Language::from($langcode);
    $data = $this->adapter->getSeason($id, $season, $lang, TRUE);

    if (!$data || $offset > count($data['episodes'])) {
      throw new NotFoundHttpException();
    }

    return new JsonResponse($this->metadata->load($id, $season, $lang, $data['episodes'], $offset));
  }

}
