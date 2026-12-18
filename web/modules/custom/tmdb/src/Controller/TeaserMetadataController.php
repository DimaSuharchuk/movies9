<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\imdb\Id;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TmdbApiAdapter;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Resolves missing titles and ratings together for a small batch of teasers.
 */
final readonly class TeaserMetadataController implements ContainerInjectionInterface {

  private const int MAX_ITEMS = 8;

  public function __construct(
    private MovieTeaserStorage $movies,
    private TvTeaserStorage $tv,
    private TmdbApiAdapter $adapter,
    private ImdbRating $ratings,
    private LoggerInterface $logger,
  ) {}

  public static function create(ContainerInterface $container): TeaserMetadataController {
    return new self(
      $container->get('tmdb.movie_teaser_storage'),
      $container->get('tmdb.tv_teaser_storage'),
      $container->get('tmdb.adapter'),
      $container->get('imdb.rating'),
      $container->get('logger.factory')->get('tmdb'),
    );
  }

  public function load(Request $request): JsonResponse {
    $groups = $this->parseKeys($request->toArray());
    $items = $imdbIds = [];

    foreach ($groups as $name => $keys) {
      $bundle = NodeBundle::from($name);
      $storage = $bundle === NodeBundle::movie ? $this->movies : $this->tv;
      $teasers = $storage->loadMultiple(array_keys($keys));
      $updates = [];

      foreach ($keys as $id => $key) {
        $title = $teasers[$id]->title_en ?? NULL;
        $imdb_id = $teasers[$id]->imdb_id ?? NULL;

        if (!$title || $imdb_id === NULL) {
          try {
            $update = $this->adapter->fetchTeaser($bundle, $id, Language::en);
            $updates[] = $update;

            if (is_string($update->title_en)) {
              $title = mb_substr($update->title_en, 0, 128);
            }

            if (is_string($update->imdb_id)) {
              $imdb_id = $update->imdb_id;
            }
          }
          catch (\Exception $e) {
            $this->logger->warning('Could not load teaser @key (@error).', [
              '@key' => $key,
              '@error' => $e::class,
            ]);
          }

          if (!$title && !$imdb_id) {
            continue;
          }
        }

        $items[$key] = ['title' => $title ?? '', 'rating' => 0];

        if ($imdb_id && Id::valid($imdb_id)) {
          $imdbIds[$key] = $imdb_id;
        }
      }

      if ($updates) {
        $storage->saveMultiple(...$updates);
      }
    }

    $ratings = $this->ratings->getRatingMultiple($imdbIds);

    foreach ($imdbIds as $key => $id) {
      $items[$key]['rating'] = $ratings[$id] ?? 0;
    }

    return new JsonResponse((object) $items);
  }

  /**
   * Validate and deduplicate the batch before any file or API access.
   *
   * @return array<string, array<int, string>>
   */
  private function parseKeys(array $keys): array {
    if (!$keys || count($keys) > self::MAX_ITEMS || !array_is_list($keys)) {
      throw new BadRequestHttpException();
    }

    $teasers = [];

    foreach ($keys as $key) {
      if (
        !is_string($key)
        || !preg_match('/^(movie|tv):([1-9][0-9]{0,8})$/D', $key, $matches)
      ) {
        throw new BadRequestHttpException();
      }

      $teasers[$matches[1]][(int) $matches[2]] = $key;
    }

    return $teasers;
  }

}
