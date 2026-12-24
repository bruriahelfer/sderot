<?php

namespace Drupal\menu_link_attributes_widget_test\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\link\Plugin\Field\FieldWidget\LinkWidget;

/**
 * A link widget with its own attribute fields.
 */
#[FieldWidget(
  id: 'menu_link_attributes_widget_test',
  label: new TranslatableMarkup('Link with attributes (test)'),
  field_types: ['link'],
)]
class LinkAttributesTestWidget extends LinkWidget {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    $attributes = $items[$delta]->options['attributes'] ?? [];
    $element['options']['attributes'] = [
      '#type' => 'details',
      '#title' => $this->t('Widget attributes'),
    ];
    foreach (['class', 'target'] as $name) {
      $element['options']['attributes'][$name] = [
        '#type' => 'textfield',
        '#title' => $name,
        '#default_value' => implode(' ', (array) ($attributes[$name] ?? '')),
      ];
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state) {
    foreach ($values as &$value) {
      $value['options']['attributes'] = array_filter($value['options']['attributes'] ?? []);
      if (isset($value['options']['attributes']['class'])) {
        $value['options']['attributes']['class'] = explode(' ', $value['options']['attributes']['class']);
      }
    }
    return parent::massageFormValues($values, $form, $form_state);
  }

}
