<?php

/**
 * @file
 * Updates for the Person module.
 */

/**
 * Remove local profiles now that public routes use TMDb IDs.
 */
function person_post_update_remove_entity(): void {
  $config = \Drupal::configFactory();

  foreach ([
    'core.entity_form_display.person.person.default',
    'core.entity_view_display.person.person.default',
    'core.base_field_override.person.person.status',
    'field.field.person.person.field_avatar',
    'field.storage.person.field_avatar',
    'language.content_settings.person.person',
  ] as $name) {
    $config->getEditable($name)->delete();
  }

  $manager = \Drupal::entityDefinitionUpdateManager();

  if ($definition = $manager->getEntityType('person')) {
    $manager->uninstallEntityType($definition);
  }
}
