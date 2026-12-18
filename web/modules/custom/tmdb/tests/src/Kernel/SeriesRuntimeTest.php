<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\SeriesRuntime;
use Drupal\tmdb\TmdbApiAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class SeriesRuntimeTest extends KernelTestBase {

  private function runtime(TmdbApiAdapter $adapter): SeriesRuntime {
    return new SeriesRuntime(
      $adapter,
      $this->container->get('cache.data'),
      $this->container->get('lock'),
      $this->container->get('datetime.time'),
    );
  }

  public function testResumeAndReuseAcrossLanguages(): void {
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $adapter->method('getCommonFieldsByTmdbId')->willReturn(['number_of_seasons' => 8]);
    $requests = [];
    $reads = [];

    $adapter->method('getSeason')->willReturnCallback(
      function (int $id, int $number, Language $lang, bool $cached = FALSE) use (&$requests, &$reads) {
        $reads[] = $number;

        if ($cached && !($number === 1 && $lang === Language::en)) {
          return NULL;
        }

        if (!$cached) {
          $requests[] = $number;
        }

        return ['episodes' => [['runtime' => 40], ['runtime' => 10]]];
      }
    );

    $runtime = $this->runtime($adapter);

    $this->assertNull($runtime->calculate(7, Language::uk));
    $this->assertSame([2, 3, 4], $requests);
    $this->assertNull($runtime->calculate(7, Language::uk));
    $this->assertSame([2, 3, 4, 5, 6, 7], $requests);
    $this->assertSame(400, $runtime->calculate(7, Language::uk));
    $this->assertSame([2, 3, 4, 5, 6, 7, 8], $requests);

    $reads = [];
    $this->assertSame(400, $runtime->calculate(7, Language::en));
    $this->assertSame([], $reads);
  }

  public function testCachedZeroAndEpisodeCountChange(): void {
    $common = ['number_of_seasons' => 1, 'number_of_episodes' => 2];
    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->method('getCommonFieldsByTmdbId')->willReturn($common);
    $adapter->expects($this->once())->method('getSeason')
      ->with(7, 1, Language::uk, TRUE)
      ->willReturn(['episodes' => [['runtime' => NULL], ['runtime' => 0]]]);

    $runtime = $this->runtime($adapter);
    $this->assertSame(0, $runtime->calculate(7, Language::uk));
    $this->assertSame(0, $runtime->calculate(7, Language::en));
    $this->assertSame(0, $runtime->cached(7, $common));

    $common['number_of_episodes']++;
    $this->assertNull($runtime->cached(7, $common));
  }

  public function testNoPartialTotalWhenSeasonFails(): void {
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $common = ['number_of_seasons' => 2];
    $adapter->method('getCommonFieldsByTmdbId')->willReturn($common);
    $adapter->method('getSeason')->willReturnCallback(
      fn(int $id, int $number) => $number === 1 ? ['episodes' => [['runtime' => 45]]] : NULL
    );

    $runtime = $this->runtime($adapter);

    $this->assertSame(0, $runtime->calculate(7, Language::uk));
    $this->assertNull($runtime->cached(7, $common));
  }

}
