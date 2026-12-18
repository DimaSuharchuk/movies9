<?php

namespace Drupal\tmdb;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\Request\EpisodeImdbId;
use Drupal\tmdb\Request\FindByImdbId;
use Drupal\tmdb\Request\FullRequest;
use Drupal\tmdb\Request\MovieCollection;
use Drupal\tmdb\Request\Person;
use Drupal\tmdb\Request\Related;
use Drupal\tmdb\Request\Search;
use Drupal\tmdb\Request\Seasons;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\storage\SearchStorage;

class TmdbApiAdapter {

  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly RequestExecutor $executor,
    private readonly Teasers $teasers,
    private readonly LockBackendInterface $lock,
    private readonly SearchStorage $search,
    private readonly DateHelper $dates,
  ) {
  }

  public function getTeaser(NodeBundle $bundle, int $id): MovieTeaser|TvTeaser|null {
    return $this->teasers->load($bundle, $id);
  }

  public function getNodeTeaser(NodeInterface $node): MovieTeaser|TvTeaser|null {
    $id = $node->field_tmdb_id->value;

    return $id ? $this->getTeaser(NodeBundle::from($node->bundle()), $id) : NULL;
  }

  public function fetchTeaser(NodeBundle $bundle, int $id, Language $lang): MovieTeaserUpdate|TvTeaserUpdate {
    return $this->teasers->fetch($bundle, $id, $lang);
  }

  public function ensureTeaser(NodeBundle $bundle, int $id, Language $lang): MovieTeaser|TvTeaser|null {
    return $this->teasers->ensure($bundle, $id, $lang);
  }

  public function getCollectionById(int $collection_id, Language $lang): ?array {
    $collection = new MovieCollection($this->importer, $collection_id, $lang);

    return $this->executor->execute($collection);
  }

  public function getRelated(
    NodeBundle $bundle,
    int $tmdb_id,
    Language $lang,
    int $page,
    TmdbLocalStorageType $type,
  ): ?array {
    // TMDb includes both first pages in the full response.
    if ($page === 1) {
      return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang)[$type->value] ?? [];
    }

    $request = new Related($this->importer, $bundle, $tmdb_id, $lang, $page, $type);

    return $this->executor->execute($request);
  }

  public function getTmdbIdByImdbId(string $imdb_id): ?array {
    return $this->executor->execute(new FindByImdbId($imdb_id));
  }

  public function getImdbId(NodeBundle $bundle, int $tmdb_id, bool $only_cached = FALSE): string {
    $row = $this->getTeaser($bundle, $tmdb_id);

    if (!$only_cached && ($row->imdb_id ?? NULL) === NULL) {
      $row = $this->ensureTeaser($bundle, $tmdb_id, Language::en);
    }

    return $row->imdb_id ?? '';
  }

  public function getCommonFieldsByTmdbId(NodeBundle $bundle, int $tmdb_id, Language $lang, bool $only_cached = FALSE): ?array {
    return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang, $only_cached)['common'] ?? [];
  }

  public function getCommonFieldValue(NodeInterface $node, string $field_name): mixed {
    $bundle = NodeBundle::from($node->bundle());
    $tmdb_id = $node->field_tmdb_id->value;
    $lang = Language::from($node->language()->getId());
    $common = $this->getCommonFieldsByTmdbId($bundle, $tmdb_id, $lang);

    return $common[$field_name] ?? NULL;
  }

  public function getFullInfoByTmdbId(NodeBundle $bundle, int $tmdb_id, Language $lang, bool $only_cached = FALSE): array {
    $request = new FullRequest($this->importer, $bundle, $tmdb_id, $lang);

    return $this->executor->execute($request, $only_cached) ?? [];
  }

  public function getSeason(int $tv_tmdb_id, int $season_number, Language $lang, bool $only_cached = FALSE): ?array {
    $query = new Seasons($tv_tmdb_id, $season_number, $lang);

    $season = $this->executor->execute($query, TRUE);

    if ($season !== NULL || $only_cached) {
      return $season;
    }

    // Runtime calculation and the season tab can request the same file.
    $key = "tmdb:season:$tv_tmdb_id:$season_number:$lang->value";

    if (!$this->lock->acquire($key)) {
      $this->lock->wait($key, 10);

      return $this->executor->execute($query, TRUE);
    }

    try {
      return $this->executor->execute($query);
    }
    finally {
      $this->lock->release($key);
    }
  }

  public function getEpisodeImdbId(int $tv_tmdb_id, int $season_number, int $episode_number, bool $only_cached = FALSE): ?string {
    $query = new EpisodeImdbId($tv_tmdb_id, $season_number, $episode_number);

    $data = $this->executor->execute($query, $only_cached);

    // An empty ID is a known absence. NULL means the file is missing.
    return $data === NULL ? NULL : ($data['imdb_id'] ?? '');
  }

  public function getPerson(int $tmdb_id, Language $lang): ?array {
    return $this->executor->execute(new Person($this->importer, $tmdb_id, $lang));
  }

  public function search(string $query, TmdbSearchType $type, Language $lang, int $page = 1): ?array {
    return $this->executor->execute(new Search(
      $this->importer,
      $this->search,
      $this->dates,
      $type,
      $lang,
      $query,
      $page,
    ));
  }

}
