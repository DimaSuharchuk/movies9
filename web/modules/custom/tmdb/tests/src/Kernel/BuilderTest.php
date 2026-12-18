<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Language\Language as DrupalLanguage;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\tmdb\enum\TmdbLocalStorageType;
use Drupal\tmdb\TmdbApiAdapter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('tmdb')]
#[RunTestsInSeparateProcesses]
final class BuilderTest extends KernelTestBase {

  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy',
    'mvs', 'imdb', 'person', 'tmdb',
  ];

  public function testMixedSearchResults(): void {
    $builder = $this->container->get('tmdb.builder.search_mini_teaser');
    $media = ['label' => 'Example', 'poster' => NULL, 'year' => 2020];
    $items = $builder->build([
      ['id' => 1, 'type' => 'tv'] + $media,
      ['id' => 2, 'type' => 'person', 'name' => 'Actor'],
      ['id' => 3, 'type' => 'movie'] + $media,
    ]);

    $this->assertSame([1, 2, 3], array_column($items, '#tmdb_id'));
    $this->assertSame(['tv', 'movie'], array_column($items, '#bundle'));
    $this->assertSame('person_mini_teaser', $items[1]['#theme']);
    $this->assertSame('Actor', $items[1]['#name']);
    $this->assertSame('', $items[1]['#department']);
  }

  public function testGuestStars(): void {
    $credits = $this->container->get('tmdb.credits');
    $this->assertSame([], $credits->people([['id' => 0]]));

    $list = $credits->people([
      ['id' => NULL],
      ['id' => 42, 'name' => 'Actor', 'character' => 'Guest'],
    ], use_container: FALSE);

    $this->assertTrue($list['#has_missing_photos']);
    $this->assertFalse($list['#use_container']);
    $this->assertCount(1, $list['#items']);
    $this->assertSame(42, $list['#items'][0]['#tmdb_id']);
    $this->assertSame('Guest', $list['#items'][0]['#role']);
    $this->assertFalse($list['#items'][0]['#photo']);

    $portrait = ['id' => 43, 'name' => 'Actor', 'profile_path' => '/photo.jpg'];
    $this->assertFalse($credits->people([$portrait])['#has_missing_photos']);
    $this->assertTrue($credits->people([['id' => 42, 'name' => 'Guest'], $portrait])['#has_missing_photos']);
  }

  public function testOptionalMovieProperties(): void {
    $builder = $this->container->get('tmdb.media_properties');
    $movie = $this->createStub(NodeInterface::class);
    $movie->method('bundle')->willReturn('movie');

    $fields = $builder->build($movie, [
      'site' => 'missing scheme',
      'production_companies' => [
        ['name' => 'Unknown'],
        ['name' => 'Studio', 'logo_path' => '/studio.png'],
      ],
    ], NULL, 0.0);
    $this->assertSame(['production-companies'], array_keys($fields));
    $this->assertCount(1, $fields['production-companies']->value);
    $this->assertSame('Studio', $fields['production-companies']->value[0]['#alt']);

    $fields = $builder->build($movie, ['site' => 'https://example.com/movie'], NULL, 0.0);
    $this->assertSame('example.com', $fields['site']->value['#title']);
  }

  public function testSeasonAndTabRequests(): void {
    $series = $this->createStub(NodeInterface::class);
    $series->method('id')->willReturn(42);
    $series->method('bundle')->willReturn('tv');
    $series->method('language')->willReturn(new DrupalLanguage(['id' => 'en']));
    $tabs = $this->container->get('tmdb.media_tabs');

    $initial = $tabs->initial($series, [], Language::en);
    $links = $tabs->links($series, ['cast' => [['id' => 1]]]);
    $cast = $links['cast']['#attributes'];
    $this->assertStringStartsWith('revealed', $initial['#attributes']['data-hx-trigger']);
    $this->assertSame('.field-tabs:drop', $initial['#attributes']['data-hx-sync']);
    $this->assertSame('.field-tabs:replace', $cast['data-hx-sync']);
    $this->assertSame('#js-replaceable-block', $cast['data-hx-target']);
    $this->assertSame($links['seasons']['#attributes']['data-hx-get'], $initial['#attributes']['data-hx-get']);
  }

  public function testSuggestionsPager(): void {
    $teasers = $this->container->get('tmdb.teaser_builder');
    $data = ['results' => [], 'total_pages' => 3];

    foreach (TmdbLocalStorageType::cases() as $type) {
      $page = $teasers->suggestions($type, 42, NodeBundle::movie, Language::en, $data, 2);
      $button = $page['#more_button'];
      $this->assertSame("mvs.$type->value", $button['#url']->getRouteName());
      $this->assertSame(['nid' => 42, 'page' => 3], $button['#url']->getRouteParameters());
      $this->assertSame('closest .more-button-wrapper', $button['#attributes']['data-hx-target']);
      $this->assertSame('.field-tabs:drop', $button['#attributes']['data-hx-sync']);

      $last = $teasers->suggestions($type, 42, NodeBundle::movie, Language::en, $data, 3);
      $this->assertArrayNotHasKey('#more_button', $last);
    }
  }

  public function testMovieAfterUnavailableDetails(): void {
    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->exactly(2))->method('getFullInfoByTmdbId')
      ->willReturn([], ['common' => ['overview' => 'Recovered'], 'videos' => []]);
    $this->container->set('tmdb.adapter', $adapter);

    $movie = $this->createStub(Node::class);
    $movie->method('id')->willReturn(42);
    $movie->method('bundle')->willReturn('movie');
    $movie->method('language')->willReturn(new DrupalLanguage(['id' => 'en']));
    $movie->method('label')->willReturn('Movie');
    $movie->method('getUntranslated')->willReturnSelf();
    $genres = $this->createStub(EntityReferenceFieldItemListInterface::class);
    $genres->method('referencedEntities')->willReturn([]);
    $movie->method('__get')->willReturnMap([
      ['field_genres', $genres],
      ['field_tmdb_id', (object) ['value' => 603]],
      ['field_approved', (object) ['value' => TRUE]],
    ]);

    $builder = $this->container->get('tmdb.media_page');
    $failed = [];
    $builder->build($failed, $movie, FALSE);
    $this->assertSame(0, $failed['#cache']['max-age']);

    $page = [];
    $builder->build($page, $movie, FALSE);
    $this->assertSame(Cache::PERMANENT, $page['#cache']['max-age']);
    $this->assertSame('Recovered', $page['#media']['overview']);
    $message = $page['initial_tab']['content']['#content'];
    $this->assertContains('container', $message['#attributes']['class']);
  }

  public function testMovieHasNoSeasons(): void {
    $adapter = $this->createMock(TmdbApiAdapter::class);
    $adapter->expects($this->never())->method('getFullInfoByTmdbId');
    $this->container->set('tmdb.adapter', $adapter);
    $movie = $this->createStub(NodeInterface::class);
    $movie->method('bundle')->willReturn('movie');

    $this->expectException(NotFoundHttpException::class);
    $this->container->get('tmdb.media_tabs')->build($movie, 'seasons', Language::uk);
  }

}
