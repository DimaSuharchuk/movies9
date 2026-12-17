<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\Entity\Node;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\SeasonBuilder;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbTeaser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MediaTabsBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly TmdbTeaser $teasers,
    private readonly SeasonBuilder $seasons,
    private readonly CreditsBuilder $credits,
    private readonly CollectionBuilder $collections,
  ) {}

  public function links(Node $node, array $data): array {
    $movie = $node->bundle() === NodeBundle::movie->value;
    $tabs = [
      'seasons' => !$movie,
      'trailers' => $movie || !empty($data['videos']),
      'cast' => !empty($data['cast']),
      'crew' => !empty($data['crew']) || !empty($data['common']['created_by']),
      'collection' => $movie && !empty($data['common']['collection_id']),
      'related' => !empty($data['recommendations']['results']),
      'similar' => !empty($data['similar']['results']),
    ];
    $links = [
      '#attached' => ['library' => ['core/drupal.ajax', 'tmdb/extra-tabs']],
    ];

    foreach ($tabs as $tab => $visible) {
      if (!$visible) {
        continue;
      }

      $links[$tab] = [
        '#type' => 'link',
        '#title' => $this->t(ucfirst($tab), [], ['context' => 'Extra tabs']),
        '#url' => $this->url($node, $tab),
        '#attributes' => ['class' => ['use-ajax']],
      ];
    }

    return $links;
  }

  private function url(Node $node, string $tab): Url {
    return Url::fromRoute('mvs.node_tabs_ajax_handler', [
      'node_id' => $node->id(),
      'tab' => $tab,
    ], ['language' => $node->language()]);
  }

  public function initial(Node $node, array $data, Language $lang): array {
    if ($node->bundle() === NodeBundle::movie->value) {
      return $this->wrap('videos', $this->videos($data['videos'] ?? [], $lang));
    }

    $url = $this->url($node, 'seasons')->setOption('query', ['initial' => 1]);

    return $this->wrap('seasons', [
      '#type' => 'container',
      '#attributes' => ['data-initial-season' => $url->toString()],
      '#attached' => ['library' => ['tmdb/initial_season']],
    ]);
  }

  public function build(Node $node, string $tab, Language $lang): array {
    $bundle = NodeBundle::from($node->bundle());
    $tv = $bundle === NodeBundle::tv;

    if ($tv && $tab === 'seasons') {
      return $this->wrap('seasons', $this->seasons->buildSeason($node, 1, $lang));
    }

    $data = $this->adapter->getFullInfoByTmdbId($bundle, $node->field_tmdb_id->value, $lang);

    return match ($tab) {
      'trailers' => $this->wrap('videos', $this->videos($data['videos'] ?? [], $lang)),
      'cast' => $this->wrap('cast', $this->credits->cast($data['cast'] ?? [])),
      'crew' => $this->wrap('crew', $this->credits->crew(
        $data['crew'] ?? [],
        $data['common']['created_by'] ?? [],
        $tv,
      )),
      'collection' => !$tv && !empty($data['common']['collection_id'])
        ? $this->wrap('belongs_to_collection', $this->collections->build($data['common']['collection_id'], $lang))
        : throw new NotFoundHttpException(),
      'related', 'similar' => $this->suggestions($node, $bundle, $lang, $tab, $data),
      default => throw new NotFoundHttpException(),
    };
  }

  private function suggestions(Node $node, NodeBundle $bundle, Language $lang, string $tab, array $data): array {
    $type = $tab === 'related' ? TmdbLocalStorageType::recommendations : TmdbLocalStorageType::similar;
    $page = $data[$type->value] ?? [];

    return $this->wrap($type->value, $this->teasers->buildAttachableTmdbTeasersWithWrapper(
      $type,
      $node->id(),
      $page['results'] ?? [],
      $bundle,
      $lang,
      1,
      ($page['total_pages'] ?? 1) > 1,
    ));
  }

  private function videos(array $videos, Language $lang): array {
    if (!$videos) {
      return [
        '#theme' => 'container_wrapper',
        '#content' => ['#markup' => $this->t('Unfortunately, there are no trailers.')],
      ];
    }

    return [
      '#theme' => 'videos',
      '#items' => $videos,
      '#language' => $lang->value,
    ];
  }

  private function wrap(string $name, array $content): array {
    return [
      '#theme' => 'replaceable_field',
      '#content' => [
        '#theme' => 'tmdb_field',
        '#css_class' => $name,
        '#content' => $content,
      ],
    ];
  }

}
