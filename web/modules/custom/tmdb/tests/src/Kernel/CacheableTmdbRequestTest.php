<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tmdb\CacheableTmdbRequest\CacheableTmdbRequest;
use Drupal\tmdb\TmdbLocalStorage;
use Drupal\tmdb\TmdbLocalStorageFilePath;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Tmdb\Client;
use Tmdb\Exception\UnexpectedResponseException;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class CacheableTmdbRequestTest extends KernelTestBase {

  public function testFailedRequestCanBeRetried(): void {
    $storage = $this->createMock(TmdbLocalStorage::class);
    $storage->expects($this->exactly(3))->method('load')->willReturn(NULL);
    $storage->expects($this->once())->method('save')->with(
      $this->isInstanceOf(TmdbLocalStorageFilePath::class),
      ['results' => [7]],
    );

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('warning');

    $request = new class($this->createStub(Client::class)) extends CacheableTmdbRequest {

      private int $attempts = 0;

      public function __construct(private readonly Client $client) {
      }

      protected function createClient(): Client {
        return $this->client;
      }

      protected function request(): array {
        if (++$this->attempts === 1) {
          throw new UnexpectedResponseException('Service unavailable');
        }

        return ['results' => [7]];
      }

      protected function getStorageFilePath(): TmdbLocalStorageFilePath {
        return new TmdbLocalStorageFilePath('similar', 'test_retry');
      }

    };

    $this->assertNull($request->response($storage, $logger, TRUE));
    $this->assertNull($request->response($storage, $logger));
    $this->assertSame(['results' => [7]], $request->response($storage, $logger));
    $this->assertSame(['results' => [7]], $request->response($storage, $logger, TRUE));
  }

}
