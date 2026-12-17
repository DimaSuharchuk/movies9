<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\node\Entity\Node;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbApiAdapter;

final class MediaPageBuilder {

  use ImageBuilder;
  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly ImdbRating $ratings,
    private readonly MediaPropertiesBuilder $properties,
    private readonly MediaTabsBuilder $tabs,
    private readonly AccountProxyInterface $account,
  ) {}

  public function build(array &$build, Node $node, bool $compact): void {
    $bundle = NodeBundle::from($node->bundle());
    $id = (int) $node->field_tmdb_id->value;
    $lang = Language::from($node->language()->getId());
    $data = $compact ? [] : $this->adapter->getFullInfoByTmdbId($bundle, $id, $lang);
    $common = $data['common'] ?? [];
    $teaser = $this->adapter->getTeaser($bundle, $id);
    $title = $teaser?->title($lang) ?? $node->label();
    $original = $teaser->title_en ?? $node->getUntranslated()->label();
    $imdb = $teaser->imdb_id ?? NULL;
    $rating = $imdb ? $this->ratings->getRating($imdb) : 0.0;
    $cache = CacheableMetadata::createFromRenderArray($build);
    $cache->addCacheTags(["tmdb_{$bundle->value}_teaser:$id", 'imdb:ratings']);

    $build['#media'] = [
      'title' => $title,
      'original' => $lang === Language::en ? NULL : $original,
      'rating' => $rating ? round($rating, 1) : NULL,
    ];

    if ($poster = $teaser?->posterPath($lang)) {
      $build['poster'] = $this->buildTmdbImageRenderableArray(
        $compact ? TmdbImageFormat::w185 : TmdbImageFormat::w400,
        $poster,
        $title,
      );
    }

    if (!$compact) {
      $cache->addCacheContexts(['user.permissions', 'user.roles:verified', 'user.is_super_user']);
      $build['#media'] += [
        'approved' => (bool) $node->field_approved->value,
        'overview' => $common['overview'] ?? NULL,
        'properties' => $this->properties->build($node, $common, $teaser, $rating),
      ];
      $build['genres'] = $this->genres($node, $cache);
      $build['tabs'] = $this->tabs->links($node, $data);
      $build['actions'] = $this->actions($original);
      $build['initial_tab'] = $this->tabs->initial($node, $data, $lang);
    }

    $cache->applyTo($build);
  }

  private function genres(Node $node, CacheableMetadata $cache): array {
    $links = [];
    $lang = $node->language()->getId();

    foreach ($node->field_genres->referencedEntities() as $term) {
      $cache->addCacheableDependency($term);

      if ($term->hasTranslation($lang)) {
        $term = $term->getTranslation($lang);
      }

      $links[] = [
        '#type' => 'link',
        '#title' => $term->label(),
        '#url' => Url::fromRoute('mvs.catalog.home', [], ['query' => ['genres' => $term->id()]]),
      ];
    }

    return $links;
  }

  private function actions(string $title): array {
    $actions = [];

    if ($this->account->hasPermission('administer site configuration')) {
      $actions['copy-movie-admin-info'] = [
        '#type' => 'button',
        '#attributes' => [
          'title' => $this->t('Copy movie info for Excel'),
          'class' => ['copy-movie-admin-info-icon'],
        ],
        '#attached' => ['library' => ['tmdb/copy_movie_admin_info']],
      ];
    }

    if (
      (int) $this->account->id() === 1
      || in_array('verified', $this->account->getRoles(), TRUE)
    ) {
      $search = str_replace(["'", '/'], ' ', $title);
      $search = preg_replace('/[^a-z\d\s-]/iu', '', $search);

      $actions['uakino'] = [
        '#type' => 'link',
        '#title' => 'torrent',
        '#url' => Url::fromUri('//uakino.best/index.php', [
          'query' => ['do' => 'search', 'story' => $search],
        ]),
        '#attributes' => [
          'title' => $this->t('Go to uakino', [], ['context' => 'uakino']),
          'class' => ['uakino-icon'],
          'target' => '_blank',
        ],
      ];
    }

    return $actions;
  }

}
