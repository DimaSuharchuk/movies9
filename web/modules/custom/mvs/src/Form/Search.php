<?php

namespace Drupal\mvs\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\tmdb\enum\TmdbSearchType;

final class Search extends FormBase {

  public function getFormId(): string {
    return 'search_form';
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $search_title = $this->t('Search in', [], ['context' => 'Search']);

    $form['query'] = [
      '#type' => 'textfield',
      '#title' => $search_title,
      '#title_display' => 'invisible',
      '#attributes' => [
        'placeholder' => $search_title,
        'autocomplete' => 'off',
      ],
    ];
    $form['container_right'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'search-elements-align-right',
      ],
    ];
    $form['container_right']['search_types'] = [
      '#type' => 'details',
      '#title' => $this->getOptionLabel(TmdbSearchType::multi),
      '#attributes' => [
        'id' => 'search-type-menu',
      ],
    ];
    $form['container_right']['search_types']['search_type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Search type', [], ['context' => 'Search']),
      '#title_display' => 'invisible',
      '#options' => $this->getOptions(),
      '#default_value' => TmdbSearchType::multi->name,
    ];
    $form['container_right']['clear_input'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'reset-search-input',
      ],
      'content' => [
        '#markup' => '&times;',
      ],
    ];
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
      '#id' => 'submit-search',
    ];
    $form['search_results'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'search-results',
      ],
    ];

    (new Htmx())
      ->post(Url::fromRoute('mvs.search'))
      ->target('#search-results')
      ->swap('innerHTML')
      ->sync('this:replace')
      ->applyTo($form);

    $form['#attached']['library'][] = 'mvs/search';

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

  private function getOptions(): array {
    $options = [];

    foreach (TmdbSearchType::cases() as $type) {
      $options[$type->name] = $this->getOptionLabel($type);
    }

    return $options;
  }

  private function getOptionLabel(TmdbSearchType $type): TranslatableMarkup {
    return match ($type) {
      TmdbSearchType::multi => $this->t('any', [], ['context' => 'Search']),
      TmdbSearchType::movies => $this->t('movies', [], ['context' => 'Search']),
      TmdbSearchType::tv => $this->t('tv series', [], ['context' => 'Search']),
      TmdbSearchType::persons => $this->t('persons', [], ['context' => 'Search']),
    };
  }

}
