<?php

namespace Drupal\person\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\mvs\Constant;
use Drupal\mvs\enum\Language;
use Drupal\mvs\OpenGraph;
use Drupal\tmdb\TmdbApiAdapter;
use Drupal\tmdb\TmdbImage;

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
    $lang = Language::content($this->languageManager);
    $person = $this->adapter->getPerson($id, $lang);

    if (!$person) {
      return;
    }

    OpenGraph::attach($attachments, 'title', $person['name']);
    OpenGraph::attach($attachments, 'type', 'profile');

    $gender = match ($person['gender'] ?? NULL) {
      Constant::GENDER_MAN => 'male',
      Constant::GENDER_WOMAN => 'female',
      default => NULL,
    };

    if ($gender) {
      OpenGraph::attach($attachments, 'gender', $gender);
    }

    if (!empty($person['profile_path'])) {
      $image = TmdbImage::url('w780', $person['profile_path'], TRUE);
      OpenGraph::attach($attachments, 'image', $image);
    }

    $url = Url::fromRoute('person.page', ['tmdb_id' => $id])
      ->setAbsolute()
      ->toString();
    OpenGraph::attach($attachments, 'url', $url);

    if (!empty($person['biography'])) {
      OpenGraph::attach($attachments, 'description', $person['biography']);
    }
  }

}
