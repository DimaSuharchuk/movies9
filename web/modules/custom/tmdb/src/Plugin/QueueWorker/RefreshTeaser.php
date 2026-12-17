<?php

namespace Drupal\tmdb\Plugin\QueueWorker;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\CacheableTmdbRequest\FullRequest;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TeaserRefresh;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Tmdb\Exception\TmdbApiException;

#[QueueWorker(
  id: TeaserRefresh::QUEUE,
  title: new TranslatableMarkup('Refresh expired TMDb teasers'),
  cron: ['time' => 10],
)]
final class RefreshTeaser extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    private readonly MovieTeaserStorage $movies,
    private readonly TvTeaserStorage $tv,
    private readonly TeaserImporter $importer,
    private readonly TimeInterface $time,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): RefreshTeaser {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('tmdb.movie_teaser_storage'),
      $container->get('tmdb.tv_teaser_storage'),
      $container->get('tmdb.teaser_importer'),
      $container->get('datetime.time'),
    );
  }

  public function processItem($data): void {
    [$name, $id, $language] = $data;
    $bundle = NodeBundle::from($name);
    $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;
    $row = $storage->loadMultiple([$id])[$id] ?? NULL;

    $title = 'title_' . $language;

    if (isset($row->$title) && $row->expires > $this->time->getCurrentTime()) {
      return;
    }

    $request = new FullRequest($this->importer, $bundle, $id, Language::from($language));

    try {
      $storage->saveMultiple($request->fetchTeaser());
    }
    catch (TmdbApiException $e) {
      if ($e->getCode() !== TmdbApiException::STATUS_RESOURCE_NOT_FOUND) {
        throw $e;
      }
    }
  }

}
