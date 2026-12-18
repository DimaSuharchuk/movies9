<?php

namespace Drupal\tmdb\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\builder\MediaPageBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class MediaView {

  public function __construct(
    #[Autowire(service: 'tmdb.media_page')]
    private MediaPageBuilder $pages,
  ) {}

  #[Hook('node_view')]
  public function view(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    if (
      !in_array($view_mode, ['full', 'teaser', 'default'], TRUE)
      || !NodeBundle::tryFrom($node->bundle())
    ) {
      return;
    }

    $this->pages->build($build, $node, $view_mode === 'teaser');
  }

}
