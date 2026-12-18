<?php

namespace Drupal\mvs\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\mvs\Constant;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\OpenGraph;
use Drupal\node\NodeInterface;
use Drupal\tmdb\enum\TmdbImageFormat;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

final class MetaTag {

  use StringTranslationTrait;

  public function __construct(
    private readonly RouteMatchInterface $route,
    private readonly LanguageManagerInterface $languages,
    private readonly ThemeManagerInterface $themes,
    #[AutowireServiceClosure('tmdb.adapter')]
    private readonly \Closure $adapter,
  ) {}

  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $route = $this->route->getRouteName();
    $current = $this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
    $lang = Language::from($current->getId());

    if ($route === 'entity.node.canonical') {
      $this->node($attachments, $this->route->getParameter('node'), $lang);
    }
    elseif (
      $route
      && !str_starts_with($route, 'entity.')
      && !str_starts_with($route, 'person.')
    ) {
      $this->site($attachments);
    }

    OpenGraph::attach($attachments, 'locale', $lang->locale());

    foreach ($this->languages->getLanguages() as $code => $language) {
      $alternate = Language::tryFrom($code);

      if ($alternate && $alternate !== $lang) {
        OpenGraph::attach($attachments, 'locale:alternate', $alternate->locale());
      }
    }
  }

  private function node(array &$attachments, NodeInterface $node, Language $lang): void {
    $bundle = NodeBundle::tryFrom($node->bundle());

    if (!$bundle) {
      return;
    }

    $adapter = ($this->adapter)();
    $teaser = $adapter->getNodeTeaser($node);
    $title = $teaser?->title($lang) ?? $node->getTitle();
    $year = $teaser->release_year ?? NULL;

    if (!empty($teaser->start_year)) {
      $year = $teaser->start_year . '–' . $teaser->end_year;
    }

    $details = $year ? [$year] : [];

    if ($lang === Language::uk) {
      $details[] = $teaser->title_en ?? $node->getUntranslated()->getTitle();
    }

    if ($details) {
      $title .= ' (' . implode(', ', $details) . ')';
    }

    $type = $bundle === NodeBundle::movie ? 'video.movie' : 'video.tv_show';
    OpenGraph::attach($attachments, 'title', $title);
    OpenGraph::attach($attachments, 'type', $type);

    if ($poster = $teaser?->posterPath($lang)) {
      $image = Constant::TMDB_IMAGE_BASE_URL . TmdbImageFormat::w780->name . $poster;
      OpenGraph::attach($attachments, 'image', $image);
    }

    $url = $node->toUrl()->setAbsolute()->toString();
    $description = $adapter->getCommonFieldValue($node, 'overview') ?? '';
    OpenGraph::attach($attachments, 'url', $url);
    OpenGraph::attach($attachments, 'description', $description);
  }

  private function site(array &$attachments): void {
    $path = $this->themes->getActiveTheme()->getPath();
    $image = Url::fromUri("base:/$path/logo-big.png")->setAbsolute()->toString();
    $description = $this->t('Information about each movie - looking for a description, actors or genre? We have it all!');

    OpenGraph::attach($attachments, 'site_name', 'Movies');
    OpenGraph::attach($attachments, 'image', $image);
    OpenGraph::attach($attachments, 'title', $this->t('Find the best movies'));
    OpenGraph::attach($attachments, 'description', $description);
    OpenGraph::attach($attachments, 'type', 'website');
    OpenGraph::attach($attachments, 'url', Url::fromRouteMatch($this->route)->setAbsolute()->toString());
  }

}
