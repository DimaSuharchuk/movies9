<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\mvs\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Serves the catalog and its incremental batches.
 */
final class CatalogController implements ContainerInjectionInterface {

  private const int GENRE_LIMIT = 3;

  public function __construct(
    private readonly Catalog $catalog,
    private readonly LanguageManagerInterface $languages,
    private readonly RendererInterface $renderer,
  ) {}

  public static function create(ContainerInterface $container): CatalogController {
    return new self(
      $container->get('mvs.catalog'),
      $container->get('language_manager'),
      $container->get('renderer'),
    );
  }

  public function page(string $section, Request $request): array|JsonResponse {
    $langcode = $this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
    $genres = $this->catalog->genres($section, $langcode);

    // Keep bookmarked links from the previous exposed genre filter working.
    $requested = $request->query->has('genres')
      ? self::ids($request->query->get('genres'))
      : array_filter($request->query->all('field_genres_target_id'), 'is_string');
    $selected = [];

    foreach ($requested as $id) {
      if (!isset($genres[$id])) {
        continue;
      }

      $selected[$id] = (int) $id;

      if (count($selected) === self::GENRE_LIMIT) {
        break;
      }
    }

    $selected = array_values($selected);

    // Changing filters sends an empty "seen" list.
    $isBatch = $request->isMethod('POST') && $request->request->has('seen');
    $seen = $isBatch ? self::ids($request->request->get('seen')) : [];
    $batch = $this->catalog->batch($section, $langcode, $selected, $seen);

    if ($isBatch) {
      $response = new JsonResponse();
      $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

      return $response->setData([
        'html' => (string) $this->renderer->renderRoot($batch['items']),
        'ids' => $batch['ids'],
        'more' => $batch['more'],
      ]);
    }

    return [
      '#theme' => 'mvs_catalog',
      '#genres' => $genres,
      '#genre_limit' => self::GENRE_LIMIT,
      '#selected' => $selected,
      '#items' => $batch['items'],
      '#ids' => $batch['ids'],
      '#more' => $batch['more'],
      '#attached' => ['library' => ['mvs/catalog']],
      '#cache' => ['max-age' => 0],
    ];
  }

  private static function ids(string $value): array {
    if ($value === '') {
      return [];
    }

    $ids = explode(',', $value, 5001);

    if (count($ids) > 5000) {
      throw new BadRequestHttpException();
    }

    $unique = [];

    foreach ($ids as $id) {
      if (!preg_match('/^[1-9][0-9]{0,9}$/D', $id)) {
        throw new BadRequestHttpException();
      }

      $unique[$id] = (int) $id;
    }

    return array_values($unique);
  }

}
