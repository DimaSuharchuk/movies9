<?php

namespace Drupal\mvs\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Hook\Attribute\Hook;

final class Query {

  #[Hook('query_random_sort_alter')]
  public function randomSort(AlterableInterface $query): void {
    $query->orderRandom();
  }

}
