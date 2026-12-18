<?php

namespace Drupal\Tests\tmdb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\enum\Language;
use Drupal\node\NodeInterface;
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

    $this->assertFalse($list['#use_container']);
    $this->assertCount(1, $list['#items']);
    $this->assertSame(42, $list['#items'][0]['#tmdb_id']);
    $this->assertSame('Guest', $list['#items'][0]['#role']);
    $this->assertFalse($list['#items'][0]['#photo']);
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
