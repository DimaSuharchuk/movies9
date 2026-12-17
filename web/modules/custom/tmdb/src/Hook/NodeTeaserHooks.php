<?php

namespace Drupal\tmdb\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\node\NodeInterface;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class NodeTeaserHooks {

  use ImageBuilder;

  public function __construct(
    #[Autowire(service: 'tmdb.adapter')]
    private readonly TmdbApiAdapter $adapter,
  ) {
  }

  #[Hook('node_view')]
  public function view(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    if (
      !in_array($view_mode, ['full', 'teaser', 'default'], TRUE)
      || !NodeBundle::tryFrom($node->bundle())
    ) {
      return;
    }

    $teaser = $this->adapter->getNodeTeaser($node);

    if (!$teaser) {
      return;
    }

    $build['#cache']['tags'][] = 'tmdb_' . $node->bundle() . '_teaser:' . $teaser->tmdb_id;
    $build['#cache']['tags'][] = 'imdb:ratings';

    $lang = Language::from($node->language()->getId());
    $poster = $teaser->posterPath($lang);

    if ($poster) {
      $build['poster'] = $this->buildTmdbImageRenderableArray(
        $view_mode === 'teaser' ? TmdbImageFormat::w185 : TmdbImageFormat::w400,
        $poster,
        $teaser->title($lang) ?? $node->label(),
      );
    }
  }

}
