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
  ) {}

  public function schedule(NodeBundle $bundle, int $id, Language $lang): void {
    $pending = $this->keys->get(self::QUEUE);
    $item = [$bundle->value, $id, $lang->value];
    $key = implode(':', $item);

    if (!$pending->setWithExpireIfNotExists($key, TRUE, 86400)) {
      return;
    }

    $queued = FALSE;

    try {
      $queued = $this->queues->get(self::QUEUE)->createItem($item) !== FALSE;
    }
    finally {
      if (!$queued) {
        $pending->delete($key);
      }
    }
  }

}
