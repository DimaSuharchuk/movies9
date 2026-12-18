<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\mvs\EntityFinder;
use Drupal\mvs\EntityHelper;
use Drupal\mvs\enum\NodeBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class Redirect implements ContainerInjectionInterface {

  public function __construct(
    private EntityHelper $helper,
    private EntityFinder $finder,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Redirect {
    return new self(
      $container->get('entity_helper'),
      $container->get('entity_finder'),
    );
  }

  public function title(string $bundle, int $tmdb_id): RedirectResponse {
    $id = $this->helper->prepareNode(NodeBundle::from($bundle), $tmdb_id);

    return $this->destination($id);
  }

  public function random(): RedirectResponse {
    return $this->destination($this->finder->randomApprovedId());
  }

  private function destination(?int $id): RedirectResponse {
    $url = $id
      ? Url::fromRoute('entity.node.canonical', ['node' => $id])
      : Url::fromRoute('<front>');

    return new RedirectResponse($url->toString());
  }

}
