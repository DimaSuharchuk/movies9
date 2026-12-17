<?php

namespace Drupal\person\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\mvs\Constant;
use Drupal\mvs\enum\Language;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\enum\TmdbImageFormat;

final readonly class MetaTag {

  public function __construct(
    private RouteMatchInterface $routeMatch,
    private LanguageManagerInterface $languageManager,
    private ?TmdbApiAdapter $adapter,
  ) {}

  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (
      $this->routeMatch->getRouteName() !== 'person.page'
      || !$this->adapter
    ) {
      return;
    }

    $id = (int) $this->routeMatch->getParameter('tmdb_id');
    $language = $this->languageManager
      ->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
    $person = $this->adapter->getPerson(
      $id,
      Language::from($language->getId()),
    );

    if (!$person) {
      return;
    }

    mvs_attach_meta_tag($attachments, 'title', $person['name']);
    mvs_attach_meta_tag($attachments, 'type', 'profile');

    $gender = match ($person['gender'] ?? NULL) {
      Constant::GENDER_MAN => 'male',
      Constant::GENDER_WOMAN => 'female',
      default => NULL,
    };

    if ($gender) {
      mvs_attach_meta_tag($attachments, 'gender', $gender);
    }

    if (!empty($person['profile_path'])) {
      $image = Constant::TMDB_IMAGE_BASE_URL . TmdbImageFormat::w780->name . $person['profile_path'];
      mvs_attach_meta_tag($attachments, 'image', $image);
    }

    $url = Url::fromRoute('person.page', ['tmdb_id' => $id])
      ->setAbsolute()
      ->toString();
    mvs_attach_meta_tag($attachments, 'url', $url);

    if (!empty($person['biography'])) {
      mvs_attach_meta_tag($attachments, 'description', $person['biography']);
    }
  }

}
