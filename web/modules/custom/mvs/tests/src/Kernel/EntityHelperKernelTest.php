<?php

namespace Drupal\Tests\mvs\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\mvs\EntityHelper;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\mvs\Kernel\Stub\FakeTmdbApiAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[CoversClass('Drupal\mvs\EntityHelper')]
#[Group('mvs')]
#[RunTestsInSeparateProcesses]
class EntityHelperKernelTest extends KernelTestBase {

  protected static $modules = [
    'language',
    'node',
    'options',
    'taxonomy',
    'field',
    'user',
    'text',
    'system',
    'filter',
    'mvs',
    'tmdb',
    'person',
    'imdb',
  ];

  /**
   * @var \Drupal\mvs\EntityHelper
   */
  private EntityHelper $sut;

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('configurable_language');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('user');

    foreach (Language::cases() as $lang) {
      ConfigurableLanguage::createFromLangcode($lang->name)->save();
    }

    NodeType::create([
      'type' => 'movie',
      'name' => 'Movie',
    ])->save();

    $this->_createNodeFields();

    Vocabulary::create([
      'vid' => 'genre',
      'name' => 'Genres',
    ])->save();

    $this->_createTermFields();

    Term::create([
      'vid' => 'genre',
      'name' => 'Action',
      'field_tmdb_id' => 1,
      'field_used_in' => ['value' => 'movie'],
    ])->save();
    Term::create([
      'vid' => 'genre',
      'name' => 'Drama',
      'field_tmdb_id' => 2,
      'field_used_in' => ['value' => 'movie'],
    ])->save();

    /** @var \Drupal\mvs\EntityFinder $finder */
    $finder = $this->container->get('entity_finder');
    /** @var \Drupal\mvs\EntityCreator $creator */
    $creator = $this->container->get('entity_creator');
    $adapter = new FakeTmdbApiAdapter();

    $this->sut = new EntityHelper($finder, $adapter, $creator, $this->container->get('lock'));
  }

  /**
   * @covers \Drupal\mvs\EntityHelper::prepareNode
   */
  #[Group('positive')]
  public function testPrepareNodeCreatesNode(): void {
    $tmdb_id = 999999;
    $bundle = NodeBundle::movie;

    $nid = $this->sut->prepareNode($bundle, $tmdb_id, TRUE);
    $this->assertIsInt($nid, 'Node ID should be returned');
    $this->assertGreaterThan(0, $nid, 'Node ID should be positive');

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $storage->loadUnchanged($nid);
    $uk = $node->getTranslation('uk');

    $this->assertSame('en', $node->language()->getId());
    $this->assertSame('Fake Title', $node->label());
    $this->assertSame('Fake title UA', $uk->label());
    $this->assertFalse($node->hasField('field_poster'));
    $this->assertFalse($node->hasField('field_imdb_id'));
    $this->assertCount(2, $uk->field_genres);
    $this->assertSame($nid, $this->sut->prepareNode($bundle, $tmdb_id, TRUE));
  }

  public function testIndependentLookups(): void {
    $finder = $this->container->get('entity_finder');
    $this->assertNull($finder->randomApprovedId());
    $id = $this->sut->prepareNode(NodeBundle::movie, 999999, TRUE);

    $this->assertSame(1, $finder->countNodes(approved: TRUE));
    $this->assertSame(0, $finder->countNodes(NodeBundle::tv));
    $this->assertSame($id, $finder->randomApprovedId());
    $this->assertNull($finder->nodeId(NodeBundle::tv, 999999));
    $this->assertSame($id, $finder->nodeId(NodeBundle::movie, 999999));
    $this->assertSame(1, $finder->countNodes());
  }

  public function testTeaserMigration(): void {
    $this->installSchema('tmdb', ['tmdb_movie_teaser', 'tmdb_tv_teaser']);

    foreach (['field_imdb_id', 'field_poster'] as $field) {
      $storage = FieldStorageConfig::create([
        'field_name' => $field,
        'entity_type' => 'node',
        'type' => 'string',
      ]);
      $storage->save();

      FieldConfig::create([
        'field_storage' => $storage,
        'bundle' => 'movie',
        'translatable' => $field === 'field_poster',
      ])->save();
    }

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $nid = $this->sut->prepareNode(NodeBundle::movie, 999999, TRUE);
    $node = $storage->load($nid);
    $node->set('field_imdb_id', 'tt1234567');
    $node->set('field_poster', '/en.jpg');
    $node->getTranslation('uk')->set('field_poster', '/uk.jpg');
    $node->save();

    $db = $this->container->get('database');
    $db->insert('tmdb_movie_teaser')->fields([
      'tmdb_id' => 999999,
      'title_uk' => 'Нова назва',
      'poster_en' => 'fresh',
      'expires' => 123,
    ])->execute();
    $db->insert('tmdb_tv_teaser')->fields([
      'tmdb_id' => 999999,
      'imdb_id' => 'tt7654321',
      'expires' => 123,
    ])->execute();

    $this->container->get('module_handler')->loadInclude('tmdb', 'install');
    tmdb_update_11003();
    tmdb_update_11003();

    $movie = $this->container->get('tmdb.movie_teaser_storage')->load(999999);
    $this->assertSame('Нова назва', $movie->title_uk);
    $this->assertSame('Fake Title', $movie->title_en);
    $this->assertSame('fresh', $movie->poster_en);
    $this->assertSame('uk', $movie->poster_uk);
    $this->assertSame(123, $movie->expires);

    $lookup = $this->container->get('mvs.node_imdb_lookup');
    $this->assertSame([$nid => 'tt1234567'], $lookup->find());
    $this->assertSame([], $lookup->find(['tt7654321']));
    $this->assertSame([$nid => 'tt1234567'], $lookup->find(['tt1234567'], TRUE));
  }

  private function _createNodeFields() {
    // Approved (boolean).
    FieldStorageConfig::create([
      'field_name' => 'field_approved',
      'entity_type' => 'node',
      'type' => 'boolean',
    ])->save();

    // TMDB ID.
    FieldStorageConfig::create([
      'field_name' => 'field_tmdb_id',
      'entity_type' => 'node',
      'type' => 'integer',
      'cardinality' => 1,
    ])->save();

    // Genres — reference to taxonomy_term:genre.
    FieldStorageConfig::create([
      'field_name' => 'field_genres',
      'cardinality' => -1,
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => [
        'target_type' => 'taxonomy_term',
      ],
    ])->save();

    foreach (['field_approved', 'field_tmdb_id', 'field_genres'] as $field) {
      FieldConfig::create([
        'field_storage' => FieldStorageConfig::loadByName('node', $field),
        'bundle' => 'movie',
        'translatable' => FALSE,
      ])->save();
    }
  }

  private function _createTermFields() {
    FieldStorageConfig::create([
      'field_name' => 'field_tmdb_id',
      'entity_type' => 'taxonomy_term',
      'type' => 'integer',
      'cardinality' => 1,
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_used_in',
      'entity_type' => 'taxonomy_term',
      'type' => 'list_string',
      'settings' => [
        'allowed_values' => [
          'movie' => 'Movie',
          'tv' => 'TV',
        ],
      ],
      'cardinality' => 1,
    ])->save();

    foreach (['field_tmdb_id', 'field_used_in'] as $field) {
      FieldConfig::create([
        'field_storage' => FieldStorageConfig::loadByName('taxonomy_term', $field),
        'bundle' => 'genre',
      ])->save();
    }
  }

}
