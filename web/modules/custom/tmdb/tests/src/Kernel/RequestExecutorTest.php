<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Lock\LockBackendInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\Request\FindByImdbId;
use Drupal\tmdb\RequestExecutor;
use Drupal\tmdb\storage\FilePath;
use Drupal\tmdb\storage\FileStorage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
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
    $storage = $this->createMock(FileStorage::class);
    $storage->expects($this->exactly(5))->method('load')->willReturn(NULL);
    $storage->expects($this->once())->method('save')->with(
      $this->isInstanceOf(FilePath::class),
      ['type' => 'movie', 'tmdb_id' => 7],
    );

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('warning');

    $find = $this->createMock(Find::class);
    $find->expects($this->exactly(2))->method('findBy')->willReturnOnConsecutiveCalls(
      $this->throwException(new UnexpectedResponseException('Service unavailable')),
      ['movie_results' => [['id' => 7]]],
    );

    $executor = new RequestExecutor($this->api($find), $storage, $logger, $this->container->get('lock'));
    $request = new FindByImdbId('tt1234567');
    $expected = ['type' => NodeBundle::movie, 'tmdb_id' => 7];

    $this->assertNull($executor->execute($request, TRUE));
    $this->assertNull($executor->execute($request));
    $this->assertSame($expected, $executor->execute($request));
    $this->assertSame($expected, $executor->execute($request, TRUE));
  }

  public function testMissingResource(): void {
    $storage = $this->createMock(FileStorage::class);
    $storage->expects($this->exactly(2))->method('load')->willReturn(NULL);
    $storage->expects($this->never())->method('save');
    $find = $this->createMock(Find::class);
    $find->expects($this->once())->method('findBy')->willReturn([]);

    $executor = new RequestExecutor($this->api($find), $storage, new NullLogger(), $this->container->get('lock'));
    $request = new FindByImdbId('tt1234567');
    $this->assertSame([], $executor->execute($request));
    $this->assertSame([], $executor->execute($request));
  }

  #[TestWith([TRUE])]
  #[TestWith([FALSE])]
  public function testConcurrentMissUsesCachedResult(bool $acquired): void {
    $storage = $this->createMock(FileStorage::class);
    $storage->expects($this->exactly(2))->method('load')->willReturn(
      NULL,
      ['type' => 'tv', 'tmdb_id' => 42],
    );

    $lock = $this->createMock(LockBackendInterface::class);
    $lock->expects($this->once())->method('acquire')->willReturn($acquired);
    $lock->expects($acquired ? $this->never() : $this->once())->method('wait');
    $lock->expects($acquired ? $this->once() : $this->never())->method('release');

    $api = $this->createMock(Api::class);
    $api->expects($this->never())->method('client');
    $executor = new RequestExecutor($api, $storage, new NullLogger(), $lock);

    $this->assertSame(
      ['type' => NodeBundle::tv, 'tmdb_id' => 42],
      $executor->execute(new FindByImdbId('tt1234567')),
    );
  }

  public function testLocalHitDoesNotCreateClient(): void {
    $storage = $this->createStub(FileStorage::class);
    $storage->method('load')->willReturn(['type' => 'tv', 'tmdb_id' => 42]);
    $api = $this->createMock(Api::class);
    $api->expects($this->never())->method('client');
    $executor = new RequestExecutor($api, $storage, new NullLogger(), $this->container->get('lock'));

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
