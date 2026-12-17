<?php

namespace Drupal\tmdb;

use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;

final readonly class TeaserRefresh {

  public const string QUEUE = 'tmdb_teaser_refresh';

  public function __construct(
    private QueueFactory $queues,
    private KeyValueExpirableFactoryInterface $keys,
  ) {
  }

  public function schedule(NodeBundle $bundle, int $id, Language $lang): void {
    $pending = $this->keys->get(self::QUEUE);
    $key = $bundle->value . ':' . $id . ':' . $lang->value;

    if ($pending->setWithExpireIfNotExists($key, TRUE, 86400)) {
      $this->queues->get(self::QUEUE)->createItem([$bundle->value, $id, $lang->value]);
    }
  }

}
