<?php

namespace Drupal\mvs;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManager;
use Drupal\imdb\exception\EmptyValueException;
use Drupal\imdb\exception\TmdbIdException;
use Drupal\mvs\enum\EntityBundle;
use Drupal\mvs\enum\EntityType;
use Drupal\mvs\enum\Language;
use Drupal\mvs\enum\NodeBundle;
use Drupal\mvs\enum\TermBundle;
use Drupal\node\Entity\Node;
use Drupal\person\Entity\PersonEntity;
use Drupal\taxonomy\Entity\Term;
use Drupal\tmdb\dto\MovieTeaser;
use Drupal\tmdb\dto\TvTeaser;
use function is_imdb_id;

readonly class EntityCreator {

  /**
   * EntityCreator constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManager $entity_type_manager
   * @param \Drupal\mvs\EntityFinder $finder
   */
  public function __construct(
    private EntityTypeManager $entity_type_manager,
    private EntityFinder $finder,
  ) {}

  /**
   * Save Taxonomy Term "Genre" in DB.
   *
   * @param string $name
   *   Term's title.
   * @param int $tmdb_id
   * @param array $used_in
   *   Used in node "Movie" and|or "TV".
   * @param Language $lang
   *
   * @return Term|null
   */
  public function createTermGenre(string $name, int $tmdb_id, array $used_in, Language $lang): ?Term {
    return $this->createTerm(TermBundle::genre, $lang, $name, $tmdb_id, ['field_used_in' => $used_in]);
  }

  /**
   * Save both translations in one revision, keeping English as the source.
   */
  public function createNodeMovieOrTv(
    NodeBundle $bundle,
    MovieTeaser|TvTeaser $teaser,
    array $genre_ids,
    bool $approved,
  ): ?Node {
    if ($teaser->tmdb_id < 1 || !is_imdb_id($teaser->imdb_id ?? '')) {
      return NULL;
    }

    $genres = $this->finder->findTermsGenres()
      ->byTmdbIds($genre_ids)
      ->execute();

    $storage = $this->entity_type_manager->getStorage('node');
    /** @var \Drupal\node\Entity\Node $node */
    $node = $storage->create([
      'type' => $bundle->value,
      'langcode' => Language::en->value,
      'uid' => 1,
      'title' => $teaser->title_en,
      'field_tmdb_id' => $teaser->tmdb_id,
      'field_imdb_id' => $teaser->imdb_id,
      'field_approved' => $approved,
      'field_genres' => array_values($genres),
      'field_poster' => $teaser->posterPath(Language::en),
    ]);
    $node->addTranslation(Language::uk->value, [
      'uid' => 1,
      'title' => $teaser->title_uk,
      'field_poster' => $teaser->posterPath(Language::uk),
    ]);

    try {
      $node->save();
    }
    catch (EntityStorageException) {
      return NULL;
    }

    return $node;
  }

  /**
   * Save Person content entity in DB.
   *
   * @param Language $lang
   * @param int $tmdb_id
   *   Person ID from TMDb.
   * @param string $full_name
   *   Person full name.
   * @param string|null $avatar
   *   Person avatar in TMDb API format. See TmdbImageItem.
   *
   * @return PersonEntity|null
   */
  public function createPerson(Language $lang, int $tmdb_id, string $full_name, ?string $avatar = NULL): ?PersonEntity {
    if ($tmdb_id < 1) {
      throw new TmdbIdException('TMDb ID should be greater than zero.');
    }
    if (!$full_name) {
      throw new EmptyValueException('Person full name cannot be empty.');
    }

    /** @var PersonEntity $person */
    $person = $this->createEntity(
      EntityType::person,
      $lang,
      NULL,
      [
        'tmdb_id' => $tmdb_id,
        'name' => $full_name,
      ],
      ['field_avatar' => $avatar],
      'tmdb_id',
      $tmdb_id,
    );

    return $person;
  }

  /**
   * Save Taxonomy Term in DB.
   *
   * @param TermBundle $bundle
   *   Vocabulary ID.
   * @param Language $lang
   * @param string $name
   *   Term's title.
   * @param int $tmdb_id
   *   TMDb ID field.
   * @param array $fields_data
   *   Other fields data.
   *
   * @return Term|null
   */
  private function createTerm(TermBundle $bundle, Language $lang, string $name, int $tmdb_id, array $fields_data = []): ?Term {
    if (!$name) {
      throw new EmptyValueException('Genre name cannot be empty.');
    }

    $bundle = EntityBundle::from($bundle->name);
    $fields_data += [
      'name' => $name,
    ];
    /** @var Term $term */
    $term = $this->createEntityBasedOnTmdbField(EntityType::term, $bundle, $lang, $tmdb_id, $fields_data);

    return $term;
  }

  /**
   * Find node by IMDb ID and set Approved status to TRUE.
   *
   * @param string $imdb_id
   *
   * @return bool
   */
  public function updateNodeApprovedStatus(string $imdb_id): bool {
    /** @var Node $node */
    if ($node = $this->finder->findNodes()
      ->byImdbId($imdb_id)
      ->loadEntities()
      ->execute()) {
      // Node exists and status already TRUE.
      if ($node->{'field_approved'}->value) {
        return TRUE;
      }

      $node->{'field_approved'} = TRUE;

      try {
        return $node->save();
      }
      catch (EntityStorageException) {
        return FALSE;
      }
    }

    return FALSE;
  }

  /**
   * Create abstract entity with required field "field_tmdb_id".
   *
   * @param EntityType $type
   * @param EntityBundle $bundle
   * @param Language $lang
   * @param int $tmdb_id
   *   Required TMDb ID field.
   * @param array $fields_data
   *   Other fields data.
   *
   * @return ContentEntityInterface|null
   */
  private function createEntityBasedOnTmdbField(EntityType $type, EntityBundle $bundle, Language $lang, int $tmdb_id, array $fields_data = []): ?ContentEntityInterface {
    if ($tmdb_id < 1) {
      throw new TmdbIdException('TMDb ID should be greater than zero.');
    }

    $fields_data += ['field_tmdb_id' => $tmdb_id];

    return $this->createEntity($type, $lang, $bundle, [], $fields_data, 'field_tmdb_id', $tmdb_id);
  }

  /**
   * Create abstract entity.
   * If an entity has a unique field, the entity will be found in DB and
   * returned, or returned on specific language, or add new fields translations
   * to existed entity.
   *
   * @param EntityType $type
   *   Entity type, like "node", "taxonomy_term" etc.
   * @param Language $lang
   * @param EntityBundle|null $bundle
   *   Entity bundle, taxonomy vocabulary ID or something like that.
   * @param array $properties_data
   *   Some entity properties, not fields.
   * @param array $fields_data
   *   Fields data should be saved in entity fields.
   * @param string $unique_field_name
   *   Key of entity's unique field.
   * @param string $unique_field_value
   *   Value of unique field for search of existing entity in DB.
   *
   * @return ContentEntityInterface|null
   */
  private function createEntity(
    EntityType   $type,
    Language     $lang,
    ?EntityBundle $bundle = NULL,
    array        $properties_data = [],
    array        $fields_data = [],
    string       $unique_field_name = '',
    string       $unique_field_value = '',
  ): ?ContentEntityInterface {
    $type_value = $type->value;
    $lang_value = $lang->name;
    $bundle_value = $bundle?->name;

    $storage = NULL;
    try {
      $storage = $this->entity_type_manager->getStorage($type_value);
    }
    catch (InvalidPluginDefinitionException|PluginNotFoundException) {
    }

    $bundle_key = NULL;

    if ($bundle) {
      try {
        $bundle_key = $this->entity_type_manager->getDefinition($type_value, FALSE)
          ->getKey('bundle');
      }
      catch (PluginNotFoundException) {
      }
    }

    $entities = NULL;

    if ($unique_field_name && $unique_field_value) {
      $search_properties = [
        $unique_field_name => $unique_field_value,
      ];

      if ($bundle_key) {
        $search_properties[$bundle_key] = $bundle_value;
      }

      $entities = $storage->loadByProperties($search_properties);
    }

    if ($entities) {
      /** @var ContentEntityInterface $entity */
      $entity = reset($entities);

      if ($entity->hasTranslation($lang_value)) {
        return $entity->getTranslation($lang_value);
      }
      else {
        $entity = $entity->addTranslation($lang_value);
        $entity->{'uid'} = 1;

        // Set translatable fields.
        $translatable_fields = array_keys($entity->getTranslatableFields());

        foreach ($fields_data + $properties_data as $field => $value) {
          if (in_array($field, $translatable_fields)) {
            $entity->set($field, $value);
          }
        }
      }
    }
    else {
      $create_properties = [
        'uid' => 1,
        'langcode' => $lang_value,
      ];

      if ($bundle) {
        $create_properties[$bundle_key] = $bundle_value;
      }

      $create_properties += $properties_data;

      $entity = $storage->create($create_properties);
      // Set other fields.
      foreach ($fields_data as $field => $value) {
        if (is_array($value)) {
          foreach ($value as $item) {
            $entity->$field->appendItem($item);
          }
        }
        else {
          $entity->$field = $value;
        }
      }
    }

    try {
      $entity->save();
    }
    catch (EntityStorageException) {
      return NULL;
    }

    return $entity;
  }

}
