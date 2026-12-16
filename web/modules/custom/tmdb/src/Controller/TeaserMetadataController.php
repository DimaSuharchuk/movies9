<?php

namespace Drupal\tmdb\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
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
    private TmdbApiAdapter $adapter,
    private ImdbRating $ratings,
    private LoggerInterface $logger,
  ) {}

  public static function create(ContainerInterface $container): TeaserMetadataController {
    return new self(
      $container->get('tmdb.adapter'),
      $container->get('imdb.rating'),
      $container->get('logger.factory')->get('tmdb'),
    );
  }

  public function load(Request $request): JsonResponse {
    $teasers = $this->parseKeys($request->toArray());
    $items = $imdbIds = [];

    foreach ($teasers as $key => [$bundle, $id]) {
      try {
        $common = $this->adapter->getCommonFieldsByTmdbId($bundle, $id, Language::en);
      }
      catch (\Exception $e) {
        // A failed lookup should not discard the rest of the batch.
        $this->logger->warning('Could not load teaser @key (@error).', [
          '@key' => $key,
          '@error' => $e::class,
        ]);

        continue;
      }

      if ($common) {
        $items[$key] = ['title' => $common['title'] ?? '', 'rating' => 0];

        if (is_imdb_id($common['imdb_id'] ?? '')) {
          $imdbIds[$key] = $common['imdb_id'];
        }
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
   * @return array<string, array{NodeBundle, int}>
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

      $teasers[$key] = [NodeBundle::from($matches[1]), (int) $matches[2]];
    }

    return $teasers;
  }

}
