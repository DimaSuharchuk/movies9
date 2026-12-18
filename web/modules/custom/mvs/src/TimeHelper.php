<?php

namespace Drupal\mvs;

use Drupal\Core\StringTranslation\TranslationInterface;

final readonly class TimeHelper {

  public function __construct(
    private TranslationInterface $translationManager,
  ) {}

  public function formatTimeFromMinutes(int $minutes): string {
    $parts = $this->separateMinutes($minutes);

    return $this->formatTime($parts['h'], $parts['m']);
  }

  public function formatTime(int $hours, int $minutes): string {
    $output = [];

    if ($hours > 0) {
      $output[] = $this->translationManager->formatPlural($hours, '1 hour', '@count hours');
    }

    if ($minutes > 0) {
      $output[] = $this->translationManager->formatPlural($minutes, '1 minute', '@count minutes');
    }

    return implode(' ', $output);
  }

  public function separateMinutes(int $minutes): array {
    return [
      'h' => intdiv($minutes, 60),
      'm' => $minutes % 60,
    ];
  }

}
