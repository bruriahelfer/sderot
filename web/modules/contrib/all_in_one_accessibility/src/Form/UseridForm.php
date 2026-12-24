<?php

namespace Drupal\all_in_one_accessibility\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Stand-in for the settings form of earlier releases.
 *
 * The settings page is now rendered by SettingsController. On a website that
 * was updated without a cache clear, the cached route still points at this
 * class. Opening the settings page then clears the caches once and reloads
 * the page, which shows the new settings page.
 */
class UseridForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'all_in_one_accessibility';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    drupal_flush_all_caches();
    return new RedirectResponse($this->getRequest()->getUri());
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
  }

}
