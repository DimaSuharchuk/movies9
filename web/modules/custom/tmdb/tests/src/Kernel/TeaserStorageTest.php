<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueInterface;
use Drupal\imdb\ImdbRating;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\CacheableTmdbRequest\MovieCollection;
use Drupal\tmdb\CacheableTmdbRequest\Person;
use Drupal\tmdb\Controller\TeaserMetadataController;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TeaserRefresh;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbFieldLazyBuilder;
use Drupal\tmdb\TmdbTeaser;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class TeaserStorageTest extends KernelTestBase {

  protected function setUp(): void {
    parent::setUp();

    require_once DRUPAL_ROOT . '/modules/custom/tmdb/tmdb.install';

    $schema = $this->container->get('database')->schema();

    foreach (tmdb_schema() as $table => $definition) {
      $schema->createTable($table, $definition);
    }
  }

  public function testPartialUpdates(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);

    $invalidated = [];

    $invalidator->expects($this->exactly(2))
      ->method('invalidateTags')
      ->willReturnCallback(function (array $tags) use (&$invalidated) {
        $invalidated[] = $tags;
      });

    $movies->saveMultiple(
      new MovieTeaserUpdate(1, title_uk: str_repeat('ї', 129)),
      new MovieTeaserUpdate(1, release_year: 2001),
    );
    $tv->saveMultiple(new TvTeaserUpdate(1, start_year: 2002, end_year: 2005));

    $movies->saveMultiple(new MovieTeaserUpdate(1, title_en: 'English'));
    $tv->saveMultiple(new TvTeaserUpdate(1, end_year: NULL));

    $movie = $movies->loadMultiple([1])[1];
    $series = $tv->loadMultiple([1])[1];

    $this->assertSame(str_repeat('ї', 128), $movie->title_uk);
    $this->assertSame('English', $movie->title_en);
    $this->assertSame(2001, $movie->release_year);
    $this->assertSame(2002, $series->start_year);
    $this->assertNull($series->end_year);
    $this->assertNotSame($movies->cacheTag(1), $tv->cacheTag(1));
    $this->assertSame([[$movies->cacheTag(1)], [$tv->cacheTag(1)]], $invalidated);
  }

  public function testUnchangedTeasers(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $now = $time->getRequestTime();

    $invalidator->expects($this->never())->method('invalidateTags');

    $database->insert('tmdb_movie_teaser')
      ->fields(['tmdb_id', 'release_year', 'expires'])
      ->values([1, 2001, $now])
      ->values([2, 2002, $now + 1])
      ->execute();

    $movies->saveMultiple(
      new MovieTeaserUpdate(1, release_year: 2001),
      new MovieTeaserUpdate(2, release_year: 2002),
    );

    $rows = $movies->loadMultiple([1, 2, 3]);

    $this->assertSame($now + 100 * 86400, $rows[1]->expires);
    $this->assertSame($now + 1, $rows[2]->expires);
    $this->assertArrayNotHasKey(3, $rows);
  }

  public function testImportAndMetadata(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);
    $importer = new TeaserImporter($movies, $tv);

    $importer->import(Language::en, NULL, [
      [
        'media_type' => 'movie',
        'id' => 1,
        'title' => 'Movie',
        'release_date' => '1939-04-22',
        'poster_path' => '/AbC123.jpg',
        'imdb_id' => 'tt1234567',
      ],
      [
        'media_type' => 'tv',
        'id' => 1,
        'name' => 'Series',
        'first_air_date' => '2001-01-02',
        'last_air_date' => '2005-02-01',
        'in_production' => FALSE,
        'external_ids' => ['imdb_id' => 'tt12345678'],
      ],
      ['media_type' => 'person', 'id' => 2, 'name' => 'Person'],
    ]);
    $importer->import(Language::uk, NodeBundle::tv, [
      ['id' => 1, 'name' => 'Серіал'],
    ]);

    $movie = $movies->loadMultiple([1])[1];
    $series = $tv->loadMultiple([1])[1];

    $this->assertSame('AbC123', $movie->poster_en);
    $this->assertSame(1939, $movie->release_year);
    $this->assertSame('Серіал', $series->title_uk);
    $this->assertSame(2005, $series->end_year);
    $this->assertSame([], $tv->loadMultiple([2]));

    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->once())
      ->method('fetchTeaser')
      ->with(NodeBundle::movie, 2, Language::en)
      ->willReturn(new MovieTeaserUpdate(2, title_en: 'Missing', imdb_id: ''));

    $ratings = $this->createMock(ImdbRating::class);
    $ratings->expects($this->exactly(2))
      ->method('getRatingMultiple')
      ->willReturn(['tt1234567' => 7.2, 'tt12345678' => 8.3]);

    $controller = new TeaserMetadataController($movies, $tv, $adapter, $ratings, new NullLogger());
    $request = Request::create('/', 'POST', content: '["movie:1","tv:1","movie:2","movie:2"]');
    $response = $controller->load($request);
    $items = json_decode($response->getContent(), TRUE);

    $this->assertSame($response->getContent(), $controller->load($request)->getContent());
    $this->assertSame('', $movies->load(2)->imdb_id);
    $this->assertCount(3, $items);
    $this->assertSame(['title' => 'Movie', 'rating' => 7.2], $items['movie:1']);
    $this->assertSame(['title' => 'Series', 'rating' => 8.3], $items['tv:1']);
    $this->assertSame(['title' => 'Missing', 'rating' => 0], $items['movie:2']);
  }

  public function testCompactLists(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);
    $importer = new TeaserImporter($movies, $tv);

    $collection = new class($importer, 10, Language::uk) extends MovieCollection {

      public function prepare(array $parts): array {
        return $this->massageBeforeSave([
          'id' => 10,
          'name' => 'Collection',
          'poster_path' => NULL,
          'parts' => $parts,
        ]);
      }

    };

    $result = $collection->prepare([
      ['id' => 1, 'title' => 'Unknown', 'release_date' => ''],
      ['id' => 2, 'title' => 'Later', 'release_date' => '2001-10-01'],
      ['id' => 3, 'title' => 'Earlier', 'release_date' => '2001-01-01'],
    ]);

    $this->assertSame([3, 2, 1], $result['movies']);
    $this->assertArrayNotHasKey('teasers', $result);

    $person = new class($importer, 11, Language::uk) extends Person {

      public function prepare(): array {
        return $this->massageBeforeSave([
          'id' => 11,
          'name' => 'Person',
          'profile_path' => NULL,
          'biography' => '',
          'also_known_as' => [],
          'birthday' => NULL,
          'deathday' => NULL,
          'gender' => 0,
          'place_of_birth' => NULL,
          'known_for_department' => 'Acting',
          'images' => ['profiles' => []],
          'movie_credits' => [
            'cast' => [
              ['id' => 1, 'title' => 'Movie', 'vote_average' => 5],
              ['id' => 2, 'title' => 'Later', 'vote_average' => 7],
              ['id' => 1, 'title' => 'Movie', 'vote_average' => 5],
            ],
            'crew' => [],
          ],
          'tv_credits' => [
            'cast' => [['id' => 1, 'name' => 'Series']],
            'crew' => [],
          ],
        ]);
      }

    };

    $credits = $person->prepare()['combined_credits'];

    $this->assertSame(['movie' => [2, 1], 'tv' => [1]], $credits['cast']);
    $this->assertSame([], $credits['crew']);
    $this->assertSame('Movie', $movies->loadMultiple([1])[1]->title_uk);
    $this->assertSame('Series', $tv->loadMultiple([1])[1]->title_uk);
  }

  public function testMixedCatalogCards(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);
    $ratings = $this->createMock(ImdbRating::class);
    $adapter = $this->createStub(TmdbApiAdapter::class);
    $refresh = new TeaserRefresh($this->container->get('queue'), $this->container->get('keyvalue.expirable'));
    $builder = new TmdbTeaser($movies, $tv, $ratings, $time, $refresh, new TmdbFieldLazyBuilder($adapter, $ratings));

    $movies->saveMultiple(new MovieTeaserUpdate(7, title_en: 'Movie', imdb_id: 'tt1234567'));
    $tv->saveMultiple(new TvTeaserUpdate(7, title_en: 'Series', imdb_id: 'tt7654321'));

    $ratings->expects($this->once())->method('preload')->with(['tt1234567', 'tt7654321']);
    $ratings->expects($this->exactly(2))->method('getRating')->willReturn(7.5);

    $cards = $builder->cards(['movie' => [7], 'tv' => [7]], Language::en);

    $this->assertSame('Movie', $cards['movie'][7]['item']['title']);
    $this->assertSame('Series', $cards['tv'][7]['item']['title']);
    $this->assertSame($movies->cacheTag(7), $cards['movie'][7]['tag']);
    $this->assertSame($tv->cacheTag(7), $cards['tv'][7]['tag']);
  }

  public function testRetryAfterFailedEnqueue(): void {
    $queue = $this->createMock(QueueInterface::class);
    $queue->expects($this->exactly(2))->method('createItem')
      ->with(['movie', 42, 'uk'])
      ->willReturn(FALSE, 1);
    $queues = $this->createStub(QueueFactory::class);
    $queues->method('get')->willReturn($queue);
    $refresh = new TeaserRefresh($queues, $this->container->get('keyvalue.expirable'));

    // Retry the failed insert, then suppress duplicates after success.
    $refresh->schedule(NodeBundle::movie, 42, Language::uk);
    $refresh->schedule(NodeBundle::movie, 42, Language::uk);
    $refresh->schedule(NodeBundle::movie, 42, Language::uk);
  }

  public function testRenderList(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);
    $ratings = $this->createMock(ImdbRating::class);
    $ratings->expects($this->once())->method('preload')->with(['tt1234567']);
    $ratings->expects($this->once())->method('getRating')->willReturn(7.5);

    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->never())->method('getCommonFieldsByTmdbId');
    $adapter->expects($this->never())->method('getImdbId');
    $refresh = new TeaserRefresh($this->container->get('queue'), $this->container->get('keyvalue.expirable'));
    $builder = new TmdbTeaser($movies, $tv, $ratings, $time, $refresh, new TmdbFieldLazyBuilder($adapter, $ratings));

    $movies->saveMultiple(
      new MovieTeaserUpdate(1, title_uk: 'Фільм', title_en: 'Movie', poster_uk: 'aBc', imdb_id: 'tt1234567'),
      new MovieTeaserUpdate(2, title_uk: 'Другий'),
    );
    $database->update('tmdb_movie_teaser')
      ->fields(['expires' => $time->getRequestTime() - 1])
      ->condition('tmdb_id', 2)
      ->execute();

    [$build] = $builder->buildTmdbTeasers([2, 1], NodeBundle::movie, Language::uk);

    $this->assertArrayNotHasKey('keys', $build['#cache']);
    $this->assertContains('imdb:ratings', $build['#cache']['tags']);
    $this->assertContains($movies->cacheTag(1), $build['#cache']['tags']);

    $this->assertSame([2, 1], array_column($build['#items'], 'tmdb_id'));
    $this->assertSame('Другий', $build['#items'][0]['title']);
    $this->assertSame('/aBc.jpg', $build['#items'][1]['poster']);
    $this->assertSame(7.5, $build['#items'][1]['imdb_rating']);
    $this->assertContains($movies->cacheTag(2), $build['#cache']['tags']);
    $this->assertSame(300, $build['#cache']['max-age']);

    $refresh->schedule(NodeBundle::movie, 2, Language::uk);
    $queue = $this->container->get('queue')->get(TeaserRefresh::QUEUE);
    $this->assertSame(1, $queue->numberOfItems());

    $refresh->schedule(NodeBundle::movie, 2, Language::en);
    $this->assertSame(2, $queue->numberOfItems());
  }

}
