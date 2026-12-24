<?php

declare(strict_types=1);

namespace Drupal\views_ajax_history_test\Hook;

use Drupal\Core\Asset\AttachedAssetsInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for views_ajax_history_test.
 *
 * @internal
 */
class ViewsAjaxHistoryTestHooks {
  use StringTranslationTrait;

  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   *
   * Adds checkboxes whose option keys contain characters that need encoding,
   * mimicking widgets such as Better Exposed Filters checkboxes.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!$this->state->get('views_ajax_history_test.grade_checkboxes')) {
      return;
    }
    $form['grade'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Grade'),
      '#options' => [
        'A+ grade' => $this->t('A+ grade'),
        'B grade' => $this->t('B grade'),
      ],
    ];
  }

  /**
   * Implements hook_js_settings_alter().
   *
   * Adds a query string to the Views AJAX path, as URL parameter based
   * language negotiation does.
   */
  #[Hook('js_settings_alter')]
  public function jsSettingsAlter(array &$settings, AttachedAssetsInterface $assets): void {
    if ($this->state->get('views_ajax_history_test.ajax_path_query') && isset($settings['views']['ajax_path'])) {
      $settings['views']['ajax_path'] .= '?language=en';
    }
  }

}
