<?php

namespace Drupal\tmdb\builder;

use DateTimeImmutable;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\mvs\DateHelper;
use Drupal\mvs\enum\Language;
use Drupal\person\Avatar;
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

  public function build(int $tmdb_id, array $local, Language $lang): array {
    $english = $lang === Language::en
      ? $local
      : $this->adapter->getPerson($tmdb_id, Language::en);
    $original = $english['name'] ?? NULL;

    return [
      '#theme' => 'person',
      '#title' => $local['name'],
      '#profile' => [
        'title' => $local['name'],
        'original' => $original !== $local['name'] ? $original : NULL,
        'biography' => $local['biography'] ?? NULL,
        'properties' => $this->properties($english ?: $local),
      ],
      '#avatar' => $this->avatar->build($local, TmdbImageFormat::w400),
      '#tabs' => $this->tabs->links($tmdb_id, !empty($english['images'])),
      '#initial_tab' => $this->tabs->build('filmography', $local, $lang),
    ];
  }

  private function properties(array $data): array {
    $fields = [];
    $birthday = $data['birthday'] ?? NULL;
    $deathday = $data['deathday'] ?? NULL;
    $age = $birthday ? $this->age($birthday, $deathday) : '';

    if ($birthday) {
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

  private function age(string $birthday, ?string $deathday): string {
    $from = DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
    $to = $deathday
      ? DateTimeImmutable::createFromFormat('!Y-m-d', $deathday)
      : new DateTimeImmutable();

    if (!$from || !$to || $to < $from) {
      return '';
    }

    $years = $this->dates->getYearsDiff($from, $to);

    if (!$years) {
      return '';
    }

    $age = $this->formatPlural($years, '@count year', '@count years', [], ['context' => 'Person years']);

    return " ($age)";
  }

}
