<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\TimeHelper;
use Drupal\node\NodeInterface;
use Drupal\tmdb\SeriesRuntime;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class SeriesRuntimeController implements ContainerInjectionInterface {

  public function __construct(
    private SeriesRuntime $runtime,
    private TimeHelper $formatter,
    private LanguageManagerInterface $languages,
  ) {}

  public static function create(ContainerInterface $container): SeriesRuntimeController {
    return new self(
      $container->get('tmdb.series_runtime'),
      $container->get('time_helper'),
      $container->get('language_manager'),
    );
  }

  public function load(NodeInterface $node): Response {
    if ($node->bundle() !== NodeBundle::tv->value) {
      throw new NotFoundHttpException();
    }

    $lang = Language::from($this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId());
    $minutes = $this->runtime->calculate((int) $node->{'field_tmdb_id'}->value, $lang);

    if ($minutes === NULL) {
      return new Response('', Response::HTTP_ACCEPTED);
    }

    if (!$minutes) {
      return new Response('', Response::HTTP_NO_CONTENT);
    }

    return new JsonResponse($this->formatter->formatTimeFromMinutes($minutes));
  }

}
