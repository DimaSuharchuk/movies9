<?php

namespace Drupal\mvs;

use DateTime;
use DateTimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use DateMalformedStringException;

final readonly class DateHelper {

  public function __construct(
    private DateFormatterInterface $formatter,
  ) {}

  public function dateStringToYear(?string $s): ?int {
    if (!$s) {
      return NULL;
    }

    return $this->dateStringToFormat($s, 'Y') ?: NULL;
  }

  public function dateStringToReleaseDateFormat(?string $s): ?string {
    return $s ? $this->dateStringToFormat($s, 'd F Y') : NULL;
  }

  public function dateStringToFormat(string $s, string $format): string {
    $timestamp = $this->dateStringToTimestamp($s);

    return $timestamp !== NULL ? $this->formatter->format($timestamp, 'custom', $format) : '';
  }

  public function dateStringToTimestamp(string $s): ?int {
    try {
      return new DateTime($s)->getTimestamp();
    }
    catch (DateMalformedStringException) {
      return NULL;
    }
  }

  public function getYearsDiff(DateTimeInterface $date_from, DateTimeInterface $date_to): int {
    return $date_to->diff($date_from)->y;
  }

}
