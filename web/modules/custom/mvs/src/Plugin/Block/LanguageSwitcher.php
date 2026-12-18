<?php

namespace Drupal\mvs\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

#[Block(
  id: 'movies_language_switcher',
  admin_label: new TranslatableMarkup('Language switcher'),
  category: new TranslatableMarkup('Custom'),
)]
final class LanguageSwitcher extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected LanguageManagerInterface $languages,
    protected RouteMatchInterface $routeMatch,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  #[\Override]
  public function build(): array {
    if (!$this->routeMatch->getRouteName()) {
      return [];
    }

    $url = Url::fromRouteMatch($this->routeMatch);
    $switch = $this->languages->getLanguageSwitchLinks(LanguageInterface::TYPE_INTERFACE, $url);
    $links = $switch->links ?? [];
    $code = $this->languages->getCurrentLanguage()->getId();
    unset($links[$code]);

    if (!$links) {
      return [];
    }

    $label = $this->languages->getNativeLanguages()[$code]->getName();

    if ($this->configuration['trim_links']) {
      $length = $this->configuration['trim_length'];
      $label = mb_substr($label, 0, $length);

      foreach ($links as $key => $link) {
        $links[$key]['title'] = mb_substr($link['title'], 0, $length);
      }
    }

    return [
      '#theme' => 'movies_language_switcher',
      '#active_label' => $label,
      '#compact' => (bool) $this->configuration['trim_links'],
      '#links' => ['#theme' => 'links', '#links' => $links],
    ];
  }

  #[\Override]
  public function defaultConfiguration(): array {
    return [
      'trim_links' => FALSE,
      'trim_length' => 3,
    ];
  }

  #[\Override]
  public function blockForm($form, FormStateInterface $form_state): array {
    $conf = $this->getConfiguration();

    $form['trim_links'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Trim links'),
      '#default_value' => $conf['trim_links'],
    ];

    $form['trim_length'] = [
      '#type' => 'number',
      '#title' => $this->t('Trim length'),
      '#default_value' => $conf['trim_length'],
      '#min' => 1,
      '#states' => [
        'invisible' => [
          ':input[name="settings[trim_links]"]' => ['checked' => FALSE],
        ],
      ],
    ];

    return $form;
  }

  #[\Override]
  public function blockValidate($form, FormStateInterface $form_state): void {
    $is_trim = $form_state->getValue('trim_links');

    if ($is_trim && $form_state->getValue('trim_length') < 1) {
      $form_state->setErrorByName('trim_length', $this->t('Minimum 1 character.'));
    }
  }

  #[\Override]
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $is_trim = $form_state->getValue('trim_links');
    $this->configuration['trim_links'] = $is_trim;

    if ($is_trim) {
      $this->configuration['trim_length'] = $form_state->getValue('trim_length');
    }
  }

  #[\Override]
  public function getCacheMaxAge(): int {
    return 0;
  }

}
