<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\builder\SearchMiniTeaserBuilder;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class Search implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly LanguageManagerInterface $languages,
    private readonly TmdbApiAdapter $adapter,
    private readonly SearchMiniTeaserBuilder $builder,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Search {
    return new self(
      $container->get('language_manager'),
      $container->get('tmdb.adapter'),
      $container->get('tmdb.builder.search_mini_teaser'),
    );
  }

  public function results(Request $request): array {
    // Fetch Metadata reflects the browser origin even behind a TLS proxy.
    $site = $request->headers->get('Sec-Fetch-Site');
    $same_origin = $site !== NULL
      ? $site === 'same-origin'
      : $request->headers->get('Origin') === $request->getSchemeAndHttpHost();

    if (!$same_origin || $request->headers->get('HX-Request') !== 'true') {
      throw new AccessDeniedHttpException();
    }

    // Let Drupal discard anonymous sessions kept alive by the old token route.
    if ($request->hasPreviousSession()) {
      $request->getSession()->remove('mvs.search');
    }

    $query = $request->request->getString('query');
    $query = str_replace(['.', '/', '\\'], ' ', $query)
      |> trim(...)
      |> mb_strtolower(...);

    $type = TmdbSearchType::tryFrom($request->request->getString('search_type'));

    if (!$type || mb_strlen($query) > 32 || str_contains($query, "\0")) {
      throw new BadRequestHttpException();
    }

    if ($query === '') {
      return [];
    }

    $results = $this->adapter->search($query, $type, Language::content($this->languages));

    if ($results === NULL) {
      throw new ServiceUnavailableHttpException();
    }

    $items = $this->builder->build($results['results'] ?? []);
    $build = [];

    if ($items) {
      $build['items'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['teasers-list']],
        'content' => $items,
      ];
    }

    $build['total'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['total-results'],
        'data-empty-prefix' => $results['total_results'] ? NULL : $query,
      ],
      'content' => [
        '#markup' => $this->t('Total results (@count)', [
          '@count' => $results['total_results'] ?? 0,
        ], ['context' => 'Search']),
      ],
    ];

    return $build;
  }

}
