<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\storage\SearchStorage;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorage;
use Drupal\tmdb\TmdbLocalStorageFilePath;

final readonly class Search extends Request {

  public function __construct(
    private TeaserImporter $importer,
    private SearchStorage $cache,
    private DateHelper $dates,
    private TmdbSearchType $search_type,
    private Language $lang,
    private string $query,
    private int $page = 1,
  ) {
    if ($page < 1 || strpbrk($query, "/\\\0") !== FALSE) {
      throw new \InvalidArgumentException('Invalid search phrase or page.');
    }
  }

  #[\Override]
  public function load(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path): ?array {
    if (!$this->cache->fresh($this->query, $this->lang, $this->search_type)) {
      return NULL;
    }

    $data = $storage->load($path);

    if (!is_array($data['results'] ?? NULL) || !isset($data['total_results'])) {
      return NULL;
    }

    $data['page'] = $this->page;

    return $data;
  }

  #[\Override]
  public function save(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path, array $data): void {
    if (!isset($data['total_results']) || !$storage->save($path, $data)) {
      return;
    }

    if ($this->page === 1) {
      $storage->deletePages($path);
      $this->cache->refresh($this->query, $this->lang, $this->search_type);
    }
  }

  #[\Override]
  public function fetch(Api $api): array {
    $search = $api->client()->getSearchApi();
    $options = [
      'language' => $this->lang->name,
      'page' => $this->page,
      'include_adult' => TRUE,
    ];

    return match ($this->search_type) {
      TmdbSearchType::multi => $search->searchMulti($this->query, $options),
      TmdbSearchType::movies => $search->searchMovies($this->query, $options),
      TmdbSearchType::tv => $search->searchTv($this->query, $options),
      TmdbSearchType::persons => $search->searchPersons($this->query, $options),
    };
  }

  private function getMediaType(): ?string {
    return match ($this->search_type) {
      TmdbSearchType::movies => 'movie',
      TmdbSearchType::tv => 'tv',
      TmdbSearchType::persons => 'person',
      default => NULL,
    };
  }

  #[\Override]
  public function path(): TmdbLocalStorageFilePath {
    $first = new TmdbLocalStorageFilePath(
      'search',
      "{$this->query}_1",
      [$this->lang->name, $this->search_type->name],
    );

    return $this->page === 1
      ? $first
      : new TmdbLocalStorageFilePath("$first.pages", (string) $this->page);
  }

  #[\Override]
  public function prepare(array $data): array {
    if ($this->search_type !== TmdbSearchType::persons) {
      $bundle = NodeBundle::tryFrom($this->getMediaType() ?? '');
      $this->importer->import($this->lang, $bundle, $data['results']);
    }

    return [
      'page' => $this->page,
      'total_pages' => $data['total_pages'],
      'total_results' => $data['total_results'],
      'results' => $this->filterResults($data['results']),
    ];
  }

  private function filterResults(array $results): array {
    $filtered = [];

    foreach ($results as $result) {
      if ($x = $this->filterResult($result)) {
        $filtered[] = $x;
      }
    }

    return $filtered;
  }

  private function filterResult(array $tmdb_entity): ?array {
    $label = $tmdb_entity['title'] ?? $tmdb_entity['name'] ?? NULL;
    $type = match ($tmdb_entity['media_type'] ?? $this->getMediaType()) {
      'movie' => 'm',
      'tv' => 't',
      'person' => 'p',
      default => NULL,
    };

    if (empty($tmdb_entity['id']) || !$label || !$type) {
      return NULL;
    }

    $return = ['t' => $type, 'i' => $tmdb_entity['id'], 'l' => $label];

    if (!empty($tmdb_entity['poster_path'])) {
      $return['p'] = $tmdb_entity['poster_path'];
    }

    if (!empty($tmdb_entity['profile_path'])) {
      $return['a'] = $tmdb_entity['profile_path'];
    }

    if (!empty($tmdb_entity['release_date'])) {
      $return['y'] = $this->dates->dateStringToYear($tmdb_entity['release_date']);
    }

    if (!empty($tmdb_entity['first_air_date'])) {
      $return['y'] = $this->dates->dateStringToYear($tmdb_entity['first_air_date']);
    }

    if (!empty($tmdb_entity['gender'])) {
      $return['g'] = $tmdb_entity['gender'];
    }

    if (!empty($tmdb_entity['known_for_department'])) {
      $return['k'] = $tmdb_entity['known_for_department'];
    }

    return $return;
  }

  #[\Override]
  public function expand(array $data): array {
    foreach ($data['results'] as $k => $result) {
      switch ($result['t']) {
        case 'm':
        case 't':
          $data['results'][$k] = [
            'id' => $result['i'],
            'type' => $result['t'] === 'm' ? 'movie' : 'tv',
            'label' => $result['l'],
            'poster' => $result['p'] ?? NULL,
            'year' => $result['y'] ?? NULL,
          ];

          break;

        case 'p':
          $data['results'][$k] = [
            'id' => $result['i'],
            'type' => 'person',
            'name' => $result['l'],
            'profile_path' => $result['a'] ?? NULL,
            'gender' => $result['g'] ?? 0,
            'known_for_department' => $result['k'] ?? NULL,
          ];

          break;
      }
    }

    return $data;
  }

}
