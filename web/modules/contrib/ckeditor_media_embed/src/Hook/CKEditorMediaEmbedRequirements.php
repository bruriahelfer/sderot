<?php

namespace Drupal\ckeditor_media_embed\Hook;

use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ckeditor_media_embed\AssetManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Requirements for the CKEditor Media Embed module.
 */
class CKEditorMediaEmbedRequirements implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * Constructs the requirements.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   The library discovery service.
   * @param \Drupal\Core\Config\ConfigFactory $configFactory
   *   The config factory.
   */
  public function __construct(
    #[Autowire(service: 'library.discovery')]
    protected LibraryDiscoveryInterface $libraryDiscovery,
    #[Autowire(service: 'config.factory')]
    protected ConfigFactory $configFactory,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $requirements = [];

    $version = AssetManager::getPluginsVersion($this->libraryDiscovery, $this->configFactory);
    $plugin_statuses = AssetManager::getPluginsInstallStatuses($version);
    $installed_plugins = array_filter($plugin_statuses);
    $missing_plugins = array_filter($plugin_statuses, function ($is_installed) {
      return !$is_installed;
    });

    $mixed_version = ($version != AssetManager::getCKEditorVersion($this->libraryDiscovery, $this->configFactory));

    $has_error = !empty($missing_plugins) || $mixed_version ? TRUE : FALSE;

    $value = $this->t('Installed');
    if (!empty($missing_plugins)) {
      $value = $this->t('Missing plugins');
    }
    elseif ($mixed_version) {
      $value = $this->t('Mixed versions');
    }

    $requirements["ckeditor_media_embed"] = [
      'title' => 'CKEditor Media Embed plugin',
      'value' => $value,
      'description' => $this->buildDescription($installed_plugins, $missing_plugins, $mixed_version),
      'severity' => $this->severity($has_error),
    ];

    return $requirements;
  }

  /**
   * Retrieve the requirements description.
   *
   * @param array $installed_plugins
   *   An array of our CKEditor plugins that are installed.
   * @param array $missing_plugins
   *   An array of our CKEditor plugins that are missing.
   * @param bool $mixed_version
   *   Determines if we should show the mixed version message.
   *
   * @return string|\Drupal\Component\Render\MarkupInterface
   *   A safe string representation of the requirements description.
   */
  protected function buildDescription(array $installed_plugins, array $missing_plugins, $mixed_version) {
    $description = '';

    if (!empty($missing_plugins)) {
      $description .= $this->t('The following CKEditor plugins are missing: <strong>%plugins</strong>.', ['%plugins' => implode(', ', array_keys($missing_plugins))]) . '<br />';
      $description .= AssetManager::getInstallInstructions(FALSE) . '<br />';
    }

    if (!empty($installed_plugins)) {
      $description .= $this->t('The following CKEditor plugins are installed: %plugins.', ['%plugins' => implode(', ', array_keys($installed_plugins))]) . '<br />';
    }

    if (empty($missing_plugins)) {
      if ($mixed_version) {
        $description .= $this->t('The installed CKEditor plugins have a different version than the installed CKEditor. Please consider updating the plugins.') . '<br />';
        $description .= AssetManager::getInstallInstructions(FALSE, TRUE) . '<br />';
      }

      $installed_plugin_versions = AssetManager::getPluginsInstalledVersion($this->configFactory);
      if (!empty($installed_plugin_versions)) {
        $description .= $this->t('Installed plugins version: @version', ['@version' => $installed_plugin_versions]) . '<br />';
      }
    }

    $description .= $this->t('CKEditor version: @version', ['@version' => AssetManager::getCKEditorVersion($this->libraryDiscovery, $this->configFactory)]);

    return Markup::create($description);
  }

  /**
   * The requirement severity, on every supported Drupal core.
   *
   * @param bool $has_error
   *   Whether the requirement is not met.
   *
   * @return mixed
   *   A RequirementSeverity case from Drupal 11.2, the matching integer
   *   constant before that.
   */
  protected function severity(bool $has_error) {
    if (enum_exists(RequirementSeverity::class)) {
      return $has_error ? RequirementSeverity::Error : RequirementSeverity::Info;
    }
    return constant($has_error ? 'REQUIREMENT_ERROR' : 'REQUIREMENT_INFO');
  }

}
