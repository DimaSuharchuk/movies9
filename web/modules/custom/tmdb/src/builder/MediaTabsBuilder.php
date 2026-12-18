<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MediaTabsBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly TeaserBuilder $teasers,
    private readonly SeasonBuilder $seasons,
    private readonly CreditsBuilder $credits,
    private readonly CollectionBuilder $collections,
  ) {}

  public function links(NodeInterface $node, array $data): array {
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
      '#attached' => ['library' => ['tmdb/extra-tabs']],
    ];

    foreach ($tabs as $tab => $visible) {
      if (!$visible) {
        continue;
      }

      $url = $this->url($node, $tab);
      $links[$tab] = [
        '#type' => 'link',
        '#title' => $this->t(ucfirst($tab), [], ['context' => 'Extra tabs']),
        '#url' => $url,
      ];

      $this->request($url)
        ->sync('.field-tabs:replace')
        ->applyTo($links[$tab]);
    }

    return $links;
  }

  private function url(NodeInterface $node, string $tab): Url {
    return Url::fromRoute('mvs.tab', [
      'node_id' => $node->id(),
      'tab' => $tab,
    ], ['language' => $node->language()]);
  }

  public function initial(NodeInterface $node, array $data, Language $lang): array {
    if ($node->bundle() === NodeBundle::movie->value) {
      return $this->wrap('videos', $this->videos($data['videos'] ?? [], $lang));
    }

    $initial = $this->wrap('seasons', []);
    $this->request($this->url($node, 'seasons'))
      ->trigger('revealed rootMargin:160px')
      ->sync('.field-tabs:drop')
      ->applyTo($initial);

    return $initial;
  }

  private function request(Url $url): Htmx {
    return (new Htmx())
      ->get($url)
      ->target('#js-replaceable-block')
      ->swap('outerHTML');
  }

  public function build(NodeInterface $node, string $tab, Language $lang): array {
    $bundle = NodeBundle::from($node->bundle());
    $tv = $bundle === NodeBundle::tv;

    if ($tab === 'seasons') {
      if (!$tv) {
        throw new NotFoundHttpException();
      }

      return $this->wrap('seasons', $this->seasons->build($node, 1, $lang));
    }

    $data = $this->adapter->getFullInfoByTmdbId($bundle, $node->field_tmdb_id->value, $lang);

    return match ($tab) {
      'trailers' => $this->wrap('videos', $this->videos($data['videos'] ?? [], $lang)),
      'cast' => $this->wrap('cast', $this->credits->people($data['cast'] ?? [])),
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

  private function suggestions(NodeInterface $node, NodeBundle $bundle, Language $lang, string $tab, array $data): array {
    $type = $tab === 'related' ? TmdbLocalStorageType::recommendations : TmdbLocalStorageType::similar;
    $page = $data[$type->value] ?? [];

    return $this->wrap($type->value, [
      '#theme' => 'tmdb_attachable_teasers_wrapper',
      '#tmdb_attachable_teasers' => $this->teasers->suggestions($type, $node->id(), $bundle, $lang, $page),
    ]);
  }

  private function videos(array $videos, Language $lang): array {
    if (!$videos) {
      return [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['container']],
        '#value' => $this->t('Unfortunately, there are no trailers.'),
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
      '#type' => 'container',
      '#attributes' => ['id' => 'js-replaceable-block'],
      'content' => [
        '#theme' => 'tmdb_field',
        '#css_class' => $name,
        '#content' => $content,
      ],
    ];
  }

}
