<?php

namespace Drupal\person\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\builder\PersonPageBuilder;
use Drupal\tmdb\builder\PersonTabsBuilder;
use Drupal\tmdb\TmdbApiAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final readonly class PersonController implements ContainerInjectionInterface {

  public function __construct(
    private LanguageManagerInterface $languages,
    private TmdbApiAdapter $adapter,
    private PersonPageBuilder $pages,
    private PersonTabsBuilder $tabs,
  ) {}

  public static function create(ContainerInterface $container): PersonController {
    return new self(
      $container->get('language_manager'),
      $container->get('tmdb.adapter'),
      $container->get('tmdb.person_page'),
      $container->get('tmdb.person_tabs'),
    );
  }

  public function page(int $tmdb_id): array {
    $lang = $this->language();
    $person = $this->load($tmdb_id, $lang);

    return $this->pages->build($tmdb_id, $person, $lang);
  }

  public function tab(int $tmdb_id, string $tab): array {
    $lang = $this->language();
    $source = $tab === 'gallery' ? Language::en : $lang;

    return $this->tabs->build($tab, $this->load($tmdb_id, $source), $lang);
  }

  private function language(): Language {
    $language = $this->languages->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);

    return Language::from($language->getId());
  }

  private function load(int $tmdb_id, Language $lang): array {
    $person = $this->adapter->getPerson($tmdb_id, $lang);

    if ($person === NULL) {
      throw new ServiceUnavailableHttpException(60);
    }

    if (!$person) {
      throw new NotFoundHttpException();
    }

    return $person;
  }

}
