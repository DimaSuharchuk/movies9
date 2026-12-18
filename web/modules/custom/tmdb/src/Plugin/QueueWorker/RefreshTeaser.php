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
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
    #[Autowire(service: 'tmdb.movie_teaser_storage')]
    private readonly MovieTeaserStorage $movies,
    #[Autowire(service: 'tmdb.tv_teaser_storage')]
    private readonly TvTeaserStorage $tv,
    #[Autowire(service: 'tmdb.teaser_importer')]
    private readonly TeaserImporter $importer,
    private readonly TimeInterface $time,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  #[\Override]
  public function processItem(mixed $data): void {
    [$name, $id, $language] = $data;
    $bundle = NodeBundle::from($name);
    $lang = Language::from($language);
    $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;
    $row = $storage->loadMultiple([$id])[$id] ?? NULL;

    if (
      $row?->title($lang) !== NULL
      && $row->expires > $this->time->getCurrentTime()
    ) {
      return;
    }

    $request = new FullRequest($this->importer, $bundle, $id, $lang);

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
