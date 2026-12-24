<?php

namespace Drupal\all_in_one_accessibility\Controller;

use Drupal\all_in_one_accessibility\SkynetWidget;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The All in One Accessibility settings page and its AJAX route.
 */
class SettingsController extends ControllerBase {

  /**
   * Value the CSRF token of the AJAX route is generated from.
   */
  const CSRF_VALUE = 'all_in_one_accessibility.route';

  /**
   * The Skynet Technologies API service.
   *
   * @var \Drupal\all_in_one_accessibility\SkynetWidget
   */
  protected $skynetWidget;

  /**
   * The CSRF token generator.
   *
   * @var \Drupal\Core\Access\CsrfTokenGenerator
   */
  protected $csrfToken;

  /**
   * The module extension list.
   *
   * @var \Drupal\Core\Extension\ModuleExtensionList
   */
  protected $moduleList;

  /**
   * Constructs a SettingsController object.
   *
   * @param \Drupal\all_in_one_accessibility\SkynetWidget $skynet_widget
   *   The Skynet Technologies API service.
   * @param \Drupal\Core\Access\CsrfTokenGenerator $csrf_token
   *   The CSRF token generator.
   * @param \Drupal\Core\Extension\ModuleExtensionList $module_list
   *   The module extension list.
   */
  public function __construct(SkynetWidget $skynet_widget, CsrfTokenGenerator $csrf_token, ModuleExtensionList $module_list) {
    $this->skynetWidget = $skynet_widget;
    $this->csrfToken = $csrf_token;
    $this->moduleList = $module_list;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      new SkynetWidget($container->get('http_client')),
      $container->get('csrf_token'),
      $container->get('extension.list.module')
    );
  }

  /**
   * Renders the settings page.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return array
   *   A render array.
   */
  public function page(Request $request) {
    $icon_base = $request->getBasePath() . '/' . $this->moduleList->getPath('all_in_one_accessibility') . '/images/icons/';
    $user = $this->currentUser();

    // Read by js/core.js.
    $boot = [
      'domain' => $request->getHost(),
      'name' => (string) $user->getDisplayName(),
      'email' => (string) $user->getEmail(),
      'iconBase' => $icon_base,
      'defaultColor' => '420083',
      'routeUrl' => Url::fromRoute('all_in_one_accessibility.admin.route', [
        'token' => $this->csrfToken->get(self::CSRF_VALUE),
      ])->toString(),
      'apiUpdateUrl' => SkynetWidget::API_BASE . 'widget-setting-update-platform',
      'geoApiUrl' => 'https://ipapi.co/json',
    ];

    return [
      '#theme' => 'all_in_one_accessibility_settings',
      '#icon_base' => $icon_base,
      '#boot' => Markup::create(Json::encode($boot)),
      '#attached' => [
        'library' => [
          'all_in_one_accessibility/settings.theme',
          'all_in_one_accessibility/settings',
        ],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Answers the page's AJAX calls: POST <route>?action=<name>.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   * @param string $token
   *   The CSRF token printed in the page's boot data.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The answer. Errors are in the body's "error" key.
   */
  public function route(Request $request, $token) {
    if (!$this->csrfToken->validate($token, self::CSRF_VALUE)) {
      throw new AccessDeniedHttpException();
    }

    // Always this website: the route never answers for another domain.
    $fields = $request->request->all();
    $fields['url'] = $request->getHost();
    switch ($request->query->get('action')) {
      case 'fetchWidgetSettings':
        $result = $this->skynetWidget->fetchWidgetSettings($fields);
        break;

      case 'registerDomain':
        $result = $this->skynetWidget->registerDomain($fields);
        break;

      case 'getDashboardLink':
        $result = $this->skynetWidget->getDashboardLink($fields);
        break;

      case 'fetchScanDetails':
        $result = $this->skynetWidget->getScanDetails($fields);
        break;

      default:
        $result = ['error' => 'Unknown action.'];
    }

    return new JsonResponse($result);
  }

}
