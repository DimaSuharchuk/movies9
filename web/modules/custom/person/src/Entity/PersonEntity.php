<?php

namespace Drupal\person\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\content_translation\ContentTranslationHandler;
use Drupal\person\Form\PersonEntityForm;
use Drupal\person\PersonEntityAccessControlHandler;
use Drupal\person\PersonEntityListBuilder;
use Drupal\views\EntityViewsData;

#[ContentEntityType(
  id: 'person',
  label: new TranslatableMarkup('Person'),
  label_collection: new TranslatableMarkup('TMDb people'),
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => PersonEntityListBuilder::class,
    'views_data' => EntityViewsData::class,
    'translation' => ContentTranslationHandler::class,
    'form' => [
      'default' => PersonEntityForm::class,
      'add' => PersonEntityForm::class,
      'edit' => PersonEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
    'access' => PersonEntityAccessControlHandler::class,
  ],
  base_table: 'person',
  data_table: 'person_field_data',
  translatable: TRUE,
  admin_permission: 'administer person entities',
  entity_keys: [
    'id' => 'id',
    'label' => 'name',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
    'published' => 'status',
  ],
  links: [
    'canonical' => '/person/{person}',
    'add-form' => '/admin/structure/person/add',
    'edit-form' => '/admin/structure/person/{person}/edit',
    'delete-form' => '/admin/structure/person/{person}/delete',
    'collection' => '/admin/structure/person',
  ],
  field_ui_base_route: 'entity.person.collection',
)]
class PersonEntity extends ContentEntityBase implements PersonEntityInterface {

  use EntityPublishedTrait;

  public function getTmdbId(): int {
    return (int) $this->get('tmdb_id')->value;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['tmdb_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('TMDb ID'))
      ->setRequired(TRUE)
      ->setSetting('unsigned', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Full name'))
      ->setSetting('max_length', 50)
      ->setDefaultValue('')
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setRequired(TRUE)
      ->setTranslatable(TRUE);

    $fields['status']
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 99,
      ]);

    return $fields;
  }

}
