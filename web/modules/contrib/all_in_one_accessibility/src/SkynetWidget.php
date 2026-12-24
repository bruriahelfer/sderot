<?php

namespace Drupal\all_in_one_accessibility;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Server side calls to the Skynet Technologies API for the settings page.
 *
 * Loading never registers: fetchWidgetSettings() answers "not_registered" for
 * a new website. The page then calls registerDomain() once. Saving the widget
 * settings is done by the browser (js/save.js).
 */
class SkynetWidget {

  /**
   * Base URL of the API that stores widget registrations and settings.
   */
  const API_BASE = 'https://ada.skynettechnologies.us/api/';

  /**
   * Platform sent to the API when a free widget is registered.
   */
  const PLATFORM = 'drupal';

  /**
   * User-Agent of the API calls (the API answers HTTP 406 without one).
   */
  const USER_AGENT = 'AIOA-Settings/1.0';

  /**
   * Settings endpoint the widget itself reads (has the mobile position).
   */
  const WIDGET_SETTINGS_API = 'https://freeada.skynettechnologies.com/api/widget-settings';

  /**
   * Plan details of a website: dashboard link and image counts.
   */
  const CHECK_WEBSITE_API = 'https://ada.skynettechnologies.us/check-website';

  /**
   * Scan results of a domain (Accessibility Score tab).
   */
  const SCAN_API = 'https://skynetaccessibilityscan.com/api/ada-scanner/domain/details';

  /**
   * Language of the scan texts.
   */
  const SCAN_LANG = 'en';

  /**
   * Seconds before an API call gives up.
   */
  const HTTP_TIMEOUT = 30;

  /**
   * Score label by minimum score, checked from the top.
   */
  const SCORE_LEVELS = [
    [85, 'compliant', 'Compliant'],
    [50, 'semi', 'Semi Compliant'],
    [0, 'not', 'Not Compliant'],
  ];

  /**
   * Widget position for mobile: missing from widget-settings.
   */
  const MOBILE_FIELDS = [
    'is_mobile_position',
    'is_widget_custom_position_mobile',
    'widget_position_mobile',
    'widget_position_top_mobile',
    'widget_position_bottom_mobile',
    'widget_position_left_mobile',
    'widget_position_right_mobile',
    'widget_position_vertical_center_offset_mobile',
    'widget_position_horizontal_center_offset_mobile',
  ];

  /**
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * Constructs a SkynetWidget object.
   *
   * @param \GuzzleHttp\ClientInterface $http_client
   *   The HTTP client.
   */
  public function __construct(ClientInterface $http_client) {
    $this->httpClient = $http_client;
  }

  /**
   * Normalizes "https://www.Example.com/shop" to "www.example.com".
   *
   * @param mixed $value
   *   The website as sent by the page.
   *
   * @return string
   *   The host without scheme, path and port.
   */
  public static function normalizeDomain($value) {
    $value = strtolower(trim(is_scalar($value) ? (string) $value : ''));
    // Scheme.
    $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value);
    // Path, query and hash.
    $value = preg_replace('#[/?\#].*$#', '', $value);
    // Port.
    $value = preg_replace('#:\d+$#', '', $value);
    return trim($value, '.');
  }

  /**
   * Checks that a host is a domain name or "localhost" (never an IP address).
   *
   * @param string $domain
   *   The normalized domain.
   *
   * @return bool
   *   TRUE for a website host.
   */
  public static function isValidDomain($domain) {
    return (bool) preg_match('/^(?:localhost|(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})$/D', $domain);
  }

  /**
   * Loads the widget settings of a domain. Never registers anything.
   *
   * @param array $req
   *   The request fields: url.
   *
   * @return array
   *   The settings, ['not_registered' => TRUE] or ['error' => '...'].
   */
  public function fetchWidgetSettings(array $req) {
    $url = self::normalizeDomain($req['url'] ?? '');
    if (!self::isValidDomain($url)) {
      return ['error' => 'A valid domain is required, for example example.com or localhost.'];
    }

    $data = $this->getSettingsData($url);
    if ($data === FALSE) {
      return ['error' => 'Unable to load widget settings. Please try again.'];
    }
    if ($data === NULL) {
      return ['not_registered' => TRUE];
    }
    return $data;
  }

  /**
   * Registers the free widget for a domain, then waits for its settings.
   *
   * The settings are checked again first, so a website that is already
   * registered is never registered twice, and nothing is registered when the
   * API can't be reached.
   *
   * @param array $req
   *   The request fields: url, username, email, no_required_eu ('0' EU,
   *   anything else not EU).
   *
   * @return array
   *   The settings, or ['error' => '...'] (with 'pending' while syncing).
   */
  public function registerDomain(array $req) {
    $url = self::normalizeDomain($req['url'] ?? '');
    if (!self::isValidDomain($url)) {
      return ['error' => 'A valid domain is required, for example example.com or localhost.'];
    }

    $data = $this->getSettingsData($url);
    if ($data === FALSE) {
      return ['error' => 'Unable to load widget settings. Please try again.'];
    }

    if ($data === NULL) {
      $no_required_eu = (string) ($req['no_required_eu'] ?? '') === '0' ? '0' : '1';
      $this->register($url, (string) ($req['username'] ?? ''), (string) ($req['email'] ?? ''), $no_required_eu);
      $data = $this->waitForSettings($url);
    }

    if ($data === NULL) {
      return [
        'error' => 'The website was registered, but its settings are not ready yet. Please try again in a moment.',
        'pending' => TRUE,
      ];
    }
    return $data;
  }

  /**
   * Loads the dashboard sign-in link of a paid plan.
   *
   * Only the link is passed on; the rest of check-website stays here.
   *
   * @param array $req
   *   The request fields: url.
   *
   * @return array
   *   ['link' => 'https://...'] or ['error' => '...'].
   */
  public function getDashboardLink(array $req) {
    $url = self::normalizeDomain($req['url'] ?? '');
    if (!self::isValidDomain($url)) {
      return ['error' => 'A valid domain is required, for example example.com or localhost.'];
    }

    $res = $this->post(self::CHECK_WEBSITE_API, ['domain' => $url]);
    if ($res === NULL) {
      return ['error' => 'Unable to load the dashboard link right now.'];
    }

    $link = (string) ($res['manage_domain'] ?? '');
    if (!preg_match('#^https://#i', $link)) {
      return ['error' => 'No dashboard link was found for ' . $url . '.'];
    }
    return ['link' => $link];
  }

  /**
   * Loads the scan results of a domain, trimmed to what the score card shows.
   *
   * @param array $req
   *   The request fields: url.
   *
   * @return array
   *   The score summary, ['no_scan' => TRUE, ...] or ['error' => '...'].
   */
  public function getScanDetails(array $req) {
    $url = self::normalizeDomain($req['url'] ?? '');
    if (!self::isValidDomain($url)) {
      return ['error' => 'Enter a valid domain, for example example.com or localhost'];
    }

    $res = $this->post(self::SCAN_API, [
      'lang_code' => self::SCAN_LANG,
      'website' => base64_encode($url),
    ]);
    if ($res === NULL) {
      return ['error' => 'Unable to load the accessibility score right now. Please try again.'];
    }

    $data = $res['Data'] ?? NULL;
    $in_progress = (int) ($res['status'] ?? 0) === 201;
    if ($in_progress || empty($data) || !is_array($data)) {
      return [
        'no_scan' => TRUE,
        'in_progress' => $in_progress,
        'message' => (string) ($res['msg'] ?? ''),
      ];
    }

    // Alt Text Remediated comes from check-website (alt_count).
    $site = $this->post(self::CHECK_WEBSITE_API, ['domain' => $url]);
    return $this->scoreSummary($data, $site['alt_count'] ?? NULL);
  }

  /**
   * Registers the free widget for a domain (add-user-domain).
   *
   * @param string $url
   *   The normalized domain.
   * @param string $name
   *   The admin's name; the domain is used when empty.
   * @param string $email
   *   The admin's email; no-reply@<domain> is used when not valid.
   * @param string $no_required_eu
   *   '0' when the admin is in the EU, otherwise '1'.
   */
  protected function register($url, $name, $email, $no_required_eu) {
    $name = trim($name);
    $email = trim($email);
    $now = new \DateTime('now', new \DateTimeZone('UTC'));

    $this->post(self::API_BASE . 'add-user-domain', [
      'name' => $name !== '' ? $name : $url,
      'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'no-reply@' . preg_replace('/^www\./', '', $url),
      'company_name' => '',
      'website' => base64_encode($url),
      'package_type' => 'free-widget',
      'start_date' => $now->format('Y-m-d\TH:i:sO'),
      'end_date' => '',
      'price' => '',
      'discount_price' => '0',
      'platform' => self::PLATFORM,
      'api_key' => '',
      'is_trial_period' => '',
      'is_free_widget' => '1',
      'no_required_eu' => $no_required_eu,
      'bill_address' => '',
      'country' => '',
      'state' => '',
      'city' => '',
      'post_code' => '',
      'transaction_id' => '',
      'subscr_id' => '',
      'payment_source' => '',
    ]);
  }

  /**
   * Loads the settings of a registered domain.
   *
   * @param string $url
   *   The normalized domain.
   *
   * @return array|false|null
   *   The settings, NULL when the domain is not registered, or FALSE when the
   *   API could not be reached.
   */
  protected function getSettingsData($url) {
    $res = $this->post(self::API_BASE . 'widget-settings', ['website_url' => $url]);
    if ($res === NULL) {
      return FALSE;
    }
    if (empty($res['Data']) || !is_array($res['Data'])) {
      return NULL;
    }
    return $this->withMobileFields($url, $res['Data']);
  }

  /**
   * Adds the widget position for mobile to the settings of a paid plan.
   *
   * @param string $url
   *   The normalized domain.
   * @param array $data
   *   The settings from widget-settings.
   *
   * @return array
   *   The settings; unchanged when the extra call fails.
   */
  protected function withMobileFields($url, array $data) {
    // Same rule as the page: anything but is_free_widget = 1 is a paid plan.
    if ((int) ($data['is_free_widget'] ?? 0) === 1) {
      return $data;
    }

    $res = $this->post(self::WIDGET_SETTINGS_API, ['website_url' => $url]);
    $widget = $res['Data'] ?? NULL;
    if (!is_array($widget)) {
      return $data;
    }

    foreach (self::MOBILE_FIELDS as $field) {
      if (!array_key_exists($field, $data) && array_key_exists($field, $widget)) {
        $data[$field] = $widget[$field];
      }
    }
    return $data;
  }

  /**
   * Polls for the settings of a domain that was just registered.
   *
   * @param string $url
   *   The normalized domain.
   * @param int $attempts
   *   Number of tries, one second apart.
   *
   * @return array|null
   *   The settings, or NULL when they did not appear.
   */
  protected function waitForSettings($url, $attempts = 3) {
    for ($i = 0; $i < $attempts; $i++) {
      sleep(1);
      $data = $this->getSettingsData($url);
      if (is_array($data)) {
        return $data;
      }
    }
    return NULL;
  }

  /**
   * Builds the score card values from the scanner's data.
   *
   * @param array $data
   *   The scanner's "Data".
   * @param mixed $alt_count
   *   The image counts from check-website, when there are any.
   *
   * @return array
   *   The score summary.
   */
  protected function scoreSummary(array $data, $alt_count) {
    // Up to 99, never 100: a scanner score of 100 is shown as 99.
    $score = max(0, min(99, (int) round((float) ($data['success_percentage'] ?? 0))));

    $level = self::SCORE_LEVELS[count(self::SCORE_LEVELS) - 1];
    foreach (self::SCORE_LEVELS as $candidate) {
      if ($score >= $candidate[0]) {
        $level = $candidate;
        break;
      }
    }

    // Every check: fixed by the widget, or waiting for a manual fix. The keys
    // are spelled as the API sends them.
    $groups = $data['acessibility_voilation'] ?? [];
    $checks = array_merge($groups['voilation_remediated'] ?? [], $groups['require_manual_action'] ?? []);

    $fixed = 0;
    $total = 0;
    foreach ($checks as $check) {
      $check_fixed = (int) ($check['total_fixed'] ?? 0);
      $fixed += $check_fixed;
      $total += $check_fixed + (int) ($check['total_error'] ?? 0);
    }

    // The summary wins when the API sends it.
    if (isset($data['summary']['total_violations'], $data['summary']['total_fixed'])) {
      $fixed = (int) $data['summary']['total_fixed'];
      $total = (int) $data['summary']['total_violations'];
    }

    $report_url = (string) ($data['pdf_report_url'] ?? '');

    return [
      'domain' => (string) ($data['domain'] ?? ''),
      'score' => $score,
      'level' => $level[1],
      'status' => $level[2],
      'violations' => $this->ratio($fixed, $total),
      'alt_text' => $this->altText($alt_count),
      'pages' => [
        'scanned' => (int) ($data['total_scan_pages'] ?? 0),
        'total' => (int) ($data['total_selected_pages'] ?? $data['total_pages'] ?? 0),
      ],
      'last_scan' => (string) ($data['last_scan'] ?? ''),
      'report_url' => preg_match('#^https://#i', $report_url) ? $report_url : '',
    ];
  }

  /**
   * Builds Alt Text Remediated from check-website's alt_count.
   *
   * Only images with a missing alt tag still need work.
   *
   * @param mixed $alt_count
   *   The image counts, when there are any.
   *
   * @return array
   *   The fixed / total ratio.
   */
  protected function altText($alt_count) {
    $count = is_array($alt_count) ? $alt_count : [];
    $images = function ($key) use ($count) {
      return max(0, (int) ($count[$key] ?? 0));
    };

    $fixed = $images('total_decorative_images') + $images('total_update_alt_text') + $images('total_other_images');
    return $this->ratio($fixed, $fixed + $images('total_missing_alt_tag'));
  }

  /**
   * Builds a fixed / total ratio with its percentage.
   *
   * @param int $fixed
   *   The fixed count.
   * @param int $total
   *   The total count.
   *
   * @return array
   *   The keys fixed, total and percentage.
   */
  protected function ratio($fixed, $total) {
    return [
      'fixed' => $fixed,
      'total' => $total,
      'percentage' => $total > 0 ? round($fixed / $total * 100, 2) : 0,
    ];
  }

  /**
   * Posts form fields to a URL and decodes the JSON answer.
   *
   * @param string $url
   *   The endpoint.
   * @param array $fields
   *   The form fields.
   *
   * @return array|null
   *   The decoded JSON (also for 4xx answers with a JSON body), or NULL on a
   *   network or JSON error.
   */
  protected function post($url, array $fields) {
    try {
      $response = $this->httpClient->request('POST', $url, [
        'form_params' => $fields,
        'headers' => [
          'User-Agent' => self::USER_AGENT,
          'Accept' => 'application/json',
        ],
        'timeout' => self::HTTP_TIMEOUT,
        'http_errors' => FALSE,
      ]);
    }
    catch (GuzzleException $e) {
      return NULL;
    }

    $decoded = json_decode((string) $response->getBody(), TRUE);
    return is_array($decoded) ? $decoded : NULL;
  }

}
