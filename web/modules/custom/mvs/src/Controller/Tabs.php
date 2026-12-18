<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AppendCommand;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\RemoveCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\Entity\Node;
use Drupal\tmdb\builder\MediaTabsBuilder;
use Drupal\tmdb\builder\SeasonBuilder;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbTeaser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

final readonly class Tabs implements ContainerInjectionInterface {

  public function __construct(
    private LanguageManagerInterface $languages,
    private MediaTabsBuilder $tabs,
    private SeasonBuilder $seasons,
    private TmdbApiAdapter $adapter,
    private TmdbTeaser $teasers,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Tabs {
    return new self(
      $container->get('language_manager'),
      $container->get('tmdb.media_tabs'),
      $container->get('tmdb.season_builder'),
      $container->get('tmdb.adapter'),
      $container->get('tmdb.tmdb_teaser'),
    );
  }

  public function tab(Request $request, Node $node_id, string $tab): AjaxResponse {
    // Ignore a late initial response if the visitor switched tabs.
    $initial = $tab === 'seasons' && $request->query->getBoolean('initial');
    $selector = $initial
      ? '#js-replaceable-block:has([data-initial-season])'
      : '#js-replaceable-block';
    $content = $this->tabs->build($node_id, $tab, Language::content($this->languages));

    return (new AjaxResponse())->addCommand(new ReplaceCommand($selector, $content));
  }

  public function season(Node $node_id, int $season): AjaxResponse {
    $content = $this->seasons->build($node_id, $season, Language::content($this->languages));

    return (new AjaxResponse())->addCommand(new HtmlCommand('#js-replaceable-block', $content));
  }

  public function more(Node $nid, int $page, string $type): AjaxResponse {
    $response = new AjaxResponse();
    $bundle = NodeBundle::from($nid->bundle());
    $id = (int) $nid->field_tmdb_id->value;
    $lang = Language::content($this->languages);
    $storage = TmdbLocalStorageType::from($type);
    $data = $storage === TmdbLocalStorageType::recommendations
      ? $this->adapter->getRecommendations($bundle, $id, $lang, $page)
      : $this->adapter->getSimilar($bundle, $id, $lang, $page);

    // Leave the button available for another attempt if TMDb failed.
    if (!$data) {
      return $response;
    }

    $items = $this->teasers->buildAttachableTmdbTeasers(
      $storage,
      $nid->id(),
      $data['results'],
      $bundle,
      $lang,
      $page,
      $data['total_pages'] > $page,
    );
    $response->addCommand(new RemoveCommand('.more-button-wrapper'));
    $response->addCommand(new AppendCommand('.append-place', $items));

    return $response;
  }

}
