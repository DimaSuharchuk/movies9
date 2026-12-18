<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\builder\SearchMiniTeaserBuilder;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class Search implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly CsrfTokenGenerator $csrf,
    private readonly LanguageManagerInterface $languages,
    private readonly TmdbApiAdapter $adapter,
    private readonly SearchMiniTeaserBuilder $builder,
  ) {}

  public static function create(ContainerInterface $container): Search {
    return new self(
      $container->get('csrf_token'),
      $container->get('language_manager'),
      $container->get('tmdb.adapter'),
      $container->get('tmdb.builder.search_mini_teaser'),
    );
  }

  public function token(Request $request): Response {
    $this->checkOrigin($request);

    // Drupal discards anonymous sessions containing only CSRF metadata.
    $request->getSession()->set('mvs.search', TRUE);

    return new Response($this->csrf->get('mvs.search'), 200, [
      'Content-Type' => 'text/plain',
      'Cache-Control' => 'private, no-store',
    ]);
  }

  private function checkOrigin(Request $request): void {
    if (
      $request->headers->get('HX-Request') !== 'true'
      || $request->headers->get('Sec-Fetch-Site', 'same-origin') !== 'same-origin'
    ) {
      throw new AccessDeniedHttpException();
    }
  }

  public function results(Request $request): array {
    $this->checkOrigin($request);
    $token = $request->headers->get('X-CSRF-Token');

    if (!$token || !$this->csrf->validate($token, 'mvs.search')) {
      throw new AccessDeniedHttpException();
    }

    $query = $request->request->getString('query');
    $query = mb_strtolower(trim(str_replace(['.', '/', '\\'], ' ', $query)));
    $type = TmdbSearchType::tryFrom($request->request->getString('search_type'));

    if (!$type || mb_strlen($query) > 32 || str_contains($query, "\0")) {
      throw new BadRequestHttpException();
    }

    if ($query === '') {
      return [];
    }

    $language = $this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
    $results = $this->adapter->search($query, $type, Language::from($language->getId()));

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
