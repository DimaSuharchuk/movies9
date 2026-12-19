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
use Drupal\node\NodeInterface;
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

  public function build(array &$build, NodeInterface $node, bool $compact): void {
    $bundle = NodeBundle::from($node->bundle());
    $id = (int) $node->field_tmdb_id->value;
    $lang = Language::from($node->language()->getId());
    $data = $compact ? [] : $this->adapter->getFullInfoByTmdbId($bundle, $id, $lang);
    $teaser = $this->adapter->getTeaser($bundle, $id);
    $title = $teaser?->title($lang) ?? $node->label();
    $original = $teaser->title_en ?? $node->getUntranslated()->label();
    $imdb = $teaser?->imdb_id;
    $rating = $imdb ? round($this->ratings->getRating($imdb), 1) : 0.0;

    $cache = CacheableMetadata::createFromRenderArray($build);
    $cache->addCacheTags(["tmdb_{$bundle->value}_teaser:$id", 'imdb:ratings']);

    $build['#media'] = [
      'title' => $title,
      'original' => $lang === Language::en ? NULL : $original,
      'rating' => $rating ?: NULL,
    ];

    if ($poster = $teaser?->posterPath($lang)) {
      $build['poster'] = $this->buildTmdbImageRenderableArray(
        $compact ? TmdbImageFormat::w185 : TmdbImageFormat::w400,
        $poster,
        $title,
      );

      if (!$compact) {
        $build['poster']['#attributes'] = [
          'loading' => 'eager',
          'fetchpriority' => 'high',
        ];
      }
    }

    if (!$compact) {
      // Retry incomplete pages on the next request after a TMDb failure.
      if (!$data) {
        $cache->setCacheMaxAge(0);
      }

      $common = $data['common'] ?? [];
      $cache->addCacheContexts(['user.permissions', 'user.roles:verified', 'user.is_super_user']);
      $build['#media'] += [
        'approved' => (bool) $node->field_approved->value,
        'overview' => $common['overview'] ?? NULL,
        'properties' => $this->properties->build($node, $common, $teaser, $rating),
      ];
      $build['genres'] = $this->genres($node, $lang, $cache);
      $build['tabs'] = $this->tabs->links($node, $data);
      $build['actions'] = $this->actions($original);
      $build['initial_tab'] = $this->tabs->initial($node, $data, $lang);
    }

    $cache->applyTo($build);
  }

  private function genres(NodeInterface $node, Language $lang, CacheableMetadata $cache): array {
    $links = [];

    foreach ($node->field_genres->referencedEntities() as $term) {
      $cache->addCacheableDependency($term);

      if ($term->hasTranslation($lang->value)) {
        $term = $term->getTranslation($lang->value);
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

      $label = $this->t('Go to uakino', [], ['context' => 'uakino']);
      $actions['uakino'] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromUri('//uakino.best/index.php', [
          'query' => ['do' => 'search', 'story' => $search],
        ]),
        '#attributes' => [
          'title' => $label,
          'class' => ['uakino-icon'],
          'target' => '_blank',
        ],
      ];
    }

    return $actions;
  }

}
