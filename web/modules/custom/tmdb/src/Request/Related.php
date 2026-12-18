<?php

namespace Drupal\tmdb\Request;

use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\storage\FilePath;
use Drupal\tmdb\TeaserImporter;

final readonly class Related extends Request {

  public function __construct(
    private TeaserImporter $importer,
    private NodeBundle $bundle,
    private int $tmdb_id,
    private Language $lang,
    private int $page,
    private TmdbLocalStorageType $type,
  ) {
  }

  #[\Override]
  public function fetch(Api $api): array {
    $media = $api->media($this->bundle);
    $options = ['language' => $this->lang->name, 'page' => $this->page];

    return match ($this->type) {
      TmdbLocalStorageType::recommendations => $media->getRecommendations($this->tmdb_id, $options),
      TmdbLocalStorageType::similar => $media->getSimilar($this->tmdb_id, $options),
    };
  }

  #[\Override]
  public function prepare(array $data): array {
    if (!isset($data['results'])) {
      return [];
    }

    $this->importer->import($this->lang, $this->bundle, $data['results']);

    return $this->related($data);
  }

  #[\Override]
  public function path(): FilePath {
    // Preserve the original directory order for each list.
    $folders = match ($this->type) {
      TmdbLocalStorageType::recommendations => [$this->lang->name, $this->bundle->name],
      TmdbLocalStorageType::similar => [$this->bundle->name, $this->lang->name],
    };

    return new FilePath($this->type->value, "{$this->tmdb_id}_$this->page", $folders);
  }

}
