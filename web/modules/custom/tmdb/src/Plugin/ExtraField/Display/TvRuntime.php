<?php

namespace Drupal\tmdb\Plugin\ExtraField\Display;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Url;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\TimeHelper;
use Drupal\tmdb\Plugin\ExtraTmdbFieldDisplayBase;
use Drupal\tmdb\SeriesRuntime;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @ExtraFieldDisplay(
 *   id = "tv_runtime",
 *   label = @Translation("Extra: Tv runtime"),
 *   description = "",
 *   bundles = {"node.tv"}
 * )
 */
class TvRuntime extends ExtraTmdbFieldDisplayBase {

  private SeriesRuntime $runtime;

  private TimeHelper $formatter;

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): TvRuntime {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);

    $instance->runtime = $container->get('tmdb.series_runtime');
    $instance->formatter = $container->get('time_helper');

    return $instance;
  }

  public function build(ContentEntityInterface $entity): array {
    $id = (int) $entity->{'field_tmdb_id'}->value;
    $lang = Language::from($entity->language()->getId());
    $common = $this->adapter->getCommonFieldsByTmdbId(NodeBundle::tv, $id, $lang);

    if (empty($common['number_of_seasons'])) {
      return [];
    }

    $key = $this->runtime->cacheKey($id, $common);
    $minutes = $this->runtime->cached($key);

    if ($minutes === 0) {
      return [];
    }

    $field = [
      '#theme' => 'field_with_label',
      '#label' => $this->t('series duration', [], ['context' => 'Field label']),
      '#content' => $minutes ? $this->formatter->formatTimeFromMinutes($minutes) : [
        '#type' => 'component',
        '#component' => 'movies:inline-loader',
      ],
    ];

    if ($minutes) {
      return $field;
    }

    $url = Url::fromRoute('tmdb.series_runtime', ['node' => $entity->id()], [
      'language' => $entity->language(),
    ]);

    return [
      '#type' => 'container',
      '#attributes' => [
        'data-series-runtime' => $url->toString(),
        'data-seasons' => $common['number_of_seasons'],
      ],
      '#attached' => ['library' => ['tmdb/series_runtime']],
      'duration' => $field,
    ];
  }

}
