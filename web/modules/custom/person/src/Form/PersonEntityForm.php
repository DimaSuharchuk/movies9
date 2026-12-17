<?php

namespace Drupal\person\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

final class PersonEntityForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $status = parent::save($form, $form_state);
    $arguments = ['%label' => $this->entity->label()];
    $message = $status === SAVED_NEW
      ? $this->t('Created the %label Person.', $arguments)
      : $this->t('Saved the %label Person.', $arguments);

    $this->messenger()->addStatus($message);
    $form_state->setRedirectUrl($this->entity->toUrl());

    return $status;
  }

}
