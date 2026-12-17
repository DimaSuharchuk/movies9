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

#[CoversClass('Drupal\mvs\EntityHelper')]
#[Group('mvs')]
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
    $this->assertSame('/en.jpg', $node->field_poster->value);
    $this->assertSame('/uk.jpg', $uk->field_poster->value);
    $this->assertSame('tt1234567', $uk->field_imdb_id->value);
    $this->assertCount(2, $uk->field_genres);
    $this->assertSame($nid, $this->sut->prepareNode($bundle, $tmdb_id, TRUE));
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

    // IMDb ID.
    FieldStorageConfig::create([
      'field_name' => 'field_imdb_id',
      'entity_type' => 'node',
      'type' => 'string',
    ])->save();

    // Poster (string, якщо це кастомний field type — потрібно буде окремо реєструвати тип).
    FieldStorageConfig::create([
      'field_name' => 'field_poster',
      'entity_type' => 'node',
      'type' => 'string',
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

    foreach (['field_approved', 'field_tmdb_id', 'field_imdb_id', 'field_poster', 'field_genres'] as $field) {
      FieldConfig::create([
        'field_storage' => FieldStorageConfig::loadByName('node', $field),
        'bundle' => 'movie',
        'translatable' => $field === 'field_poster',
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
