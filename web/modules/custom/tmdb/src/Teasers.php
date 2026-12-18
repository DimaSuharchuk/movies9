<?php

namespace Drupal\tmdb;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Tmdb\Exception\TmdbApiException;
use Tmdb\Exception\UnexpectedResponseException;

final readonly class Teasers {

  public function __construct(
    private Api $api,
    private TeaserImporter $importer,
    private MovieTeaserStorage $movies,
    private TvTeaserStorage $tv,
    private LoggerInterface $logger,
  ) {
  }

  public function load(NodeBundle $bundle, int $id): MovieTeaser|TvTeaser|null {
    return $this->storage($bundle)->load($id);
  }

  private function storage(NodeBundle $bundle): MovieTeaserStorage|TvTeaserStorage {
    return $bundle === NodeBundle::movie ? $this->movies : $this->tv;
  }

  public function fetch(NodeBundle $bundle, int $id, Language $lang): MovieTeaserUpdate|TvTeaserUpdate {
    $data = $this->api->details($bundle, $id, ['language' => $lang->value]);

    if (($data['id'] ?? NULL) !== $id) {
      throw new UnexpectedResponseException('Missing or mismatched TMDb ID.');
    }

    return $this->importer->update($lang, $bundle, $data);
  }

  /**
   * Fetch only the missing language, leaving page files for actual page views.
   */
  public function ensure(NodeBundle $bundle, int $id, Language $lang): MovieTeaser|TvTeaser|null {
    $row = $this->load($bundle, $id);

    if ($row?->title($lang) && $row->imdb_id !== NULL) {
      return $row;
    }

    try {
      $update = $this->fetch($bundle, $id, $lang);
    }
    catch (TmdbApiException | ClientExceptionInterface $e) {
      $this->logger->warning('Failed to load @bundle @id (@error).', [
        '@bundle' => $bundle->value,
        '@id' => $id,
        '@error' => $e::class,
      ]);

      return $row;
    }

    $storage = $this->storage($bundle);
    $storage->saveMultiple($update);

    return $storage->load($id);
  }

}
