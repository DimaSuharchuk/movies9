<?php

namespace Drupal\tmdb;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Site\Settings;
use Drupal\Core\StreamWrapper\PrivateStream;
use Drupal\Core\StreamWrapper\PublicStream;
use Drupal\Core\Url;
use Drupal\mvs\Constant;
use Symfony\Component\Routing\Route;

final class TmdbImage {

  public const string DIRECTORY = 'images';
  private const string SIZES = 'w92|w185|w400|w780';
  private const string NAME = '[a-zA-Z0-9_-]+';
  private const array EXTENSIONS = ['jpg', 'png', 'jpeg', 'webp'];

  public static function enabled(): bool {
    return PrivateStream::basePath() && Settings::get('tmdb_avif', TRUE);
  }

  public static function url(string $size, string $path, bool $absolute = FALSE): string {
    if (
      !self::enabled()
      || !preg_match('~^(?:' . self::SIZES . ')$~D', $size)
      || !preg_match('~^/(' . self::NAME . ')\.([a-z]+)$~D', $path, $match)
      || !in_array($match[2], self::EXTENSIONS, TRUE)
    ) {
      return Constant::TMDB_IMAGE_BASE_URL . $size . $path;
    }

    $base = PublicStream::basePath() . '/' . self::DIRECTORY;
    $url = "$base/$size/$match[1].avif";
    $token = self::token($path);

    if ($absolute) {
      return Url::fromUri("base:$url", [
        'absolute' => TRUE,
        'query' => ['t' => $token],
      ])->toString();
    }

    return base_path() . "$url?t=$token";
  }

  // Recover the original extension from the signed path on cache misses only.
  public static function source(string $filename, string $token): ?string {
    $name = pathinfo($filename, PATHINFO_FILENAME);

    foreach (self::EXTENSIONS as $extension) {
      $file = "$name.$extension";

      if (hash_equals(self::token("/$file"), $token)) {
        return $file;
      }
    }

    return NULL;
  }

  private static function token(string $path): string {
    // A teaser can request the same file at a larger size during prefetch.
    return substr(Crypt::hmacBase64("tmdb:$path", Settings::getHashSalt()), 0, 16);
  }

  public static function routes(): array {
    $base = '/' . PublicStream::basePath() . '/' . self::DIRECTORY;

    return [
      'tmdb.image' => new Route(
        "$base/{size}/{filename}",
        ['_controller' => Controller\ImageController::class . '::load'],
        [
          '_access' => 'TRUE',
          'size' => self::SIZES,
          'filename' => self::NAME . '\.avif',
        ],
        ['no_cache' => TRUE],
        methods: ['GET'],
      ),
    ];
  }

}
