<?php

namespace Drupal\tmdb\CacheableTmdbRequest;

use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\TmdbLocalStorage;
use Drupal\tmdb\TmdbLocalStorageFilePath;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tmdb\Api\Movies;
use Tmdb\Api\Tv;
use Tmdb\Client;
use Tmdb\Event\BeforeRequestEvent;
use Tmdb\Event\Listener\Request\AcceptJsonRequestListener;
use Tmdb\Event\Listener\Request\ApiTokenRequestListener;
use Tmdb\Event\Listener\Request\ContentTypeJsonRequestListener;
use Tmdb\Event\Listener\Request\UserAgentRequestListener;
use Tmdb\Event\Listener\RequestListener;
use Tmdb\Event\RequestEvent;
use Tmdb\Exception\TmdbApiException;
use Tmdb\Token\Api\ApiToken;
use const TMDB_API_KEY;

abstract class CacheableTmdbRequest {

  protected Client $connect;

  /**
   * Import fresh API data only. A cache-only miss must not block a later fetch.
   */
  public function response(TmdbLocalStorage $storage, LoggerInterface $logger, bool $only_cached = FALSE): ?array {
    $file_path = $this->getStorageFilePath();
    $data = &drupal_static(__METHOD__ . $file_path);

    if ($data !== NULL) {
      return $data;
    }

    $data = $this->load($storage, $file_path);

    if ($data === NULL) {
      if ($only_cached) {
        return NULL;
      }

      $this->connect = $this->createClient();

      try {
        $response = $this->request();
      }
      catch (TmdbApiException | ClientExceptionInterface $e) {
        if (
          $e instanceof TmdbApiException
          && $e->getCode() === TmdbApiException::STATUS_RESOURCE_NOT_FOUND
        ) {
          $data = [];

          return $data;
        }

        $logger->warning('TMDb request @request failed (@error, code @code).', [
          '@request' => static::class,
          '@error' => $e::class,
          '@code' => $e->getCode(),
        ]);

        return NULL;
      }

      if (!$response) {
        return NULL;
      }

      $data = $this->massageBeforeSave($response);

      if ($data) {
        $this->save($storage, $file_path, $data);
      }
    }

    $this->massageAfterLoad($data);

    return $data;
  }

  protected function load(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path): ?array {
    return $storage->load($path);
  }

  protected function save(TmdbLocalStorage $storage, TmdbLocalStorageFilePath $path, array $data): void {
    $storage->save($path, $data);
  }

  protected function createClient(): Client {
    $token = new ApiToken(TMDB_API_KEY);
    $ed = new EventDispatcher();
    $client = new Client([
      'api_token' => $token,
      'event_dispatcher' => [
        'adapter' => $ed,
      ],
      'http' => [
        'client' => NULL,
      ],
      'hydration' => [],
    ]);

    /**
     * Required event listeners and events to be registered with the PSR-14 Event Dispatcher.
     */
    $requestListener = new RequestListener($client->getHttpClient(), $ed);
    $ed->addListener(RequestEvent::class, $requestListener);

    $apiTokenListener = new ApiTokenRequestListener($client->getToken());
    $ed->addListener(BeforeRequestEvent::class, $apiTokenListener);

    $acceptJsonListener = new AcceptJsonRequestListener();
    $ed->addListener(BeforeRequestEvent::class, $acceptJsonListener);

    $jsonContentTypeListener = new ContentTypeJsonRequestListener();
    $ed->addListener(BeforeRequestEvent::class, $jsonContentTypeListener);

    $userAgentListener = new UserAgentRequestListener();
    $ed->addListener(BeforeRequestEvent::class, $userAgentListener);

    return $client;
  }

  /**
   * Make non-cached request to TMDb API.
   *
   * @throws TmdbApiException
   */
  abstract protected function request(): array;

  /**
   * OPTIONAL: Modify the data before sending it to the client code.
   *
   * @param array $data
   *   Data from the cache file for possible changes.
   */
  protected function massageAfterLoad(array &$data) {}

  /**
   * OPTIONAL: Prepare and clear raw data from junk to save to a file.
   *
   * @param array $data
   *   This is usually a response from TMDb API.
   *
   * @return array
   *   Filtered and prepared data.
   */
  protected function massageBeforeSave(array $data): array {
    return $data;
  }

  /**
   * Return the local storage path where the cache should be stored.
   *
   * @return TmdbLocalStorageFilePath
   */
  abstract protected function getStorageFilePath(): TmdbLocalStorageFilePath;

  /**
   * Helper method.
   * Filter a raw array of arrays by fields from $allowed_fields array.
   *
   * @param array[] $raw
   *   Raw data.
   * @param string[] $allowed_fields
   *   List of allowed fields that are associative keys in $raw.
   *
   * @return array[]
   *   Filtered data.
   */
  protected function allowedFieldsFilter(array $raw, array $allowed_fields): array {
    $purged = [];

    foreach ($raw as $i => $item) {
      foreach ($allowed_fields as $field) {
        $purged[$i][$field] = $item[$field] ?? NULL;
      }
    }

    return $purged;
  }

  /**
   * Helper method.
   *
   * @param NodeBundle $bundle
   *
   * @return \Tmdb\Api\Movies|\Tmdb\Api\Tv
   */
  protected function nodeApi(NodeBundle $bundle): Tv|Movies {
    return NodeBundle::movie === $bundle ? $this->connect->getMoviesApi() : $this->connect->getTvApi();
  }

  protected function purgeRecommendationsFields(array $data): array {
    return [
      'results' => $this->rankedIds($data['results'] ?? []),
      'total_pages' => $data['total_pages'] ?? 1,
    ];
  }

  /**
   * Preserve the TMDb rating order without storing ratings on every list.
   */
  protected function rankedIds(array $items): array {
    $ratings = [];

    foreach ($items as $item) {
      $ratings[$item['id']] = $item['vote_average'] ?? 0;
    }

    arsort($ratings, SORT_NUMERIC);

    return array_keys($ratings);
  }

}
