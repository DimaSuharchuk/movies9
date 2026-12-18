<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueInterface;
use Drupal\imdb\ImdbRating;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\tmdb\Api;
use Drupal\tmdb\builder\TeaserBuilder;
use Drupal\tmdb\Controller\TeaserMetadataController;
use Drupal\tmdb\dto\MovieTeaserUpdate;
use Drupal\tmdb\dto\TvTeaserUpdate;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\Request\FullRequest;
use Drupal\tmdb\Request\MovieCollection;
use Drupal\tmdb\Request\Person;
use Drupal\tmdb\Request\Related;
use Drupal\tmdb\storage\MovieTeaserStorage;
use Drupal\tmdb\storage\TvTeaserStorage;
use Drupal\tmdb\TeaserImporter;
use Drupal\tmdb\TeaserRefresh;
use Drupal\tmdb\Teasers;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Tmdb\Api\Tv;
use Tmdb\Client;
use Tmdb\Exception\UnexpectedResponseException;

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

    $api = $this->createMock(Api::class);
    $api->expects($this->once())
      ->method('details')
      ->with(NodeBundle::movie, 2, ['language' => 'en'])
      ->willReturn(['id' => 2, 'title' => 'Missing', 'imdb_id' => NULL]);
    $teasers = new Teasers($api, $importer, $movies, $tv, new NullLogger());

    $ratings = $this->createMock(ImdbRating::class);
    $ratings->expects($this->exactly(2))
      ->method('getRatingMultiple')
      ->willReturn(['tt1234567' => 7.2, 'tt12345678' => 8.3]);

    $controller = new TeaserMetadataController($teasers, $ratings, new NullLogger());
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

  public function testDetailsAndTeaser(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $tags = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $tags);
    $tv = new TvTeaserStorage($database, $time, $tags);
    $importer = new TeaserImporter($movies, $tv);

    $shows = $this->createMock(Tv::class);
    $shows->expects($this->exactly(2))->method('getTvshow')->willReturnMap([
      [7, [
        'language' => 'uk',
        'append_to_response' => 'recommendations,similar,videos,credits,external_ids',
        'include_video_language' => 'uk,en',
      ], [
        'id' => 7,
        'name' => 'Series',
        'homepage' => '',
        'overview' => '',
        'production_companies' => [],
        'genres' => [['id' => 12]],
        'created_by' => [],
        'networks' => [],
        'number_of_episodes' => 10,
        'number_of_seasons' => 1,
        'episode_run_time' => [40, 50],
        'similar' => ['results' => [['id' => 8, 'name' => 'Other']]],
      ]],
      [7, ['language' => 'en', 'append_to_response' => 'external_ids'], ['id' => 9]],
    ]);

    $client = $this->createStub(Client::class);
    $client->method('getTvApi')->willReturn($shows);
    $api = $this->createPartialMock(Api::class, ['client']);
    $api->expects($this->exactly(2))->method('client')->willReturn($client);

    $request = new FullRequest($importer, NodeBundle::tv, 7, Language::uk);
    $data = $request->prepare($request->fetch($api));
    $this->assertSame(45.0, $data['common']['episode_run_time']);
    $this->assertSame([12], $data['common']['genres_ids']);
    $this->assertSame([8], $data['similar']['results']);
    $this->assertSame('Other', $tv->load(8)->title_uk);

    $teasers = new Teasers($api, $importer, $movies, $tv, new NullLogger());
    $this->expectException(UnexpectedResponseException::class);
    $teasers->fetch(NodeBundle::tv, 7, Language::en);
  }

  public function testCompactLists(): void {
    $database = $this->container->get('database');
    $time = $this->container->get('datetime.time');
    $invalidator = $this->createStub(CacheTagsInvalidatorInterface::class);
    $movies = new MovieTeaserStorage($database, $time, $invalidator);
    $tv = new TvTeaserStorage($database, $time, $invalidator);
    $importer = new TeaserImporter($movies, $tv);

    $similar = new Related($importer, NodeBundle::movie, 10, Language::uk, 2, TmdbLocalStorageType::similar);
    $recommendations = new Related($importer, NodeBundle::movie, 10, Language::uk, 2, TmdbLocalStorageType::recommendations);
    $this->assertSame('similar/movie/uk/10_2.bin', (string) $similar->path());
    $this->assertSame('recommendations/uk/movie/10_2.bin', (string) $recommendations->path());

    $collection = new MovieCollection($importer, 10, Language::uk);
    $result = $collection->prepare([
      'id' => 10,
      'name' => 'Collection',
      'poster_path' => NULL,
      'parts' => [
        ['id' => 1, 'title' => 'Unknown', 'release_date' => ''],
        ['id' => 2, 'title' => 'Later', 'release_date' => '2001-10-01'],
        ['id' => 3, 'title' => 'Earlier', 'release_date' => '2001-01-01'],
      ],
    ]);

    $this->assertSame([3, 2, 1], $result['movies']);
    $this->assertArrayNotHasKey('teasers', $result);

    $person = new Person($importer, 11, Language::uk);
    $credits = $person->prepare([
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
    ])['combined_credits'];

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
    $refresh = new TeaserRefresh($this->container->get('queue'), $this->container->get('keyvalue.expirable'));
    $api = $this->createMock(Api::class);
    $api->expects($this->never())->method('details');
    $teasers = new Teasers($api, new TeaserImporter($movies, $tv), $movies, $tv, new NullLogger());
    $builder = new TeaserBuilder($teasers, $ratings, $time, $refresh);

    $movies->saveMultiple(new MovieTeaserUpdate(7, title_en: 'Movie', imdb_id: 'tt1234567'));
    $tv->saveMultiple(new TvTeaserUpdate(7, title_en: 'Series', imdb_id: 'tt7654321'));

    $ratings->expects($this->once())->method('getRatingMultiple')
      ->with(['tt1234567', 'tt7654321'])
      ->willReturn(['tt1234567' => 7.5, 'tt7654321' => 8.5]);

    $cards = $builder->cards(['movie' => [7], 'tv' => [7]], Language::en);

    $this->assertSame('Movie', $cards['movie'][7]['title']);
    $this->assertSame('Series', $cards['tv'][7]['title']);
    $this->assertSame(7.5, $cards['movie'][7]['imdb_rating']);
    $this->assertSame(8.5, $cards['tv'][7]['imdb_rating']);
    $this->assertNull($cards['tv'][7]['original_title']);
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
    $ratings->expects($this->once())->method('getRatingMultiple')
      ->with(['tt1234567'])
      ->willReturn(['tt1234567' => 7.5]);

    $refresh = new TeaserRefresh($this->container->get('queue'), $this->container->get('keyvalue.expirable'));
    $api = $this->createMock(Api::class);
    $api->expects($this->never())->method('details');
    $teasers = new Teasers($api, new TeaserImporter($movies, $tv), $movies, $tv, new NullLogger());
    $builder = new TeaserBuilder($teasers, $ratings, $time, $refresh);

    $movies->saveMultiple(
      new MovieTeaserUpdate(1, title_uk: 'Фільм', title_en: 'Movie', poster_uk: 'aBc', imdb_id: 'tt1234567'),
      new MovieTeaserUpdate(2, title_uk: 'Другий'),
    );
    $database->update('tmdb_movie_teaser')
      ->fields(['expires' => $time->getRequestTime() - 1])
      ->condition('tmdb_id', 2)
      ->execute();

    [$build] = $builder->build([2, 1, 2], NodeBundle::movie, Language::uk);

    $this->assertArrayNotHasKey('keys', $build['#cache']);
    $this->assertContains('imdb:ratings', $build['#cache']['tags']);
    $this->assertContains($movies->cacheTag(1), $build['#cache']['tags']);

    $this->assertSame([2, 1, 2], array_column($build['#items'], 'tmdb_id'));
    $pending = $build['#items'][0];
    $this->assertSame(['languages'], $build['#cache']['contexts']);
    $this->assertContains('js--node-imdb-rating-placeholder', $pending['imdb_rating']['#attributes']['class']);
    $this->assertContains('js--node-original-title-placeholder', $pending['original_title']['#attributes']['class']);

    foreach (['imdb_rating', 'original_title'] as $field) {
      $this->assertSame(2, $pending[$field]['#attributes']['data-id']);
      $this->assertSame('movie', $pending[$field]['#attributes']['data-bundle']);
      $this->assertSame(['tmdb/tmdb_field_post_update'], $pending[$field]['#attached']['library']);
    }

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
