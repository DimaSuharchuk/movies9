<?php

namespace Drupal\tmdb;

use Drupal\mvs\enum\NodeBundle;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tmdb\Api\Movies;
use Tmdb\Api\Tv;
use Tmdb\Client;
use Tmdb\Event\BeforeRequestEvent;
use Tmdb\Event\Listener\Request\AcceptJsonRequestListener;
use Tmdb\Event\Listener\Request\ApiTokenRequestListener;
use Tmdb\Event\Listener\Request\ContentTypeJsonRequestListener;
use Tmdb\Event\Listener\Request\UserAgentRequestListener;
use Tmdb\Event\Listener\RequestListener;
use Tmdb\Event\RequestEvent;
use Tmdb\Token\Api\ApiToken;
use const TMDB_API_KEY;

class Api {

  private Client $client;

  public function client(): Client {
    return $this->client ??= $this->createClient();
  }

  public function media(NodeBundle $bundle): Movies|Tv {
    return $bundle === NodeBundle::movie
      ? $this->client()->getMoviesApi()
      : $this->client()->getTvApi();
  }

  public function details(NodeBundle $bundle, int $id, array $options): array {
    if ($bundle === NodeBundle::movie) {
      return $this->client()->getMoviesApi()->getMovie($id, $options);
    }

    $options['append_to_response'] = isset($options['append_to_response'])
      ? $options['append_to_response'] . ',external_ids'
      : 'external_ids';

    return $this->client()->getTvApi()->getTvshow($id, $options);
  }

  private function createClient(): Client {
    $events = new EventDispatcher();
    $client = new Client([
      'api_token' => new ApiToken(TMDB_API_KEY),
      'event_dispatcher' => ['adapter' => $events],
    ]);

    $events->addListener(RequestEvent::class, new RequestListener($client->getHttpClient(), $events));
    $events->addListener(BeforeRequestEvent::class, new ApiTokenRequestListener($client->getToken()));
    $events->addListener(BeforeRequestEvent::class, new AcceptJsonRequestListener());
    $events->addListener(BeforeRequestEvent::class, new ContentTypeJsonRequestListener());
    $events->addListener(BeforeRequestEvent::class, new UserAgentRequestListener());

    return $client;
  }

}
