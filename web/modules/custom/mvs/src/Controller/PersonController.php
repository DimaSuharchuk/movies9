<?php

namespace Drupal\mvs\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Url;
use Drupal\mvs\EntityHelper;
use Drupal\mvs\enum\Language;
use Drupal\person\Entity\PersonEntity;
use Drupal\tmdb\builder\PersonPageBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PersonController implements ContainerInjectionInterface {

  private ?EntityHelper $entity_helper;

  private PersonPageBuilder $builder;

  private LanguageManagerInterface $languages;

  /**
   * {@inheritDoc}
   */
  public static function create(ContainerInterface $container): PersonController {
    $instance = new static();

    $instance->entity_helper = $container->get('entity_helper');
    $instance->builder = $container->get('tmdb.person_page');
    $instance->languages = $container->get('language_manager');

    return $instance;
  }

  /**
   * Find "Person" entity by its TMDb ID, or create one if it doesn't exist,
   * and redirect to it.
   *
   * @param $tmdb_id
   *   Person TMDb ID.
   *
   * @return RedirectResponse
   */
  public function redirect($tmdb_id): RedirectResponse {
    if (
      is_numeric($tmdb_id)
      && $entity_id = $this->entity_helper->preparePerson($tmdb_id)
    ) {
      return new RedirectResponse(
        Url::fromRoute('entity.person.canonical', ['person' => $entity_id])
          ->toString()
      );
    }

    return new RedirectResponse(Url::fromRoute('<front>')->toString());
  }

  public function personTabsAjaxHandler(int $person_id, string $tab): AjaxResponse {
    $person = PersonEntity::load($person_id);
    $response = new AjaxResponse();

    if (!$person || !$person->access('view')) {
      return $response->setStatusCode(404);
    }

    $lang = Language::from($this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId());
    $response->addCommand(new ReplaceCommand(
      '#js-replaceable-block',
      $this->builder->tab($person, $tab, $lang),
    ));

    return $response;
  }

}
