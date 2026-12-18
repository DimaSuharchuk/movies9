<?php

namespace Drupal\tmdb\storage;

final readonly class FilePath implements \Stringable {

  private string $path;

  public function __construct(string $directory, string $name, array $folders = []) {
    if (strpbrk($name, "/\\\0") !== FALSE) {
      throw new \InvalidArgumentException('Invalid TMDb file name.');
    }

    $this->path = implode('/', [$directory, ...$folders, "$name.bin"]);
  }

  public function pages(): string {
    return "$this->path.pages";
  }

  #[\Override]
  public function __toString(): string {
    return $this->path;
  }

}
