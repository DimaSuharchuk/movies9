<?php

namespace Drupal\imdb;

use Drupal\Core\File\FileSystemInterface;
use GuzzleHttp\ClientInterface;
use RuntimeException;
use Symfony\Component\Process\Process;

final readonly class RatingsFile {

  private const string SOURCE = 'https://datasets.imdbws.com/title.ratings.tsv.gz';

  private const string HEADER = "tconst\taverageRating\tnumVotes\n";
  private const string INVALID_ROW = '/^(?!' . Id::PATTERN . '\t(?:[0-9](?:\.[0-9])?|10(?:\.0)?)\t[0-9]+$)/m';

  public function __construct(
    private FileSystemInterface $files,
    private ClientInterface $client,
  ) {}

  /**
   * Match the entire first column, including its trailing tab.
   */
  public function read(array $ids): array {
    if (!$ids) {
      return [];
    }

    $path = $this->files->realpath('private://title.ratings.tsv');

    if (!$path || !is_readable($path)) {
      throw new RuntimeException('The IMDb ratings file is unavailable.');
    }

    $process = new Process(['grep', '-F', '-f', '-', '--', $path], env: ['LC_ALL' => 'C']);
    $process->setInput(implode("\t\n", $ids) . "\t\n");

    // grep returns 1 when none of the requested titles have a rating.
    if (!in_array($process->run(), [0, 1], TRUE)) {
      throw new RuntimeException($process->getErrorOutput());
    }

    $ratings = array_fill_keys($ids, 0.0);

    foreach (explode("\n", rtrim($process->getOutput())) as $line) {
      if ($line !== '') {
        [$id, $rating] = explode("\t", $line, 3);
        $ratings[$id] = (float) $rating;
      }
    }

    return $ratings;
  }

  public function refresh(): void {
    $response = $this->client->request('GET', self::SOURCE, ['timeout' => 60]);
    $data = @gzdecode((string) $response->getBody());

    if (
      !$data
      || !str_starts_with($data, self::HEADER)
      || strlen($data) === strlen(self::HEADER)
      || preg_match(self::INVALID_ROW, $data, offset: strlen(self::HEADER)) !== 0
    ) {
      throw new RuntimeException('Invalid IMDb ratings dataset.');
    }

    $directory = $this->files->realpath('private://');

    if (!$directory || !is_writable($directory)) {
      throw new RuntimeException('The private directory is not writable.');
    }

    $temporary = tempnam($directory, 'imdb-');

    if (!$temporary) {
      throw new RuntimeException('Cannot create the IMDb ratings file.');
    }

    try {
      if (
        file_put_contents($temporary, $data) !== strlen($data)
        || !rename($temporary, $directory . '/title.ratings.tsv')
      ) {
        throw new RuntimeException('Cannot replace the IMDb ratings file.');
      }
    }
    finally {
      if (is_file($temporary)) {
        unlink($temporary);
      }
    }
  }

}
