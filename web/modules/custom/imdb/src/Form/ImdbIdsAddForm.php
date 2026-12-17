<?php

namespace Drupal\imdb\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\mvs\NodeImdbLookup;
use Symfony\Component\DependencyInjection\ContainerInterface;
use function defined;
use function is_imdb_id;

class ImdbIdsAddForm extends FormBase {

  private NodeImdbLookup $lookup;

  /**
   * {@inheritDoc}
   */
  public static function create(ContainerInterface $container): ImdbIdsAddForm {
    $instance = parent::create($container);

    $instance->messenger = $container->get('messenger');
    $instance->lookup = $container->get('mvs.node_imdb_lookup');

    return $instance;
  }

  /**
   * {@inheritDoc}
   */
  public function getFormId(): string {
    return 'imdb.ids_add_form';
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Check API keys.
    $disabled = FALSE;

    if (!defined('TMDB_API_KEY')) {
      $this->messenger->addError($this->t('TMDb API key is not defined.'));
      $disabled = TRUE;
    }

    $form['imdb_ids'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Add IMDb IDs'),
      '#required' => TRUE,
      '#disabled' => $disabled,
    ];

    $form['actions'] = [
      '#type' => 'actions',
      '#weight' => 0,
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add'),
      '#disabled' => $disabled,
      '#submit' => ['::submitForm'],
    ];

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Get IMDb IDs from form.
    $input_ids = $form_state->getValue('imdb_ids');
    $input_ids = explode("\r\n", $input_ids);

    // Collect valid IDs.
    $imdb_ids = [];

    foreach ($input_ids as $input_id) {
      if (is_imdb_id($input_id)) {
        $imdb_ids[$input_id] = $input_id;
      }
    }

    if ($imdb_ids) {
      $imdb_ids_in_db = $this->lookup->find(array_values($imdb_ids), TRUE);
      $new_imdb_ids = array_diff_key($imdb_ids, array_flip($imdb_ids_in_db));

      if ($new_imdb_ids) {
        $operations = [];

        foreach ($new_imdb_ids as $imdb_id) {
          $operations[] = ['imdb_nodes_insert_batch', [$imdb_id]];
        }

        $batch = [
          'title' => $this->t('Adding movies to the site ...'),
          'operations' => $operations,
          'finished' => 'imdb_nodes_insert_batch_finished',
        ];
        batch_set($batch);
      }
    }
  }

}
