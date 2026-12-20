<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\Api;
use Drupal\tmdb\enum\TmdbSearchType;
use Drupal\tmdb\Request\Search;
use Drupal\tmdb\RequestExecutor;
use Drupal\tmdb\storage\FilePath;
use Drupal\tmdb\storage\FileStorage;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\SearchStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TeaserImporter;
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
    $api = $this->createMock(SearchApi::class);
    $api->expects($this->exactly(4))->method('searchPersons')->willReturn([
      'total_pages' => 2,
      'total_results' => 21,
      'results' => [],
    ]);
    $request = $this->search('м', Language::uk);
    $storage = $this->createMock(FileStorage::class);
    $storage->expects($this->exactly(3))->method('load')->willReturn(
      ['total_pages' => 2, 'total_results' => 21, 'results' => []],
      NULL,
      NULL,
    );
    $storage->expects($this->exactly(4))->method('save')->willReturn(TRUE, TRUE, FALSE, TRUE);
    $storage->expects($this->exactly(3))->method('deletePages');

    $result = $this->execute($api, $storage, $request);
    $this->assertSame(1, $result['page']);
    $this->assertSame(2, $result['total_pages']);
    $expires = $db->select('tmdb_search_index', 's')->fields('s', ['expires'])->execute()->fetchField();
    $this->assertSame($time->getRequestTime() + 30 * 86400, (int) $expires);
    $this->assertTrue($cache->fresh('м', Language::uk, $type));
    $this->assertFalse($cache->fresh('м', Language::en, $type));
    $this->assertFalse($cache->fresh('м', Language::uk, TmdbSearchType::multi));

    $this->execute($api, $storage, $request);

    // Fresh metadata with a missing file must trigger another request.
    $this->execute($api, $storage, $request);

    // At expiration skip the file. A failed write must not renew the TTL.
    $db->update('tmdb_search_index')->fields(['expires' => $time->getRequestTime()])->execute();
    $this->execute($api, $storage, $request);
    $this->assertFalse($cache->fresh('м', Language::uk, $type));

    $this->execute($api, $storage, $request);
    $this->assertTrue($cache->fresh('м', Language::uk, $type));
    $renewed = $db->select('tmdb_search_index', 's')->fields('s', ['expires'])->execute()->fetchField();
    $this->assertSame((int) $expires, (int) $renewed);
  }

  public function testRepeatedEmptySearch(): void {
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    $storage = new FileStorage(Settings::getInstance());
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
      $request = $this->search($phrase, Language::uk);
      $result = $this->execute($api, $storage, $request);
      $this->assertSame($phrase === 'матрикс' ? 4 : 0, $result['total_results']);
      $this->assertTrue($this->cache->fresh($phrase, Language::uk, TmdbSearchType::persons));
    }
  }

  public function testStoredPages(): void {
    $private = $this->siteDirectory . '/private';
    $this->setSetting('file_private_path', $private);
    $storage = new FileStorage(Settings::getInstance());
    $first = $this->search('матриця', Language::uk)->path();
    $second = $this->search('матриця', Language::uk, 2)->path();
    $other = $this->search('матриця', Language::en, 2)->path();

    $this->assertSame('search/uk/persons/матриця_1.bin', (string) $first);
    $this->assertSame("$first.pages/2.bin", (string) $second);
    $this->assertNull($storage->load($first));
    $this->assertTrue($storage->save($first, ['page' => 1]));
    $this->assertTrue($storage->save($second, ['page' => 2]));
    $this->assertTrue($storage->save($other, ['page' => 2]));
    $this->assertSame(['page' => 2], $storage->load($second));

    $storage->deletePages($first);
    $this->assertNull($storage->load($second));
    $this->assertSame(['page' => 2], $storage->load($other));
    $this->assertSame(['page' => 1], $storage->load($first));

    file_put_contents("$private/tmdb_storage/$first", 'broken');
    $this->assertNull($storage->load($first));
    $this->assertTrue($storage->save($first, ['results' => []]));
    $this->assertSame(['results' => []], $storage->load($first));
  }

  public function testInvalidFileName(): void {
    $this->expectException(\InvalidArgumentException::class);
    new FilePath('search', '../other');
  }

  public function testSecondPage(): void {
    $api = $this->createMock(SearchApi::class);
    $api->expects($this->once())->method('searchPersons')
      ->with('matrix', ['language' => 'en', 'page' => 2, 'include_adult' => TRUE])
      ->willReturn(['total_pages' => 3, 'total_results' => 41, 'results' => []]);
    $request = $this->search('matrix', Language::en, 2);
    $storage = $this->createMock(FileStorage::class);
    $storage->expects($this->once())->method('save')
      ->with($this->callback(fn ($path) => str_ends_with((string) $path, '/2.bin')), $this->anything())
      ->willReturn(TRUE);
    $storage->expects($this->never())->method('deletePages');

    $result = $this->execute($api, $storage, $request);
    $this->assertSame(2, $result['page']);
    $this->assertSame(3, $result['total_pages']);
    $this->assertFalse($this->cache->fresh('matrix', Language::en, TmdbSearchType::persons));
  }

  private function execute(SearchApi $search, FileStorage $storage, Search $request): ?array {
    $client = $this->createStub(Client::class);
    $client->method('getSearchApi')->willReturn($search);
    $api = $this->createStub(Api::class);
    $api->method('client')->willReturn($client);

    // Each submission is a separate HTTP request.
    $executor = new RequestExecutor($api, $storage, new NullLogger(), $this->container->get('lock'));

    return $executor->execute($request);
  }

  private function search(string $phrase, Language $lang, int $page = 1): Search {
    return new Search(
      $this->importer,
      $this->cache,
      new DateHelper($this->container->get('date.formatter')),
      TmdbSearchType::persons,
      $lang,
      $phrase,
      $page,
    );
  }

}
