<?php

/**
 * @file
 * Contains \Drupal\paragraphs_browser\Form\ParagraphsBrowserForm.
 */

namespace Drupal\paragraphs_browser\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\CloseModalDialogCommand;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFieldManager;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\paragraphs_browser\Ajax\AddParagraphTypeCommand;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Class CleanupUrlAliases.
 *
 * @package Drupal\paragraphs_browser\Form
 */
class ParagraphsBrowserForm extends FormBase {

  /**
   * The index for which the fields are configured.
   *
   * @var \Drupal\search_api\IndexInterface
   */
  protected $entity;

  /**
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * @var \Drupal\Core\Entity\EntityTypeBundleInfoInterface
   */
  protected $entityTypeBundleInfo;

  /**
   * The module handler service.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $currentUser;

  /**
   * The file URL generator.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected $fileUrlGenerator;

  /**
   * The EntityFieldManager service.
   *
   * @var \Drupal\Core\Entity\EntityFieldManager
   */
  protected $entityFieldManager;

  /**
   * Constructs a new ParagraphsBrowserForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entity_type_bundle_info
   *   The entity type bundle info.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\Core\Session\AccountInterface $current_user
   *   The current user.
   * @param \Drupal\Core\Entity\EntityFieldManager $entity_field_manager
   *   The EntityField manager service.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface|null $file_url_generator
   *   The file URL generator.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, EntityTypeBundleInfoInterface $entity_type_bundle_info, ModuleHandlerInterface $module_handler, AccountInterface $current_user, EntityFieldManager $entity_field_manager, ?FileUrlGeneratorInterface $file_url_generator = NULL) {
    $this->entityTypeManager = $entity_type_manager;
    $this->entityTypeBundleInfo = $entity_type_bundle_info;
    $this->moduleHandler = $module_handler;
    $this->currentUser = $current_user;
    $this->entityFieldManager = $entity_field_manager;
    $this->fileUrlGenerator = $file_url_generator;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('entity_type.bundle.info'),
      $container->get('module_handler'),
      $container->get('current_user'),
      $container->get('entity_field.manager'),
      $container->get('file_url_generator')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'paragraphs_browser_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $field_config = null, $paragraphs_browser_type = null, $uuid = null) {
    $form_state->addBuildInfo('uuid', $uuid);

    $form['#attached']['library'][] = 'paragraphs_browser/modal';

    [$entity_type, $bundle, $field_name] = explode('.', $field_config);
    $bundle_fields = $this->entityFieldManager->getFieldDefinitions($entity_type, $bundle);
    $field_definition = $bundle_fields[$field_name];
    $field_name = $field_definition->getName();
    $handler_settings = $field_definition->getSetting('handler_settings');
    $target_bundles = is_array($handler_settings['target_bundles']) ?
      array_keys($handler_settings['target_bundles']) : [];
    $paragraph_type_storage = $this->entityTypeManager
      ->getStorage('paragraphs_type');
    $all_paragraph_types = array_keys($this->entityTypeBundleInfo->getBundleInfo('paragraph'));

    if (empty($target_bundles)) {

      /**
       * if there are no target bundles defined in the field config, then we
       * default to target them all
       */
      $target_bundles = $all_paragraph_types;
    } else if ($handler_settings['negate']) {

      /**
       * if "Exclude the selected types" is set, then we only target bundles
       * other than the ones defined in the field config
       */
      $target_bundles = array_diff($all_paragraph_types, $target_bundles);
    }

    $target_bundles_drag_drop = isset($handler_settings['target_bundles_drag_drop']) ? $handler_settings['target_bundles_drag_drop'] : [];
    // Sort target_bundles_drag_drop by weight if setting exists.
    array_multisort(array_column($target_bundles_drag_drop, 'weight'), SORT_ASC, $target_bundles_drag_drop);
    $sorted_target_bundles = [];
    foreach ($target_bundles_drag_drop as $target_bundle_drag_drop => $paragraph_item) {
      if (in_array($target_bundle_drag_drop, $target_bundles)) {
        $sorted_target_bundles[] = $target_bundle_drag_drop;
      }
    }
    // Sorting must never filter. target_bundles_drag_drop only holds the
    // bundles that existed when the field settings were last saved, so a
    // paragraph type added later carries no weight entry and would be dropped
    // from the browser entirely - even though the field allows it. Append those
    // behind the weighted ones, so the order is honoured without narrowing the
    // set.
    $sorted_target_bundles = array_merge($sorted_target_bundles, array_values(array_diff($target_bundles, $sorted_target_bundles)));
    // Use sorted target bundles list if it exists.
    $target_bundles = !empty($sorted_target_bundles) ? $sorted_target_bundles : $target_bundles;

    $paragraphs_types = $paragraph_type_storage->loadMultiple($target_bundles);

    // Check for permission.
    $access_control_handler = $this->entityTypeManager
      ->getAccessControlHandler('paragraph');
    $access_result_cacheability = CacheableMetadata::createFromRenderArray($form);
    foreach ($target_bundles as $key => $bundle) {
      $access_result = $access_control_handler->createAccess($bundle, NULL, [], TRUE);
      $access_result_cacheability->addCacheableDependency($access_result);
      if (!$access_result->isAllowed()) {
        unset($target_bundles[$key]);
      }
    }
    $access_result_cacheability->applyTo($form);

    $groups = $paragraphs_browser_type->groupManager()->getDisplayGroups();

    $mapped_items = [];

    foreach($groups as $group) {
      $mapped_items[$group->getId()] = [];
    }


    foreach($target_bundles as $bundle) {
      $group_machine_name = $paragraphs_browser_type->getGroupMap($bundle);

      if(isset($mapped_items[$group_machine_name], $groups[$group_machine_name])) {
        $mapped_items[$group_machine_name][] = $paragraphs_types[$bundle];
      }
      else {
        $mapped_items['_na'][] = $paragraphs_types[$bundle];
      }
    }
    $mapped_items = array_filter($mapped_items);


    $form['#attached']['library'][] = 'core/drupal.states';
    $form['paragraph_types'] = [
      '#type' => 'container',
      '#theme_wrappers' => ['paragraphs_browser_wrapper'],
    ];

    //@todo: Make filter display optional
    //@todo: Make categories optional.
    $options = ['all' => 'All'];
    foreach(array_intersect_key($groups, $mapped_items) as $group_machine_name => $group) {
      $options[$group_machine_name] = $group->getLabel();
    }
    $form['paragraph_types']['filters'] = [
      '#title' => 'Filter',
      '#type' => 'select',
      '#options' => $options
    ];
    $form['paragraph_types']['pb_modal_text'] = [
      '#title' => $this->t('Search'),
      '#type' => 'textfield',
      '#size' => 20,
      '#placeholder' => $this->t('simple paragraph ... '),
    ];

    foreach ($mapped_items as $group_machine_name => $items) {


      $form['paragraph_types'][$group_machine_name] = [
        '#type' => 'container',
        '#attributes' => ['class' => [$group_machine_name]],
      ];
      $form['paragraph_types'][$group_machine_name]['label'] = [
        '#type' => 'markup',
        '#markup' => '<h2>' . $groups[$group_machine_name]->getLabel() . '</h2>',
      ];
      foreach($items as $paragraph_type) {
        /** @var \Drupal\paragraphs\ParagraphsTypeInterface $paragraph_type */

        $element = [
          '#theme' => 'paragraphs_browser_paragraph_type'
        ];
        $element['label'] = [
          '#markup' => $paragraph_type->label()
        ];
        if($description = $paragraph_type->getDescription()) {
          $element['description'] = [
            '#markup' => $description,
          ];
        }

        if($image_path = $paragraph_type->getThirdPartySetting('paragraphs_browser', 'image_path', $default = NULL)) {
          // If there is a paragraphs browser image, use it
          $src = $this->fileUrlGenerator->generateAbsoluteString($image_path);
        } else {
          // Otherwise, default to paragraphs icon
          $src = $paragraph_type->getIconUrl();
        }
        if (!empty($src)) {
          $element['icon'] = [
            '#type' => 'html_tag',
            '#tag' => 'img',
            '#attributes' => [
              'src' => $src,
              'title' => $paragraph_type->label(),
              'alt' => $paragraph_type->label()
            ],
          ];
        }

        $form['#parents'] = (isset($form['#parents'])) ? $form['#parents'] : [];

        $id_prefix = implode('-', array_merge($form['#parents'], [$field_name]));
        $wrapper_id = Html::getUniqueId($id_prefix . '-add-more-wrapper');
        $element['add_more']['add_more_button_' . $paragraph_type->id()] = [
          '#type' => 'submit',
          '#name' => strtr($id_prefix, '-', '_') . '_' . $paragraph_type->id() . '_add_more',
          '#value' => $this->t('Add'),
          '#attributes' => ['class' => ['field-add-more-submit']],
          '#limit_validation_errors' => [],
          '#submit' => [[get_class($this), 'addMoreSubmit']],
          '#ajax' => [
            'callback' => [get_class($this), 'addMoreAjax'],
            'wrapper' => $wrapper_id,
            'effect' => 'fade',
          ],

          '#bundle_machine_name' => $paragraph_type->id(),
        ];
        $form['paragraph_types'][$group_machine_name][$paragraph_type->id()] = $element;
      }
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
  }

  /**
   * {@inheritdoc}
   */
  public static function addMoreAjax(array $form, FormStateInterface $form_state) {
    $build_info = $form_state->getBuildInfo();
    $uuid = $build_info['uuid'];
    $response = new AjaxResponse();

    $command = new AddParagraphTypeCommand($uuid, $form_state->getTriggeringElement()['#bundle_machine_name']);
    $response->addCommand($command);

//    return $element;
    $command = new CloseModalDialogCommand();
    $response->addCommand($command);
    return $response;
  }

  /**
   * {@inheritdoc}
   */
  public static function addMoreSubmit(array $form, FormStateInterface $form_state) {
    $form_state->setRebuild();
  }
}
