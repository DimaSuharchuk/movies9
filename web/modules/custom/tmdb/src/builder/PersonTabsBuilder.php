<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\mvs\Constant;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\ImageBuilder;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbTeaser;

final class PersonTabsBuilder {

  use ImageBuilder;
  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbTeaser $teasers,
  ) {}

  public function links(int $id, bool $gallery): array {
    $links = [
      '#attached' => ['library' => ['tmdb/extra-tabs']],
      'filmography' => $this->link($id, 'filmography', 'Filmography'),
    ];

    if ($gallery) {
      $links['gallery'] = $this->link($id, 'gallery', 'Gallery');
    }

    return $links;
  }

  private function link(int $id, string $tab, string $title): array {
    $url = Url::fromRoute('person.tab', ['tmdb_id' => $id, 'tab' => $tab]);
    $link = [
      '#type' => 'link',
      '#title' => $this->t($title, [], ['context' => 'Extra tabs']),
      '#url' => $url,
    ];

    (new Htmx())
      ->get($url)
      ->onlyMainContent()
      ->target('#person-tab')
      ->swap('innerHTML')
      ->applyTo($link);

    return $link;
  }

  public function build(string $tab, array $data, Language $lang): array {
    $content = match ($tab) {
      'gallery' => $this->gallery($data['images'] ?? []),
      'filmography' => $this->filmography($data['combined_credits'] ?? [], $lang),
    };

    return [
      '#theme' => 'tmdb_field',
      '#css_class' => $tab,
      '#content' => $content,
    ];
  }

  private function gallery(array $images): array {
    $items = [];

    foreach ($images as $path) {
      $item = $this->buildTmdbImageRenderableArray(
        TmdbImageFormat::w185,
        $path,
        $this->t('Click to enlarge the image'),
      );
      $item['#attributes']['data-full_image'] = Constant::TMDB_IMAGE_BASE_URL . 'w780' . $path;
      $items[] = $item;
    }

    return [
      '#theme' => 'tmdb_items_list',
      '#items' => $items,
      '#attached' => ['library' => ['person/avatar-full-popup']],
    ];
  }

  private function filmography(array $credits, Language $lang): array {
    $build = [];

    if (!empty($credits['cast'])) {
      $build['acting'] = $this->buildTeasersBlock($lang, $credits['cast'], 'acting', 'Acting');
    }

    if (!empty($credits['crew'])) {
      $build['production'] = $this->buildTeasersBlock($lang, $credits['crew'], 'production', 'Production');
    }

    return $build;
  }

  private function buildTeasersBlock(Language $lang, array $teasers, string $id, string $title): array {
    $build = [
      '#type' => 'container',
      '#attributes' => [
        'id' => "filmography-$id",
        'class' => ['filmography-wrapper', 'container'],
      ],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => $this->t($title, [], ['context' => 'Field label']),
        '#attributes' => [
          'class' => ['field-title'],
        ],
      ],
    ];

    if ($movies = $teasers['movie'] ?? []) {
      $build['movies'] = [
        '#theme' => 'tmdb_items_list',
        '#title' => $this->t('Movies', [], ['context' => 'Field label']),
        '#items' => $this->teasers->buildTmdbTeasers($movies, NodeBundle::movie, $lang),
        '#use_container' => FALSE,
      ];
    }

    if ($tvs = $teasers['tv'] ?? []) {
      $build['tvs'] = [
        '#theme' => 'tmdb_items_list',
        '#title' => $this->t('TVs', [], ['context' => 'Field label']),
        '#items' => $this->teasers->buildTmdbTeasers($tvs, NodeBundle::tv, $lang),
        '#use_container' => FALSE,
      ];
    }

    return $build;
  }

}
