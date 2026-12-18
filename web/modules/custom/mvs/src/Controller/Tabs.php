<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\NodeInterface;
use Drupal\tmdb\builder\MediaTabsBuilder;
use Drupal\tmdb\builder\SeasonBuilder;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbTeaser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

final readonly class Tabs implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private LanguageManagerInterface $languages,
    #[Autowire(service: 'tmdb.media_tabs')]
    private MediaTabsBuilder $tabs,
    #[Autowire(service: 'tmdb.season_builder')]
    private SeasonBuilder $seasons,
    #[Autowire(service: 'tmdb.adapter')]
    private TmdbApiAdapter $adapter,
    #[Autowire(service: 'tmdb.tmdb_teaser')]
    private TmdbTeaser $teasers,
  ) {}

  public function tab(NodeInterface $node_id, string $tab): array {
    return $this->tabs->build($node_id, $tab, Language::content($this->languages));
  }

  public function season(NodeInterface $node_id, int $season): array {
    return $this->seasons->build($node_id, $season, Language::content($this->languages));
  }

  public function more(NodeInterface $nid, int $page, string $type): array|Response {
    $bundle = NodeBundle::from($nid->bundle());
    $id = (int) $nid->field_tmdb_id->value;
    $lang = Language::content($this->languages);
    $storage = TmdbLocalStorageType::from($type);
    $data = $storage === TmdbLocalStorageType::recommendations
      ? $this->adapter->getRecommendations($bundle, $id, $lang, $page)
      : $this->adapter->getSimilar($bundle, $id, $lang, $page);

    // Leave the button available for another attempt if TMDb failed.
    if (!$data) {
      return new Response('', Response::HTTP_NO_CONTENT);
    }

    return $this->teasers->suggestions($storage, $nid->id(), $bundle, $lang, $data, $page);
  }

}
