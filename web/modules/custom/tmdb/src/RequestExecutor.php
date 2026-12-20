<?php

namespace Drupal\tmdb;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\tmdb\Request\Request;
use Drupal\tmdb\storage\FilePath;
use Drupal\tmdb\storage\FileStorage;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Tmdb\Exception\TmdbApiException;

final class RequestExecutor {

  private array $responses = [];

  public function __construct(
    private readonly Api $api,
    private readonly FileStorage $storage,
    private readonly LoggerInterface $logger,
    private readonly LockBackendInterface $lock,
  ) {
  }

  public function execute(Request $request, bool $only_cached = FALSE): ?array {
    $path = $request->path();
    $key = (string) $path;

    if (isset($this->responses[$key])) {
      return $this->responses[$key];
    }

    $data = $request->load($this->storage, $path);

    if ($data === NULL && !$only_cached) {
      $data = $this->loadOrFetch($request, $path);
    }

    if ($data === NULL) {
      return NULL;
    }

    return $this->responses[$key] = $data ? $request->expand($data) : [];
  }

  private function loadOrFetch(Request $request, FilePath $path): ?array {
    $key = 'tmdb.request.' . hash('sha256', (string) $path);

    if (!$this->lock->acquire($key)) {
      $this->lock->wait($key, 10);

      return $request->load($this->storage, $path);
    }

    try {
      // Another worker may have filled the cache before we acquired the lock.
      return $request->load($this->storage, $path) ?? $this->fetch($request, $path);
    }
    finally {
      $this->lock->release($key);
    }
  }

  private function fetch(Request $request, FilePath $path): ?array {
    try {
      $response = $request->fetch($this->api);
    }
    catch (TmdbApiException | ClientExceptionInterface $e) {
      if (
        $e instanceof TmdbApiException
        && $e->getCode() === TmdbApiException::STATUS_RESOURCE_NOT_FOUND
      ) {
        return [];
      }

      $this->logger->warning('TMDb request @request failed (@error, code @code).', [
        '@request' => $request::class,
        '@error' => $e::class,
        '@code' => $e->getCode(),
      ]);

      return NULL;
    }

    if (!$response) {
      return NULL;
    }

    $data = $request->prepare($response);

    if ($data) {
      $request->save($this->storage, $path, $data);
    }

    return $data;
  }

}
