<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\Request\FindByImdbId;
use Drupal\tmdb\RequestExecutor;
use Drupal\tmdb\TmdbLocalStorage;
use Drupal\tmdb\TmdbLocalStorageFilePath;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tmdb\Api\Find;
use Tmdb\Client;
use Tmdb\Exception\UnexpectedResponseException;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class RequestExecutorTest extends KernelTestBase {

  public function testFailedRequestCanBeRetried(): void {
    $storage = $this->createMock(TmdbLocalStorage::class);
    $storage->expects($this->exactly(3))->method('load')->willReturn(NULL);
    $storage->expects($this->once())->method('save')->with(
      $this->isInstanceOf(TmdbLocalStorageFilePath::class),
      ['type' => 'movie', 'tmdb_id' => 7],
    );

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('warning');

    $find = $this->createMock(Find::class);
    $find->expects($this->exactly(2))->method('findBy')->willReturnOnConsecutiveCalls(
      $this->throwException(new UnexpectedResponseException('Service unavailable')),
      ['movie_results' => [['id' => 7]]],
    );

    $executor = new RequestExecutor($this->api($find), $storage, $logger);
    $request = new FindByImdbId('tt1234567');
    $expected = ['type' => NodeBundle::movie, 'tmdb_id' => 7];

    $this->assertNull($executor->execute($request, TRUE));
    $this->assertNull($executor->execute($request));
    $this->assertSame($expected, $executor->execute($request));
    $this->assertSame($expected, $executor->execute($request, TRUE));
  }

  public function testMissingResource(): void {
    $storage = $this->createMock(TmdbLocalStorage::class);
    $storage->expects($this->once())->method('load')->willReturn(NULL);
    $storage->expects($this->never())->method('save');
    $find = $this->createMock(Find::class);
    $find->expects($this->once())->method('findBy')->willReturn([]);

    $executor = new RequestExecutor($this->api($find), $storage, new NullLogger());
    $request = new FindByImdbId('tt1234567');
    $this->assertSame([], $executor->execute($request));
    $this->assertSame([], $executor->execute($request));
  }

  public function testLocalHitDoesNotCreateClient(): void {
    $storage = $this->createStub(TmdbLocalStorage::class);
    $storage->method('load')->willReturn(['type' => 'tv', 'tmdb_id' => 42]);
    $api = $this->createMock(Api::class);
    $api->expects($this->never())->method('client');
    $executor = new RequestExecutor($api, $storage, new NullLogger());

    $this->assertSame(
      ['type' => NodeBundle::tv, 'tmdb_id' => 42],
      $executor->execute(new FindByImdbId('tt1234567')),
    );
  }

  private function api(Find $find): Api {
    $client = $this->createStub(Client::class);
    $client->method('getFindApi')->willReturn($find);
    $api = $this->createStub(Api::class);
    $api->method('client')->willReturn($client);

    return $api;
  }

}
