<?php

namespace Drupal\mvs\Controller;

final class ErrorPage {

  public function build(int $code): array {
    return [
      '#theme' => 'mvs_error_page',
      '#error_code' => $code,
    ];
  }

}
