<?php

namespace Drupal\imdb;

use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Drupal\mvs\EntityCreator;
use Drupal\mvs\EntityHelper;
use Drupal\tmdb\TmdbApiAdapter;

final readonly class Import {

  public function __construct(
    private EntityCreator $creator,
    private EntityHelper $helper,
    private TmdbApiAdapter $adapter,
    private MessengerInterface $messenger,
  ) {}

  public function add(string $id, array &$context): void {
    if (!$this->creator->updateNodeApprovedStatus($id)) {
      $title = $this->adapter->getTmdbIdByImdbId($id);

      if (
        !$title
        || !$this->helper->prepareNode($title['type'], $title['tmdb_id'], TRUE)
      ) {
        $context['results']['failed'][] = $id;

        return;
      }
    }

    $context['results']['added'][] = $id;
  }

  public function finish(bool $success, array $results): void {
    if ($success) {
      $this->messenger->addStatus(new PluralTranslatableMarkup(
        count($results['added'] ?? []),
        'Added or updated @count title.',
        'Added or updated @count titles.',
      ));
    }

    if (!empty($results['failed'])) {
      $this->messenger->addWarning(new PluralTranslatableMarkup(
        count($results['failed']),
        'Could not import this title: @ids',
        'Could not import these titles: @ids',
        ['@ids' => implode(', ', $results['failed'])],
      ));
    }
  }

}
