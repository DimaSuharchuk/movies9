<?php

namespace Drupal\imdb\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileSystemInterface;
use Drupal\mvs\EntityFinder;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class Statistics extends ControllerBase {

  public function __construct(
    private readonly FileSystemInterface $files,
    private readonly EntityFinder $finder,
  ) {}

  public static function create(ContainerInterface $container): Statistics {
    return new self(
      $container->get('file_system'),
      $container->get('entity_finder'),
    );
  }

  public function build(): array {
    $private = $this->files->realpath('private://');
    $approved = $this->finder->findNodes()
      ->addCondition('field_approved', TRUE)
      ->count()
      ->execute();

    return [
      '#type' => 'table',
      '#rows' => [
        [$this->t('Readable private directory'), $private && is_readable($private) ? $this->t('Yes') : $this->t('No')],
        [$this->t('Nodes'), $this->finder->findNodes()->count()->execute()],
        [$this->t('Approved nodes'), $approved],
        [$this->t('Movies'), $this->finder->findNodesMovie()->count()->execute()],
        [$this->t('TV shows'), $this->finder->findNodesTv()->count()->execute()],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
