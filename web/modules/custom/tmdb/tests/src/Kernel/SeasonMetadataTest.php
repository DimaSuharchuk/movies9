<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\imdb\ImdbRating;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\node\Entity\Node;
use Drupal\tmdb\Controller\SeasonMetadataController;
use Drupal\tmdb\SeasonMetadata;
use Drupal\tmdb\TmdbApiAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class SeasonMetadataTest extends KernelTestBase {

  public function testEnglishSeasonOnUkrainianPage(): void {
    $node = $this->createStub(Node::class);
    $node->method('bundle')->willReturn('tv');
    $node->method('__get')->willReturn((object) ['value' => 1399]);

    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->once())->method('getSeason')
      ->with(1399, 8, Language::en, TRUE)
      ->willReturn(['episodes' => [['episode_number' => 1]]]);
    $adapter->method('getEpisodeImdbId')->willReturn('tt1234567');

    $ratings = $this->createStub(ImdbRating::class);
    $ratings->method('getRatingMultiple')->willReturn(['tt1234567' => 7.6]);

    $controller = new SeasonMetadataController($adapter, new SeasonMetadata($adapter, $ratings));
    $response = $controller->load('en', $node, 8, 0);
    $result = json_decode($response->getContent(), TRUE);

    $this->assertSame(7.6, $result['ratings'][1]);
    $this->assertSame(7.6, $result['ratings']['season']);
  }

  public function testMissingEpisodeRatings(): void {
    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->never())->method('getSeason');
    $adapter->expects($this->exactly(4))->method('getEpisodeImdbId')
      ->willReturn('', 'invalid', 'tt1234567', 'tt7654321');

    $ratings = $this->createMock(ImdbRating::class);
    $ratings->expects($this->once())->method('getRatingMultiple')
      ->with([5 => 'tt1234567', 8 => 'tt7654321'])
      ->willReturn(['tt1234567' => 7.5, 'tt7654321' => 8.0]);

    $episodes = array_map(static fn(int $number) => ['episode_number' => $number], [1, 3, 5, 8]);
    $metadata = new SeasonMetadata($adapter, $ratings);
    $result = $metadata->load(10, 1, Language::en, $episodes);

    $this->assertNull($result['next']);
    $this->assertSame([1 => 0, 3 => 0, 5 => 7.5, 8 => 8.0, 'season' => 7.75], $result['ratings']);
  }

  public function testColdAndWarmSeason(): void {
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $ratings = $this->createMock(ImdbRating::class);
    $metadata = new SeasonMetadata($adapter, $ratings);
    $episodes = array_map(fn($number) => ['episode_number' => $number], [1, 2, 3, 5, 6, 7, 9]);
    $files = [1 => 'tt1000001', 2 => ''];
    $requests = [];
    $english = NULL;

    $adapter->method('getSeason')->willReturnCallback(
      function (int $id, int $season, Language $lang, bool $cached) use (&$english) {
        if (!$cached) {
          $english = [
            'title' => 'One',
            'episodes' => [['episode_number' => 9, 'name' => 'Finale']],
          ];
        }

        return $english;
      }
    );

    $adapter->method('getEpisodeImdbId')->willReturnCallback(
      function (int $id, int $season, int $number, bool $cached = FALSE) use (&$files, &$requests) {
        if (!$cached) {
          $requests[] = $number;
          $files[$number] = 'tt100000' . $number;
        }

        return $files[$number] ?? NULL;
      }
    );

    $ratings->expects($this->exactly(4))->method('getRatingMultiple')
      ->willReturnCallback(fn(array $ids) => array_fill_keys($ids, 7.5));

    $cold = $metadata->load(10, 1, Language::uk, $episodes);
    $this->assertSame([], $requests);
    $this->assertSame(0, $cold['next']);
    $this->assertArrayNotHasKey('season', $cold['ratings']);

    $first = $metadata->load(10, 1, Language::uk, $episodes, 0);
    $this->assertSame([3, 5, 6, 7], $requests);
    $this->assertSame('Finale', $first['titles'][9]);
    $this->assertSame(6, $first['next']);
    $this->assertSame(7.5, $first['ratings'][3]);
    $this->assertSame(7.5, $first['ratings'][7]);
    $this->assertArrayNotHasKey(9, $first['ratings']);
    $this->assertArrayNotHasKey('season', $first['ratings']);

    $last = $metadata->load(10, 1, Language::uk, $episodes, $first['next']);
    $this->assertNull($last['next']);
    $this->assertSame(7.5, $last['ratings']['season']);
    $this->assertSame(0, $last['ratings'][2]);

    $warm = $metadata->load(10, 1, Language::uk, $episodes);
    $this->assertSame([3, 5, 6, 7, 9], $requests);
    $this->assertEquals($last['ratings'], $warm['ratings']);
    $this->assertNull($warm['next']);
  }

}
