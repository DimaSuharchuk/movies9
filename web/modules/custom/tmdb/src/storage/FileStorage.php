<?php

namespace Drupal\tmdb\storage;

use Drupal\Component\PhpStorage\FileStorage as DrupalFileStorage;
use Drupal\Core\Site\Settings;

class FileStorage {

  private readonly DrupalFileStorage $files;

  public function __construct(Settings $settings) {
    $this->files = new DrupalFileStorage([
      'directory' => $settings::get('file_private_path'),
      'bin' => 'tmdb_storage',
    ]);
  }

  public function load(FilePath $path): ?array {
    $contents = @file_get_contents($this->files->getFullPath($path));
    $data = $contents ? @igbinary_unserialize($contents) : NULL;

    return is_array($data) ? $data : NULL;
  }

  public function save(FilePath $path, array $data): bool {
    return $this->files->save($path, igbinary_serialize($data));
  }

  public function deletePages(FilePath $first): void {
    $this->files->delete($first->pages());
  }

}
