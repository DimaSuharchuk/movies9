<?php

namespace Drupal\Tests\mvs\Kernel;

use Drupal\Core\Database\Database;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mvs\Catalog;
use Drupal\mvs\Constant;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('mvs')]
#[RunTestsInSeparateProcesses]
final class CatalogTest extends KernelTestBase {

  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'node', 'taxonomy',
    'mvs', 'imdb', 'tmdb', 'person',
  ];

  private Catalog $catalog;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('tmdb', ['tmdb_movie_teaser', 'tmdb_tv_teaser']);

    $fields = [
      FieldStorageConfig::create([
        'entity_type' => 'node',
        'field_name' => 'field_tmdb_id',
        'type' => 'integer',
      ]),
      FieldStorageConfig::create([
        'entity_type' => 'node',
        'field_name' => 'field_genres',
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'taxonomy_term'],
        'cardinality' => -1,
      ]),
    ];

    foreach ($fields as $field) {
      $field->save();
    }

    foreach (['movie', 'tv'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();

      foreach ($fields as $field) {
        FieldConfig::create(['field_storage' => $field, 'bundle' => $type])->save();
      }
    }

    $this->catalog = $this->container->get('mvs.catalog');
  }

  private function add(int $id, string $type = 'movie', array $genres = []): Node {
    $this->container->get('database')->insert("tmdb_{$type}_teaser")
      ->fields([
        'tmdb_id' => $id,
        'title_en' => "Title $id",
        'imdb_id' => '',
        'expires' => time() + 3600,
      ])
      ->execute();

    $node = Node::create([
      'type' => $type,
      'title' => "Title $id",
      'langcode' => 'en',
      'status' => 1,
      'field_tmdb_id' => $id,
      'field_genres' => $genres,
    ]);
    $node->save();

    return $node;
  }

  public function testPagination(): void {
    $ids = [];

    foreach (range(1, 25) as $id) {
      $ids[] = (int) $this->add($id)->id();
    }

    $first = $this->catalog->batch('movie', 'en', [], []);
    $this->assertCount(24, $first['ids']);
    $this->assertTrue($first['more']);
    $this->assertTrue($first['items']['#first_batch']);

    Database::startLog('warm');
    $last = $this->catalog->batch('movie', 'en', [], $first['ids']);
    $queries = Database::getLog('warm');
    $this->assertStringNotContainsString('node_field_data', implode(' ', array_column($queries, 'query')));
    $this->assertFalse($last['more']);
    $this->assertFalse($last['items']['#first_batch']);
    $this->assertEqualsCanonicalizing($ids, [...$first['ids'], ...$last['ids']]);
    $this->assertSame([], $this->catalog->batch('movie', 'en', [], $ids)['ids']);
    $this->assertFalse($this->catalog->batch('movie', 'en', [], $last['ids'])['more']);
  }

  public function testSectionsAndInvalidation(): void {
    $this->assertSame([], $this->catalog->batch('movie', 'en', [], [])['ids']);
    $movie = $this->add(10, 'movie', [1, 2]);
    $tv = $this->add(10, 'tv', [Constant::GENRE_ID_ANIMATION]);
    $id = (int) $movie->id();
    $series = (int) $tv->id();

    $this->assertSame([$id], $this->catalog->batch('movie', 'en', [], [])['ids']);
    $this->assertSame([], $this->catalog->batch('movie', 'uk', [], [])['ids']);
    $this->assertSame([], $this->catalog->batch('tv', 'en', [], [])['ids']);
    $this->assertSame([$series], $this->catalog->batch('animation', 'en', [], [])['ids']);
    $this->assertEqualsCanonicalizing([$series, $id], $this->catalog->batch('home', 'en', [], [])['ids']);
    $this->assertSame([$id], $this->catalog->batch('movie', 'en', [1, 2], [])['ids']);
    $this->assertSame([], $this->catalog->batch('movie', 'en', [1, 3], [])['ids']);
    $this->assertSame([], $this->catalog->batch('movie', 'en', [1], [$id])['ids']);

    $movie->setUnpublished()->save();
    $this->assertSame([], $this->catalog->batch('movie', 'en', [], [])['ids']);

    $tv->delete();
    $this->assertSame([], $this->catalog->batch('home', 'en', [], [])['ids']);
  }

  public function testGrantsSkipSharedCache(): void {
    $this->add(10);
    $modules = $this->createMock(ModuleHandlerInterface::class);
    $modules->expects($this->once())->method('hasImplementations')
      ->with('node_grants')->willReturn(TRUE);
    $cache = $this->container->get('cache.data');
    $catalog = new Catalog(
      $this->container->get('database'),
      $this->container->get('entity_type.manager'),
      $cache,
      $this->container->get('tmdb.teaser_builder'),
      $modules,
    );

    $this->assertCount(1, $catalog->batch('movie', 'en', [], [])['ids']);
    $this->assertFalse($cache->get('mvs:catalog:movie:en'));
  }

}
