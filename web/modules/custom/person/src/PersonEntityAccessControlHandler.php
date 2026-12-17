<?php

namespace Drupal\person;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access controller for the Person entity.
 *
 * @see \Drupal\person\Entity\PersonEntity.
 */
final class PersonEntityAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    $permission = match ($operation) {
      'view' => $entity->isPublished()
        ? 'view published person entities'
        : 'view unpublished person entities',
      'update' => 'edit person entities',
      'delete' => 'delete person entities',
      default => NULL,
    };

    if (!$permission) {
      return AccessResult::neutral();
    }

    return AccessResult::allowedIfHasPermission($account, $permission)
      ->addCacheableDependency($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    return AccessResult::allowedIfHasPermission($account, 'add person entities');
  }

}
