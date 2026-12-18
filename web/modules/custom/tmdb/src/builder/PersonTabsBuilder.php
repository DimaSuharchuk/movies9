<?php

namespace Drupal\tmdb\builder;

use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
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
      'filmography' => $this->link($id, 'filmography', $this->t('Filmography', [], ['context' => 'Extra tabs'])),
    ];

    if ($gallery) {
      $links['gallery'] = $this->link($id, 'gallery', $this->t('Gallery', [], ['context' => 'Extra tabs']));
    }

    return $links;
  }

  private function link(int $id, string $tab, TranslatableMarkup $title): array {
    $url = Url::fromRoute('person.tab', ['tmdb_id' => $id, 'tab' => $tab]);
    $link = [
      '#type' => 'link',
      '#title' => $title,
      '#url' => $url,
    ];

    (new Htmx())
      ->get($url)
      ->onlyMainContent()
      ->target('#person-tab')
      ->sync('.field-tabs:replace')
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
      $item['#attributes']['data-full_image'] = Constant::TMDB_IMAGE_BASE_URL . TmdbImageFormat::w780->name . $path;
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

    foreach (['cast' => 'acting', 'crew' => 'production'] as $role => $section) {
      if (!empty($credits[$role])) {
        $build[$section] = $this->section($credits[$role], $section, $lang);
      }
    }

    return $build;
  }

  private function section(array $teasers, string $id, Language $lang): array {
    $build = [
      '#type' => 'container',
      '#attributes' => [
        'id' => "filmography-$id",
        'class' => ['filmography-wrapper', 'container'],
      ],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => $id === 'acting'
          ? $this->t('Acting', [], ['context' => 'Field label'])
          : $this->t('Production', [], ['context' => 'Field label']),
        '#attributes' => [
          'class' => ['field-title'],
        ],
      ],
    ];

    foreach (NodeBundle::cases() as $bundle) {
      $ids = $teasers[$bundle->value] ?? [];

      if (!$ids) {
        continue;
      }

      $build[$bundle->value] = [
        '#theme' => 'tmdb_items_list',
        '#title' => match ($bundle) {
          NodeBundle::movie => $this->t('Movies', [], ['context' => 'Field label']),
          NodeBundle::tv => $this->t('TVs', [], ['context' => 'Field label']),
        },
        '#items' => $this->teasers->buildTmdbTeasers($ids, $bundle, $lang),
        '#use_container' => FALSE,
      ];
    }

    return $build;
  }

}
