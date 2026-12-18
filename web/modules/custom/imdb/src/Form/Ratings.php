<?php

namespace Drupal\imdb\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\imdb\ImdbRating;
use Drupal\mvs\NodeImdbLookup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class Ratings extends FormBase {

  public function __construct(
    protected ImdbRating $ratings,
    protected NodeImdbLookup $lookup,
    protected StateInterface $state,
    protected DateFormatterInterface $dates,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerInterface $logger,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Ratings {
    return new self(
      $container->get('imdb.rating'),
      $container->get('mvs.node_imdb_lookup'),
      $container->get('state'),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
      $container->get('cache_tags.invalidator'),
      $container->get('logger.channel.imdb'),
    );
  }

  #[\Override]
  public function getFormId(): string {
    return 'imdb.rating_form';
  }

  #[\Override]
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $updated = $this->state->get('imdb.rating.last_update');
    $form['last_updated'] = [
      '#type' => 'item',
      '#title' => $this->t('Last update'),
      '#markup' => $updated ? $this->dates->format($updated, 'long') : $this->t('Never'),
    ];
    $form['items'] = [
      '#type' => 'item',
      '#title' => $this->t('Items in DB'),
      '#markup' => (string) $this->ratings->count(),
    ];
    $form['refresh'] = [
      '#type' => 'submit',
      '#value' => $this->t('Refresh ratings'),
    ];

    return $form;
  }

  #[\Override]
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $this->ratings->refresh($this->lookup->find());
    }
    catch (\Exception $e) {
      $this->logger->error('IMDb refresh failed: @error', ['@error' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Could not refresh IMDb ratings.'));

      return;
    }

    $this->state->set('imdb.rating.last_update', $this->time->getCurrentTime());
    $this->invalidator->invalidateTags(['imdb:ratings']);
    $this->messenger()->addStatus($this->t('IMDb ratings updated.'));
  }

}
