<?php

declare(strict_types=1);

namespace Drupal\views_ajax_history\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Pager\PagerParametersInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\views\ViewExecutable;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for views_ajax_history.
 *
 * @internal
 */
class ViewsAjaxHistoryHooks {
  use StringTranslationTrait;

  public function __construct(
    protected PagerParametersInterface $pagerParameters,
    protected RequestStack $requestStack,
    protected ModuleHandlerInterface $moduleHandler,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $arg) {
    switch ($route_name) {
      case 'help.page.views_ajax_history':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Enable bookmaking of AJAX views. Supports filters and paging.') . '</p>';
        // Add a link to the Drupal.org project.
        $output .= '<p>';
        $output .= $this->t('Visit the <a href=":project_link">Views AJAX History project pages</a> on Drupal.org for more information.', [
          ':project_link' => 'https://www.drupal.org/project/views_ajax_history',
        ]);
        $output .= '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_views_pre_render().
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view) {
    $display_extenders_options = $view->display_handler->getOption('display_extenders');
    if ($view->ajaxEnabled() && (isset($display_extenders_options['ajax_history']['enable_history']) && $display_extenders_options['ajax_history']['enable_history'] == TRUE) && empty($view->is_attachment) && empty($view->live_preview)) {
      // @todo Add option to views form for html4+html5 or html5 only.
      $view->element['#attached']['library'][] = 'views_ajax_history/history';
      $view->element['#attached']['drupalSettings']['viewsAjaxHistory'] = [
        'renderPageItem' => $this->pagerParameters->findPage(),
      ];
      $view->element['#cache']['contexts'][] = 'url.query_args.pagers';
      if (isset($display_extenders_options['ajax_history']['exclude_args']) && $display_extenders_options['ajax_history']['exclude_args'] !== '') {
        $arguments_to_exclude = preg_split('/[\n\r\s]+/', $display_extenders_options['ajax_history']['exclude_args'] ?? '');
        // Filter empty lines and add them to drupalSettings.
        $view->element['#attached']['drupalSettings']['viewsAjaxHistory']['excludeArgs'] = array_filter($arguments_to_exclude, 'strlen');
      }
      $facets = $this->getFacetsSettings($view);
      if ($facets) {
        $view->element['#attached']['drupalSettings']['viewsAjaxHistory']['facets'] = $facets;
      }
      // Save the initial exposed input on first page load.
      if (!$this->requestStack->getCurrentRequest()?->isXmlHttpRequest()) {
        $exposed = $view->getExposedInput();
        $dom_id = $view->dom_id;
        $settings =& $view->element['#attached']['drupalSettings']['viewsAjaxHistory']['initialExposedInput']['views_dom_id:' . $dom_id];
        foreach ($exposed as $key => $value) {
          $settings[$key] = $value;
        }
      }
    }
  }

  /**
   * Returns the facets settings for a Search API view.
   *
   * Search API resets the selected facets when an exposed filter changes,
   * unless the view's "Preserve facets while using filters" option is on.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view.
   *
   * @return array{filterKey: string, preserve: bool}|null
   *   The facets query parameter and whether to preserve it, or NULL if the
   *   view does not use Search API with Facets.
   */
  protected function getFacetsSettings(ViewExecutable $view): ?array {
    $query_plugin = $view->getQuery();
    if (!$query_plugin instanceof SearchApiQuery || !$this->moduleHandler->moduleExists('facets')) {
      return NULL;
    }

    // The facet source may not be saved if its settings were never changed,
    // in which case the default filter key applies.
    $filter_key = 'f';
    $query = $query_plugin->getSearchApiQuery();
    if ($query) {
      $facet_source_id = str_replace(':', '__', 'search_api:' . $query->getSearchId(FALSE));
      $facet_source = $this->entityTypeManager->getStorage('facets_facet_source')->load($facet_source_id);
      if ($facet_source) {
        $filter_key = $facet_source->getFilterKey() ?: 'f';
      }
    }

    return [
      'filterKey' => $filter_key,
      'preserve' => !empty($query_plugin->options['preserve_facet_query_args']),
    ];
  }

}
