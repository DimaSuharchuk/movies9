<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\TimeHelper;
use Drupal\node\NodeInterface;
use Drupal\tmdb\SeriesRuntime;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class SeriesRuntimeController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'tmdb.series_runtime')]
    private SeriesRuntime $runtime,
    #[Autowire(service: 'time_helper')]
    private TimeHelper $formatter,
    private LanguageManagerInterface $languages,
  ) {}

  public function load(NodeInterface $node): Response {
    if ($node->bundle() !== NodeBundle::tv->value) {
      throw new NotFoundHttpException();
    }

    $lang = Language::content($this->languages);
    $minutes = $this->runtime->calculate((int) $node->field_tmdb_id->value, $lang);

    if ($minutes === NULL) {
      return new Response('', Response::HTTP_ACCEPTED);
    }

    if (!$minutes) {
      return new Response('', Response::HTTP_NO_CONTENT);
    }

    return new JsonResponse($this->formatter->formatTimeFromMinutes($minutes));
  }

}
