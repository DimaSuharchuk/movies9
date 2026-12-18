<?php

namespace Drupal\imdb\Form;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\imdb\Id;
use Drupal\mvs\NodeImdbLookup;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class Add extends FormBase {

  public function __construct(
    protected NodeImdbLookup $lookup,
  ) {}

  #[\Override]
  public static function create(ContainerInterface $container): Add {
    return new self($container->get('mvs.node_imdb_lookup'));
  }

  #[\Override]
  public function getFormId(): string {
    return 'imdb.ids_add_form';
  }

  #[\Override]
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $disabled = !defined('TMDB_API_KEY');

    if ($disabled) {
      $this->messenger()->addError($this->t('TMDb API key is not defined.'));
    }

    $form['imdb_ids'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Add IMDb IDs'),
      '#description' => $this->t('Enter one IMDb ID per line, for example tt0133093.'),
      '#required' => TRUE,
      '#disabled' => $disabled,
    ];
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add'),
      '#disabled' => $disabled,
    ];

    return $form;
  }

  #[\Override]
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ids = [];

    foreach (preg_split('/\R/', $form_state->getValue('imdb_ids')) as $line) {
      $id = trim($line);

      if (Id::valid($id)) {
        $ids[$id] = $id;
      }
    }

    if (!$ids) {
      return;
    }

    foreach ($this->lookup->find(array_values($ids), TRUE) as $id) {
      unset($ids[$id]);
    }

    if (!$ids) {
      $this->messenger()->addStatus($this->t('All titles are already approved.'));

      return;
    }

    $batch = (new BatchBuilder())
      ->setTitle($this->t('Adding titles'))
      ->setFinishCallback('imdb.import:finish');

    foreach ($ids as $id) {
      $batch->addOperation('imdb.import:add', [$id]);
    }

    batch_set($batch->toArray());
  }

}
