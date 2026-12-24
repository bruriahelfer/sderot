<?php

namespace Drupal\ckeditor_media_embed;

use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Core\Asset\Exception\InvalidLibraryFileException;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * The AssetManager facade for managing CKEditor plugins.
 */
class AssetManager {
  /**
   * Drupal\ckeditor_media_embed\libraryVersion definition.
   *
   * @var string
   */
  private static $libraryVersion = '4.5.x';

  /**
   * Drupal\ckeditor_media_embed\packageName definition.
   *
   * @var string
   */
  private static $packageName = '@ckeditor/ckeditor5-media-embed';

  /**
   * Drupal\ckeditor_media_embed\packagePrefix definition.
   *
   * @var string
   */
  private static $packagePrefix = 'ckeditor5-media-embed';

  /**
   * Drupal\ckeditor_media_embed\ckeditorName definition.
   *
   * @var string
   */
  private static $ckeditorName = 'ckeditor5';

  /**
   * Retrieve a list of all plugins to install.
   *
   * @return array
   *   An array of CKEditor plugin names that will be installed.
   */
  public static function getPlugins($version = '') {
    if (empty($version)) {
      $version = self::$libraryVersion;
    }

    $plugins = [
      'media-embed',
    ];

    return $plugins;
  }

  /**
   * Retrieve the install status of all CKEditor plugins.
   */
  public static function getPluginsInstallStatuses($version = '') {
    $plugin_statuses = [];

    foreach (self::getPlugins($version) as $plugin_name) {
      $plugin_statuses[$plugin_name] = self::pluginIsInstalled($plugin_name);
    }

    return $plugin_statuses;
  }

  /**
   * Determine if all our CKEditor plugins are installed.
   *
   * @return bool
   *   Returns TRUE if all of our CKEditor plugins are installed and FALSE
   *   otherwise.
   */
  public static function pluginsAreInstalled($version = '') {
    $installed = TRUE;

    foreach (self::getPlugins($version) as $plugin_name) {
      if (!self::pluginIsInstalled($plugin_name)) {
        $installed = FALSE;
      }
    }

    return $installed;
  }

  /**
   * Determine if the specified plugin is installed.
   *
   * @param string $plugin_name
   *   The name of the plugin to check installation.
   *
   * @return bool
   *   Returns TRUE if the specified CKEditor plugin is installed and FALSE
   *   otherwise.
   */
  public static function pluginIsInstalled($plugin_name) {
    $is_installed = FALSE;

    $library_plugin_path = self::getCKEditorLibraryPluginDirectory() . $plugin_name;
    if (is_dir($library_plugin_path) && is_file($library_plugin_path . '/build/' . $plugin_name . '.js')) {
      $is_installed = TRUE;
    }

    return $is_installed;
  }

  /**
   * Retrieve version number of the currently installed CKEditor.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $library_discovery
   *   The library discovery service to use for retrieving information about
   *   the CKeditor library.
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The config factory service to use for retrieving configuration
   *   information about CKeditor Media Embed.
   * @param string $path
   *   The path to the library yml file, from the root. Defaults to 'core'.
   * @param string $extension
   *   The extension type of the library file. Defaults to 'core'.
   *
   * @return string
   *   The version number of the currently installed CKEditor.
   */
  // @codingStandardsIgnoreLine
  public static function getCKEditorVersion(LibraryDiscoveryInterface $library_discovery, ConfigFactory $config_factory, $path = 'core', $extension = 'core') {
    $config_version = $config_factory->get('ckeditor_media_embed.settings')->get('ckeditor_version');
    if (!empty($config_version)) {
      return $config_version;
    }

    $parsed_version = self::parseForCoreCKEditorVersion($path, $extension);
    return empty($parsed_version) ? self::$libraryVersion : $parsed_version;
  }

  /**
   * Retrieve the currently installed version of the CKEditor plugins.
   *
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The config factory service to use for retrieving configuration settings.
   *
   * @return string
   *   The version number of the currently installed CKEditor plugins.
   */
  public static function getPluginsInstalledVersion(ConfigFactory $config_factory) {
    return $config_factory->get('ckeditor_media_embed.settings')->get('plugins_version_installed');
  }

  /**
   * Get the plugins version.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $library_discovery
   *   The library discovery service to use for retrieving information about
   *   the CKeditor library.
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The config factory service to use for retrieving configuration
   *   information about CKeditor Media Embed.
   * @param string $path
   *   The path to the library yml file, from the root. Defaults to 'core'.
   * @param string $extension
   *   The extension type of the library file. Defaults to 'core'.
   *
   * @return string
   *   The version number of the currently installed CKEditor plugins or if not
   *   installed the version of the installed CKEditor.
   */
  public static function getPluginsVersion(LibraryDiscoveryInterface $library_discovery, ConfigFactory $config_factory, $path = 'core', $extension = 'core') {
    $version = self::getPluginsInstalledVersion($config_factory);

    if (empty($version)) {
      $version = self::getCKEditorVersion($library_discovery, $config_factory);
    }

    return $version;
  }

  /**
   * Parse the core libraries to get the current version of CKEditor.
   *
   * @param string $path
   *   The path to the library from the root.
   * @param string $extension
   *   The extension type of the library.
   *
   * @return string
   *   Core's version of CKEditor.
   *
   * @see \Drupal\Core\Asset\LibraryDiscoveryParser::parseLibraryInfo()
   */
  // @codingStandardsIgnoreLine
  protected static function parseForCoreCKEditorVersion($path, $extension){
    $version = '';
    $libraries = [];

    $library_file = \Drupal::root() . '/' . $path . '/' . $extension . '.libraries.yml';
    if (file_exists($library_file)) {
      try {
        $libraries = Yaml::decode(file_get_contents($library_file));

        if (!empty($libraries[self::$ckeditorName]['version'])) {
          $version = $libraries[self::$ckeditorName]['version'];

          $version_extra_position = strpos($libraries[self::$ckeditorName]['version'], '+');
          if ($version_extra_position > 0) {
            $version = substr($version, 0, $version_extra_position);
          }
        }
      }
      catch (InvalidDataTypeException $e) {
        // Rethrow a more helpful exception to provide context.
        throw new InvalidLibraryFileException(sprintf('Invalid library definition in %s: %s', $library_file, $e->getMessage()), 0, $e);
      }
    }

    return $version;
  }

  /**
   * Retrieve the path of the CKEditor plugins for use in a library definition.
   *
   * The path is root-relative: in a library definition a leading slash means
   * "relative to the Drupal root", and core adds the base path when it renders
   * the asset. It must not depend on the current request, because the library
   * definitions are cached: a cache rebuilt from Drush would otherwise store a
   * host such as http://localhost for every later web request.
   *
   * @return string
   *   The root-relative path to the CKEditor plugins.
   */
  // @codingStandardsIgnoreLine
  public static function getCKEditorLibraryPluginPath() {
    return '/libraries/' . self::$ckeditorName . '/plugins/';
  }

  /**
   * Retrieve the system directory of the CKEditor plugins.
   *
   * The plugin directory is used with commands and absolute system path.
   *
   * @return string
   *   The directory to the CKEditor plugins for use in a with commands and
   *   absolute system paths.
   */
  // @codingStandardsIgnoreLine
  public static function getCKEditorLibraryPluginDirectory() {
    return \Drupal::root() . '/libraries/' . self::$ckeditorName . '/plugins/';
  }

  /**
   * Retrieve the URL of the source package metadata.
   *
   * @param string $version
   *   The version of the CKEditor source package.
   *
   * @return string
   *   The absolute URL to the source package metadata.
   */
  // @codingStandardsIgnoreLine
  public static function getNPMRegistryPackageUrl($version) {
    return 'https://registry.npmjs.org/' . self::$packageName . '/' . $version;
  }

  /**
   * Retrieve the source CKEditor package name based on the package version.
   *
   * @param string $version
   *   The version of the CKEditor source package.
   */
  // @codingStandardsIgnoreLine
  public static function getCKEditorDevFullPackageName($version) {
    return self::$packagePrefix . '-' . $version;
  }

  /**
   * Retrieve the install instructions message.
   *
   * @param bool $prefix
   *   (Optional) Determine if the prefix should be prepended to the install
   *   message. Defaults to true.
   * @param bool $update
   *   (Optional) Give the update instructions instead. Defaults to false.
   *
   * @return string|\Drupal\Component\Render\MarkupInterface
   *   A safe string representation of the install instructions.
   */
  public static function getInstallInstructions($prefix = TRUE, $update = FALSE) {
    $message_prefix = '';

    if ($prefix) {
      $message_prefix = new TranslatableMarkup('The required CKEditor plugs are missing.');
    }

    return Markup::create((string) new TranslatableMarkup('@prefix To :op the CKEditor plugins run <strong><code>drush ckeditor_media_embed::op</code></strong> if you have <a href=":drush" target="_blank">Drush</a> installed. Otherwise, please see the <a href=":project_page" target="_blank">installation instructions</a> on the page for additional :op methods.',
      [
        ':op' => $update ? 'update' : 'install',
        ':drush' => Url::fromUri('https://drush.org/', ['absolute' => TRUE])->toString(),
        ':project_page' => Url::fromUri('https://www.drupal.org/project/ckeditor_media_embed', [
          'absolute' => TRUE,
          'fragment' => 'ckeditor-media-embed--install',
        ])->toString(),
        '@prefix' => $message_prefix,
      ]
    ));
  }

}
