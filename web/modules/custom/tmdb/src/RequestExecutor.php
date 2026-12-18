<?php

namespace Drupal\tmdb;

use Drupal\tmdb\Request\Request;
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
  ) {
  }

  public function execute(Request $request, bool $only_cached = FALSE): ?array {
    $path = $request->path();
    $key = (string) $path;

    if (isset($this->responses[$key])) {
      return $this->responses[$key];
    }

    $data = $request->load($this->storage, $path);

    if ($data === NULL) {
      if ($only_cached) {
        return NULL;
      }

      try {
        $response = $request->fetch($this->api);
      }
      catch (TmdbApiException | ClientExceptionInterface $e) {
        if (
          $e instanceof TmdbApiException
          && $e->getCode() === TmdbApiException::STATUS_RESOURCE_NOT_FOUND
        ) {
          return $this->responses[$key] = [];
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
    }

    return $this->responses[$key] = $request->expand($data);
  }

}
