<?php

namespace Drupal\tmdb;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\CacheableTmdbRequest\CacheableTmdbRequest;
use Drupal\tmdb\CacheableTmdbRequest\EpisodeImdbId;
use Drupal\tmdb\CacheableTmdbRequest\FindByImdbId;
use Drupal\tmdb\CacheableTmdbRequest\FullRequest;
use Drupal\tmdb\CacheableTmdbRequest\Genres;
use Drupal\tmdb\CacheableTmdbRequest\MovieCollection;
use Drupal\tmdb\CacheableTmdbRequest\Person;
use Drupal\tmdb\CacheableTmdbRequest\Recommendations;
use Drupal\tmdb\CacheableTmdbRequest\Search;
use Drupal\tmdb\CacheableTmdbRequest\Seasons;
use Drupal\tmdb\CacheableTmdbRequest\Similar;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaser;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Tmdb\Exception\TmdbApiException;

class TmdbApiAdapter {

  public function __construct(
    private readonly TeaserImporter $importer,
    private readonly TmdbLocalStorage $storage,
    private readonly LoggerInterface $logger,
    private readonly MovieTeaserStorage $movies,
    private readonly TvTeaserStorage $tv,
    private readonly LockBackendInterface $lock,
  ) {
  }

  public function getTeaser(NodeBundle $bundle, int $id): MovieTeaser|TvTeaser|null {
    $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;

    return $storage->load($id);
  }

  public function getNodeTeaser(NodeInterface $node): MovieTeaser|TvTeaser|null {
    $id = $node->field_tmdb_id->value;

    return $id ? $this->getTeaser(NodeBundle::from($node->bundle()), $id) : NULL;
  }

  public function nodeSearchTitle(NodeInterface $node): string {
    $teaser = $this->getNodeTeaser($node);
    $title = $teaser->title_en ?? $node->getTranslation(Language::en->value)->getTitle();
    $title = preg_replace('/[^a-zа-я\d\s-]/iu', '', $title);
    $year = $teaser->release_year ?? $teaser->start_year ?? NULL;

    return $year ? $title . ' ' . $year : $title;
  }

  public function fetchTeaser(NodeBundle $bundle, int $id, Language $lang): MovieTeaserUpdate|TvTeaserUpdate {
    $request = new FullRequest($this->importer, $bundle, $id, $lang);

    return $request->fetchTeaser();
  }

  /**
   * Fetch only the missing language, leaving page files for actual page views.
   */
  public function ensureTeaser(NodeBundle $bundle, int $id, Language $lang): MovieTeaser|TvTeaser|null {
    $row = $this->getTeaser($bundle, $id);

    if ($row?->title($lang) && $row->imdb_id !== NULL) {
      return $row;
    }

    try {
      $update = $this->fetchTeaser($bundle, $id, $lang);
    }
    catch (TmdbApiException | ClientExceptionInterface $e) {
      $this->logger->warning('Failed to load @bundle @id (@error).', [
        '@bundle' => $bundle->value,
        '@id' => $id,
        '@error' => $e::class,
      ]);

      return $row;
    }

    $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;
    $storage->saveMultiple($update);

    return $storage->load($id);
  }

  public function getCollectionById(int $collection_id, Language $lang): ?array {
    $collection = new MovieCollection($this->importer, $collection_id, $lang);

    return $this->execute($collection);
  }

  /**
   * Get YouTube videos for movie or TV show.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param Language $lang
   *
   * @return array
   */
  public function getVideos(NodeBundle $bundle, int $tmdb_id, Language $lang): array {
    return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang)['videos'] ?? [];
  }

  /**
   * Get movie or TV cast persons from TMDb API.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   *
   * @return array
   */
  public function getCast(NodeBundle $bundle, int $tmdb_id, Language $lang): array {
    return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang)['cast'] ?? [];
  }

  /**
   * Get movie or TV crew persons from TMDb API.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   *
   * @return array
   */
  public function getCrew(NodeBundle $bundle, int $tmdb_id, Language $lang): array {
    return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang)['crew'] ?? [];
  }

  /**
   * Fetch from TMDb API or TmdbLocalStorage recommendations for some movie or
   * TV by TMDb ID.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param Language $lang
   * @param int $page
   *   Recommendations responses have a maximum of 20 teasers on each page.
   *   $page is the page in TMDb API that we want to get.
   *
   * @return array|null
   */
  public function getRecommendations(NodeBundle $bundle, int $tmdb_id, Language $lang, int $page): ?array {
    if ($page === 1) {
      $full_info = $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang);

      return $full_info['recommendations'] ?? [];
    }

    return $this->execute(new Recommendations($this->importer, $bundle, $tmdb_id, $lang, $page));
  }

  /**
   * Fetch from TMDb API or TmdbLocalStorage similar for some movie or TV by
   * TMDb ID.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param Language $lang
   * @param int $page
   *   Similar responses have a maximum of 20 teasers on each page.
   *   $page is the page in TMDb API that we want to get.
   *
   * @return array|null
   */
  public function getSimilar(NodeBundle $bundle, int $tmdb_id, Language $lang, int $page): ?array {
    if ($page === 1) {
      $full_info = $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang);

      return $full_info['similar'] ?? [];
    }

    return $this->execute(new Similar($this->importer, $bundle, $tmdb_id, $lang, $page));
  }

  /**
   * Search movie or TV show in TMDb API by IMDb ID.
   *
   * @param string $imdb_id
   *
   * @return array|null
   *   [NodeBundle, int].
   */
  public function getTmdbIdByImdbId(string $imdb_id): ?array {
    return $this->execute(new FindByImdbId($imdb_id));
  }

  /**
   * Get IMDb ID by TMDb ID.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param bool $only_cached
   *   If TRUE, the method will return only a cached result if it exists and
   *   doesn't send request to TMDb API.
   *
   * @return string
   */
  public function getImdbId(NodeBundle $bundle, int $tmdb_id, bool $only_cached = FALSE): string {
    $row = $this->getTeaser($bundle, $tmdb_id);

    if (!$only_cached && ($row->imdb_id ?? NULL) === NULL) {
      $row = $this->ensureTeaser($bundle, $tmdb_id, Language::en);
    }

    return $row->imdb_id ?? '';
  }

  /**
   * Get common info for movie or TV.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param Language $lang
   * @param bool $only_cached
   *   If TRUE, the method will return only a cached result if it exists and
   *   doesn't send request to TMDb API.
   *
   * @return array|null
   */
  public function getCommonFieldsByTmdbId(NodeBundle $bundle, int $tmdb_id, Language $lang, bool $only_cached = FALSE): ?array {
    return $this->getFullInfoByTmdbId($bundle, $tmdb_id, $lang, $only_cached)['common'] ?? [];
  }

  /**
   * Get the value of some common movie or TV field from TMDb API or cached
   * file.
   *
   * @param $field_name
   *   Name of common field in TMDbLocalStorage (some fields key rewrote with
   *   more logical name).
   *
   * @return mixed|null
   *   Field value.
   */
  public function getCommonFieldValue(NodeInterface $node, string $field_name): mixed {
    $bundle = NodeBundle::from($node->bundle());
    $tmdb_id = $node->{'field_tmdb_id'}->value;
    $lang = Language::from($node->language()->getId());
    $common = $this->getCommonFieldsByTmdbId($bundle, $tmdb_id, $lang);

    return $common[$field_name] ?? NULL;
  }

  /**
   * Get all Movie or TV info from TMDb API.
   *
   * @param NodeBundle $bundle
   * @param int $tmdb_id
   * @param Language $lang
   * @param bool $only_cached
   *   If TRUE, the method will return only a cached result if it exists and
   *   doesn't send request to TMDb API.
   *
   * @return array
   */
  public function getFullInfoByTmdbId(NodeBundle $bundle, int $tmdb_id, Language $lang, bool $only_cached = FALSE): array {
    $name = "{$bundle->name}_{$tmdb_id}_{$lang->name}";
    $data = &drupal_static(__METHOD__ . $name);

    if (is_null($data)) {
      $query = new FullRequest($this->importer, $bundle, $tmdb_id, $lang);
      $data = $this->execute($query, $only_cached);

      if (!$only_cached) {
        $data ??= [];
      }
    }

    return $data ?? [];
  }

  /**
   * Get season and nested episodes info form TMDb API.
   *
   * @param int $tv_tmdb_id
   * @param int $season_number
   * @param Language $lang
   * @param bool $only_cached
   *   If TRUE, the method will return only a cached result if it exists and
   *   doesn't send request to TMDb API.
   *
   * @return array|null
   */
  public function getSeason(int $tv_tmdb_id, int $season_number, Language $lang, bool $only_cached = FALSE): ?array {
    $query = new Seasons($tv_tmdb_id, $season_number, $lang);

    $season = $this->execute($query, TRUE);

    if ($season !== NULL || $only_cached) {
      return $season;
    }

    // Runtime calculation and the season tab can request the same file.
    $key = "tmdb:season:$tv_tmdb_id:$season_number:$lang->value";

    if (!$this->lock->acquire($key)) {
      $this->lock->wait($key, 10);

      return $this->execute($query, TRUE);
    }

    try {
      return $this->execute($query);
    }
    finally {
      $this->lock->release($key);
    }
  }

  /**
   * Get episode IMDb ID from TMDb API.
   *
   * @param int $tv_tmdb_id
   * @param int $season_number
   * @param int $episode_number
   * @param bool $only_cached
   *   If TRUE, the method will return only a cached result if it exists and
   *   doesn't send request to TMDb API.
   *
   * @return string|null
   */
  public function getEpisodeImdbId(int $tv_tmdb_id, int $season_number, int $episode_number, bool $only_cached = FALSE): ?string {
    $query = new EpisodeImdbId($tv_tmdb_id, $season_number, $episode_number);

    $data = $this->execute($query, $only_cached);

    // An empty ID is a known absence. NULL means the file is missing.
    return $data === NULL ? NULL : ($data['imdb_id'] ?? '');
  }

  /**
   * Get all genres for type "Movie" from TMDb API.
   *
   * @param Language $lang
   *   The language in which the genres will be returned.
   *
   * @return array
   */
  public function getMovieGenres(Language $lang): array {
    return $this->execute(new Genres(NodeBundle::movie, $lang)) ?? [];
  }

  /**
   * Get all genres for type "TV" from TMDb API.
   *
   * @param Language $lang
   *   The language in which the genres will be returned.
   *
   * @return array
   */
  public function getTvGenres(Language $lang): array {
    return $this->execute(new Genres(NodeBundle::tv, $lang)) ?? [];
  }

  /**
   * Get person info.
   *
   * @param int $tmdb_id
   *   Person TMDb ID.
   * @param Language $lang
   *
   * @return array|null
   */
  public function getPerson(int $tmdb_id, Language $lang): ?array {
    return $this->execute(new Person($this->importer, $tmdb_id, $lang));
  }

  /**
   * Perform a search.
   *
   * @param string $search_string
   *   A string of search in movies, TV series, or persons.
   * @param TmdbSearchType $search_type
   * @param Language $lang
   * @param int $page
   *
   * @return array|null
   */
  public function search(string $search_string, TmdbSearchType $search_type, Language $lang, int $page = 1): ?array {
    return $this->execute(new Search($this->importer, $search_type, $lang, $search_string, $page));
  }

  private function execute(CacheableTmdbRequest $request, bool $only_cached = FALSE): ?array {
    return $request->response($this->storage, $this->logger, $only_cached);
  }

}
