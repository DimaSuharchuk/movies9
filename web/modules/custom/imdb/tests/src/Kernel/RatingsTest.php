<?php

namespace Drupal\Tests\imdb\Kernel;

use Drupal\imdb\Id;
use Drupal\imdb\ImdbRating;
use Drupal\imdb\RatingsFile;
use Drupal\KernelTests\Core\File\FileTestBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;
use RuntimeException;

#[Group('imdb')]
#[RunTestsInSeparateProcesses]
final class RatingsTest extends FileTestBase {

  private const string HEADER = "tconst\taverageRating\tnumVotes\n";

  private string $path;

  protected function setUpFilesystem(): void {
    if (!is_dir(dirname($this->siteDirectory))) {
      mkdir(dirname($this->siteDirectory), 0775, TRUE);
    }

    parent::setUpFilesystem();
  }

  protected function setUp(): void {
    parent::setUp();

    require_once DRUPAL_ROOT . '/modules/custom/imdb/imdb.install';

    $schema = $this->container->get('database')->schema();
    $schema->createTable('imdb_rating', imdb_schema()['imdb_rating']);
    $this->path = 'private://title.ratings.tsv';
    file_put_contents($this->path, self::HEADER . "tt12345678\t8.5\t100\n");
  }

  private function ratings(string $download = ''): ImdbRating {
    $client = $this->createStub(ClientInterface::class);
    $client->method('request')->willReturn(new Response(200, [], $download));

    return new ImdbRating(
      $this->container->get('database'),
      new RatingsFile($this->container->get('file_system'), $client),
      new NullLogger(),
    );
  }

  public function testExactIdsAndCache(): void {
    $ratings = $this->ratings();
    $ids = ['tt1234567', 'tt12345678', 'tt12345678', '', "tt1234567\n"];
    $expected = ['tt1234567' => 0.0, 'tt12345678' => 8.5];
    $this->assertSame($expected, $ratings->getRatingMultiple($ids));
    $this->assertSame(2, $ratings->count());

    unlink($this->path);
    $this->assertSame(8.5, $this->ratings()->getRating('tt12345678'));
    $this->assertSame(0.0, $ratings->getRating('tt0000001'));
    $this->assertSame(2, $ratings->count());
  }

  public function testRefresh(): void {
    $data = self::HEADER . "tt12345678\t9.1\t200\n";
    $ratings = $this->ratings(gzencode($data));
    $ratings->preload(['tt12345678']);
    $ratings->refresh(['tt12345678']);

    $this->assertSame($data, file_get_contents($this->path));
    $this->assertSame(9.1, $ratings->getRating('tt12345678'));
    $this->assertSame(9.1, $this->ratings()->getRating('tt12345678'));
  }

  public function testTitleIdLength(): void {
    $this->assertTrue(Id::valid('tt1234567'));
    $this->assertTrue(Id::valid('tt12345678'));
    $this->assertFalse(Id::valid('tt123456'));
    $this->assertFalse(Id::valid('tt123456789'));
  }

  public function testFailedRefreshPreservesRatings(): void {
    $ratings = $this->ratings(gzencode(self::HEADER . "tt12345678\t9.1\t200\nbroken\n"));
    $ratings->preload(['tt12345678']);
    $previous = file_get_contents($this->path);

    try {
      $ratings->refresh(['tt12345678']);
      $this->fail('Expected an invalid dataset to be rejected.');
    }
    catch (RuntimeException) {
      $this->assertSame($previous, file_get_contents($this->path));
      $this->assertSame(1, $ratings->count());
    }
  }

}
