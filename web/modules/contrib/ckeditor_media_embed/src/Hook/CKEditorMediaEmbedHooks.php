<?php

namespace Drupal\ckeditor_media_embed\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ckeditor_media_embed\AssetManager;
use Drupal\ckeditor_media_embed\EmbedInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for the CKEditor Media Embed module.
 */
class CKEditorMediaEmbedHooks implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * Constructs the hook implementations.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   The library discovery service.
   * @param \Drupal\Core\Config\ConfigFactory $configFactory
   *   The config factory.
   * @param \Drupal\ckeditor_media_embed\EmbedInterface $embed
   *   The CKEditor Media Embed service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger channel.
   */
  public function __construct(
    #[Autowire(service: 'library.discovery')]
    protected LibraryDiscoveryInterface $libraryDiscovery,
    #[Autowire(service: 'config.factory')]
    protected ConfigFactory $configFactory,
    #[Autowire(service: 'ckeditor_media_embed')]
    protected EmbedInterface $embed,
    #[Autowire(service: 'logger.channel.ckeditor_media_embed')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.ckeditor_media_embed':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>';
        $output .= $this->t('The CKEditor Media Embed module adds support for CKEditor plugin <a href=":embed" target="_blank">Media Embed</a> to Drupal core\'s CKEditor.',
        [
          ':embed' => 'https://ckeditor.com/docs/ckeditor5/latest/features/media-embed.html',
        ]);
        $output .= '</p>';
        $output .= '<h3>' . $this->t('Uses') . '</h3>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Embed media resources') . '</dt>';
        $output .= '<dd>' . $this->t('During content creation the author may add embed resources (videos, images, tweets, etc.) hosted by other services (called the "content providers") in content via CKEditor. By default the plugin uses the <a href=":iframely" target="_blank">Iframely</a> proxy service which supports over <a href=":providers" target="blank">1715 content providers</a> such as Youtube, Vimeo, Twitter, Instagram, Imgur, GitHub, and Google Maps.', [
          ':iframely' => 'https://iframely.com/',
          ':providers' => 'https://iframely.com/domains',
        ]) . '</dd>';
        $output .= '</dl>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Media resource field') . '</dt>';
        $output .= '<dd>' . $this->t('Provides a link field formatter that will render the link using the configured oembed media provider.') . '</dd>';
        $output .= '</dl>';
        $output .= '<h3>' . $this->t('Provider') . '</h3>';
        $output .= '<p>' . $this->t('Only a single provider may be configured at a time, however, it is recommended to use a proxy service like <a href=":iframely" target="_blank">Iframely</a> or <a href=":noembed" target="_blank">Noembed</a> so that many different media providers can be supported. You may also use a specific media provider so the embeds are limited to the embed types it supports.', [
          ':iframely' => 'https://iframely.com/',
          ':noembed' => 'https://noembed.com/',
        ]) . '</p>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Provider URL') . '</dt>';
        $output .= '<dd>' . $this->t('The service provider is configured on the @settings_link.', ['@settings_link' => $this->embed->getSettingsLink()]) . '</dd>';
        $output .= '<dd>' . $this->t('The service provider is configured using a single url as the provider with a <code>{url}</code> and <code>{callback}</code> token.') . '</dd>';
        $output .= '<dd><ul>';
        $output .= '<li><code>{url}</code> - ' . $this->t('Token will be replaced during the request with the correct requested url, e.g. https://twitter.com/ckeditor/status/401373919157821441.') . '</li>';
        $output .= '<li><code>{callback}</code> - ' . $this->t('Token will be replaced during the request with the correct globally available callback used for JSONP requests.') . '</li>';
        $output .= '</ul></dd>';
        $output .= '<dt>' . $this->t('Service provider URL examples') . '</dt>';
        $output .= '<dd>' . $this->t('<a href=":url" target="_blank">Iframely</a> - <code>//iframe.ly/api/oembed?url={url}&callback={callback}&api_key=MyAPITOKEN</code>', [':url' => 'https://iframely.com/']) . '</dd>';
        $output .= '<dd>' . $this->t('<a href=":url" target="_blank">Noembed</a> - <code>//noembed.com/embed?url={url}&callback={callback}</code>', [':url' => 'https://noembed.com/']) . '</dd>';
        $output .= '<dd>' . $this->t('<a href=":url" target="_blank">embed.ly</a> - <code>//api.embed.ly/1/oembed?url={url}&callback={callback}&key=MYAPITOKEN</code>', [':url' => 'http://embed.ly/']) . '</dd>';
        $output .= '<dd>' . $this->t('Many <a href=":url">others</a>', [':url' => 'http://oembed.com/#section7.1']) . '</dd>';
        $output .= '</dl>';
        $output .= '<dl>';
        $output .= '<h3>' . $this->t('Media Embed') . '</h3>';
        $output .= '<dt>' . $this->t('Working principle') . '</dt>';
        $output .= '<dd>' . $this->t('Inserts the <code>&lt;oembed&gt;</code> tag into the field and is saved to the database instead of the embed HTML. We use a filter to transform the <code>&lt;oembed&gt;</code> tag to the media embed html on render.<br />
        <strong>In order to use the Media Embed the "Convert Oembed tags to media embeds" filter must be enabled on the text format that uses it.</strong>') . '</dd>';
        $output .= '<h3>' . $this->t('Changing the CKEditor Version') . '</h3>';
        $output .= '<p>' . $this->t('By default, when running "drush ckeditor_media_embed:install" to download the required plugins, the Drupal Core CKEditor version is parsed for and used. If you wish to use a different version of CKEditor, you can change the version by running "drush config-edit" with Drush, selecting ckeditor_media_embed.settings, and changing the ckeditor_version key to the version you would like to use. Be sure to run "drush ckeditor_media_embed:install" again to actually download the new plugins.') . '</p>';
        $output .= '</dl>';
        return $output;
    }
  }

  /**
   * Implements hook_ckeditor_plugin_info_alter().
   */
  #[Hook('ckeditor_plugin_info_alter')]
  public function ckeditorPluginInfoAlter(array &$plugins) {
    $version = AssetManager::getPluginsVersion($this->libraryDiscovery, $this->configFactory);
    $plugin_statuses = AssetManager::getPluginsInstallStatuses($version);

    $all_installed = array_reduce($plugin_statuses, function ($acc, $plugin_status) {
      if ($acc && $plugin_status == FALSE) {
        $acc = $plugin_status;
      }

      return $acc;
    }, TRUE);

    $uninstalled_plugins = [];
    foreach ($plugin_statuses as $plugin_name => $is_installed) {
      if (!$all_installed && !empty($plugins[$plugin_name])) {
        unset($plugins[$plugin_name]);
      }

      if (!$is_installed) {
        $uninstalled_plugins[] = $plugin_name;
      }
    }

    if (!$all_installed) {
      $this->logger->error('The following plugins are missing: @uninstalled_plugins. <br />@install_message', [
        '@uninstalled_plugins' => implode(', ', $uninstalled_plugins),
        '@install_message' => AssetManager::getInstallInstructions(FALSE),
      ]);
    }
  }

  /**
   * Implements hook_library_info_build().
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild() {
    $packageVersion = AssetManager::getCKEditorVersion($this->libraryDiscovery, $this->configFactory);

    $libraries = [];
    foreach (AssetManager::getPlugins($packageVersion) as $plugin) {
      $libraries[$plugin] = [
        'dependencies' => [
          'core/ckeditor5',
        ],
        'js' => [
          AssetManager::getCKEditorLibraryPluginPath() . $plugin . '/build/' . $plugin . '.js' => [
            'preprocess' => FALSE,
            'minified' => TRUE,
          ],
        ],
      ];
    }

    $libraries['ckeditor_media_embed.admin'] = [
      'css' => [
        'theme' => [
          'css/ckeditor_media_embed.admin.css' => [],
        ],
      ],
    ];

    return $libraries;
  }

  /**
   * Implements hook_ckeditor_media_embed_object_alter().
   */
  #[Hook('ckeditor_media_embed_object_alter')]
  public function ckeditorMediaEmbedObjectAlter(&$embed) {
    $title_exists = (
    !empty($embed->title)
    && $title = Html::escape($embed->title)
    );

    if ($title_exists && !empty($embed->html)) {
      $document = Html::load(trim($embed->html));
      $iframes = $document->getElementsByTagName('iframe');
      foreach ($iframes as $iframe) {
        $iframe->setAttribute('title', $title);
      }

      $embed->html = Html::serialize($document);
    }
  }

}
