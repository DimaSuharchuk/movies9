<?php

namespace Drupal\tmdb\builder;

use DateTimeImmutable;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\person\Avatar;
use Drupal\person\Entity\PersonEntity;
use Drupal\tmdb\dto\MediaProperty;
use Drupal\tmdb\enum\TmdbImageFormat;
use Drupal\tmdb\TmdbApiAdapter;

final class PersonPageBuilder {

  use StringTranslationTrait;

  public function __construct(
    private readonly TmdbApiAdapter $adapter,
    private readonly PersonTabsBuilder $tabs,
    private readonly DateHelper $dates,
    private readonly Avatar $avatar,
  ) {}

  public function build(array &$build, PersonEntity $person): void {
    $id = (int) $person->tmdb_id->value;
    $lang = Language::from($person->language()->getId());
    $local = $this->adapter->getPerson($id, $lang) ?? [];
    $english = $lang === Language::en ? $local : ($this->adapter->getPerson($id, Language::en) ?? []);

    $original = NULL;

    if ($lang !== Language::en && $person->hasTranslation('en')) {
      $original = $person->getTranslation('en')->label();
    }

    $build['#profile'] = [
      'title' => $person->label(),
      'original' => $original,
      'biography' => $local['biography'] ?? NULL,
      'properties' => $this->properties($english),
    ];
    $build['tabs'] = $this->tabs->links($person->id(), !empty($english['images']));
    $build['initial_tab'] = $this->tabs->build('filmography', $local, $lang);

    if (!isset($build['field_avatar'][0]) && $english) {
      $build['field_avatar'] = [
        '#theme' => 'field',
        '#view_mode' => 'full',
        '#field_name' => 'field_avatar',
        '#field_type' => 'tmdb_image',
        '#entity_type' => 'person',
        '#bundle' => 'person',
        '#title' => 'Avatar',
        '#label_display' => 'hidden',
        '#is_multiple' => FALSE,
        0 => $this->avatar->build($english, TmdbImageFormat::w400),
      ];
    }
  }

  public function tab(PersonEntity $person, string $tab, Language $lang): array {
    $source = $tab === 'gallery' ? Language::en : $lang;
    $data = $this->adapter->getPerson($person->tmdb_id->value, $source) ?? [];

    return $this->tabs->build($tab, $data, $lang);
  }

  private function properties(array $data): array {
    $fields = [];
    $birthday = $data['birthday'] ?? NULL;
    $deathday = $data['deathday'] ?? NULL;
    $age = '';

    if ($birthday) {
      $from = DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
      $to = $deathday ? DateTimeImmutable::createFromFormat('!Y-m-d', $deathday) : new DateTimeImmutable();

      if ($from && $to && ($years = $this->dates->getYearsDiff($from, $to))) {
        $age = ' (' . $this->formatPlural($years, '@count year', '@count years', [], ['context' => 'Person years']) . ')';
      }

      $fields['birthday'] = new MediaProperty(
        $this->t('birthday', [], ['context' => 'Field label']),
        $this->dates->dateStringToReleaseDateFormat($birthday) . ($deathday ? '' : $age),
      );
    }

    if ($deathday) {
      $fields['deathday'] = new MediaProperty(
        $this->t('deathday', [], ['context' => 'Field label']),
        $this->dates->dateStringToReleaseDateFormat($deathday) . $age,
      );
    }

    if ($place = $data['place_of_birth'] ?? NULL) {
      $fields['place-of-birth'] = new MediaProperty(
        $this->t('place of birth', [], ['context' => 'Field label']),
        $place,
      );
    }

    if ($department = $data['known_for_department'] ?? NULL) {
      $fields['known-for-department'] = new MediaProperty(
        $this->t('known for department', [], ['context' => 'Field label']),
        $this->t($department, [], ['context' => 'known for']),
      );
    }

    return $fields;
  }

}
