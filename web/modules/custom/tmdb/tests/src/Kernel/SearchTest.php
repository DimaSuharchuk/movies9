<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\CacheableTmdbRequest\Search;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\SearchStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TmdbLocalStorage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;
use Tmdb\Api\Search as SearchApi;
use Tmdb\Client;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class SearchTest extends KernelTestBase {

  private SearchStorage $cache;
  private TeaserImporter $importer;

  protected function setUp(): void {
    parent::setUp();

    require_once DRUPAL_ROOT . '/modules/custom/tmdb/tmdb.install';

    $db = $this->container->get('database');
    $db->schema()->createTable('tmdb_search_index', tmdb_schema()['tmdb_search_index']);
    $time = $this->container->get('datetime.time');
    $tags = $this->container->get('cache_tags.invalidator');
    $this->cache = new SearchStorage($db, $time);
    $this->importer = new TeaserImporter(
      new MovieTeaserStorage($db, $time, $tags),
      new TvTeaserStorage($db, $time, $tags),
    );
  }

  public function testSearchCache(): void {
    $db = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $cache = $this->cache;
    $type = TmdbSearchType::persons;
    $request = new class(
      $this->importer,
      $cache,
      new DateHelper($this->container->get('date.formatter')),
      $type,
      Language::uk,
      'м',
    ) extends Search {

      public int $calls = 0;
      public Client $client;

      protected function createClient(): Client {
        return $this->client;
      }

      protected function request(): array {
        $this->calls++;

        return [
          'total_pages' => 2,
          'total_results' => 21,
          'results' => [],
        ];
      }

    };
    $request->client = $this->createStub(Client::class);
    $logger = new NullLogger();
    $storage = $this->createMock(TmdbLocalStorage::class);
    $storage->expects($this->exactly(2))->method('load')->willReturn(
      ['total_pages' => 2, 'total_results' => 21, 'results' => []],
      NULL,
    );
    $storage->expects($this->exactly(4))->method('save')->willReturn(TRUE, TRUE, FALSE, TRUE);
    $storage->expects($this->exactly(3))->method('deletePages');

    $result = $request->response($storage, $logger);
    $this->assertSame(1, $result['page']);
    $this->assertSame(2, $result['total_pages']);
    $this->assertSame(1, $request->calls);
    $expires = $db->select('tmdb_search_index', 's')->fields('s', ['expires'])->execute()->fetchField();
    $this->assertSame($time->getRequestTime() + 30 * 86400, (int) $expires);
    $this->assertTrue($cache->fresh('м', Language::uk, $type));
    $this->assertFalse($cache->fresh('м', Language::en, $type));
    $this->assertFalse($cache->fresh('м', Language::uk, TmdbSearchType::multi));

    drupal_static_reset();
    $request->response($storage, $logger);
    $this->assertSame(1, $request->calls);

    // Fresh metadata with a missing file must trigger another request.
    drupal_static_reset();
    $request->response($storage, $logger);
    $this->assertSame(2, $request->calls);

    // At expiration skip the file. A failed write must not renew the TTL.
    $db->update('tmdb_search_index')->fields(['expires' => $time->getRequestTime()])->execute();
    drupal_static_reset();
    $request->response($storage, $logger);
    $this->assertSame(3, $request->calls);
    $this->assertFalse($cache->fresh('м', Language::uk, $type));

    drupal_static_reset();
    $request->response($storage, $logger);
    $this->assertSame(4, $request->calls);
    $this->assertTrue($cache->fresh('м', Language::uk, $type));
    $renewed = $db->select('tmdb_search_index', 's')->fields('s', ['expires'])->execute()->fetchField();
    $this->assertSame((int) $expires, (int) $renewed);
  }

  public function testRepeatedEmptySearch(): void {
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    $storage = new TmdbLocalStorage(Settings::getInstance());
    $api = $this->createMock(SearchApi::class);
    $api->expects($this->exactly(2))->method('searchPersons')->willReturnMap([
      ['матрикс', ['language' => 'uk', 'page' => 1, 'include_adult' => TRUE], [
        'total_pages' => 1,
        'total_results' => 4,
        'results' => [['id' => 1, 'name' => 'Матрикс']],
      ]],
      ['матриксп', ['language' => 'uk', 'page' => 1, 'include_adult' => TRUE], [
        'total_pages' => 0,
        'total_results' => 0,
        'results' => [],
      ]],
    ]);

    // Simulate separate requests after deleting and retyping the last letter.
    foreach (['матрикс', 'матриксп', 'матрикс', 'матриксп'] as $phrase) {
      drupal_static_reset();
      $request = $this->search($api, $phrase, Language::uk);
      $result = $request->response($storage, new NullLogger());
      $this->assertSame($phrase === 'матрикс' ? 4 : 0, $result['total_results']);
      $this->assertTrue($this->cache->fresh($phrase, Language::uk, TmdbSearchType::persons));
    }
  }

  public function testSecondPage(): void {
    $api = $this->createMock(SearchApi::class);
    $api->expects($this->once())->method('searchPersons')
      ->with('matrix', ['language' => 'en', 'page' => 2, 'include_adult' => TRUE])
      ->willReturn(['total_pages' => 3, 'total_results' => 41, 'results' => []]);
    $request = $this->search($api, 'matrix', Language::en, 2);
    $storage = $this->createMock(TmdbLocalStorage::class);
    $storage->expects($this->once())->method('save')
      ->with($this->callback(fn ($path) => str_ends_with((string) $path, '/2.bin')), $this->anything())
      ->willReturn(TRUE);
    $storage->expects($this->never())->method('deletePages');

    $result = $request->response($storage, new NullLogger());
    $this->assertSame(2, $result['page']);
    $this->assertSame(3, $result['total_pages']);
    $this->assertFalse($this->cache->fresh('matrix', Language::en, TmdbSearchType::persons));
  }

  private function search(SearchApi $api, string $phrase, Language $lang, int $page = 1): Search {
    $request = new class(
      $this->importer,
      $this->cache,
      new DateHelper($this->container->get('date.formatter')),
      TmdbSearchType::persons,
      $lang,
      $phrase,
      $page,
    ) extends Search {

      public Client $client;

      protected function createClient(): Client {
        return $this->client;
      }

    };
    $request->client = $this->createStub(Client::class);
    $request->client->method('getSearchApi')->willReturn($api);

    return $request;
  }

}
