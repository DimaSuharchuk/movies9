<?php

namespace Drupal\imdb\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileSystemInterface;
use Drupal\mvs\EntityFinder;
use Drupal\mvs\enum\NodeBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class Statistics extends ControllerBase {

  public function __construct(
    private readonly FileSystemInterface $files,
    private readonly EntityFinder $finder,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Statistics {
    return new self(
      $container->get('file_system'),
      $container->get('entity_finder'),
    );
  }

  public function build(): array {
    $private = $this->files->realpath('private://');

    return [
      '#type' => 'table',
      '#rows' => [
        [$this->t('Readable private directory'), $private && is_readable($private) ? $this->t('Yes') : $this->t('No')],
        [$this->t('Nodes'), $this->finder->countNodes()],
        [$this->t('Approved nodes'), $this->finder->countNodes(approved: TRUE)],
        [$this->t('Movies'), $this->finder->countNodes(NodeBundle::movie)],
        [$this->t('TV shows'), $this->finder->countNodes(NodeBundle::tv)],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
