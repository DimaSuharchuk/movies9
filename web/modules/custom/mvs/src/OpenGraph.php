<?php

namespace Drupal\mvs;

final class OpenGraph {

  public static function attach(array &$attachments, string $name, string $content): void {
    $key = $name === 'locale:alternate' ? "locale-alternate-$content" : $name;
    $attachments['#attached']['html_head'][] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'meta',
        '#attributes' => [
          'property' => "og:$name",
          'content' => $content,
        ],
      ],
      "og-$key",
    ];
  }

}
