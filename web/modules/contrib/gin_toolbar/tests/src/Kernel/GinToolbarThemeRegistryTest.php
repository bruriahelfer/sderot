<?php

declare(strict_types=1);

namespace Drupal\Tests\gin_toolbar\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the theme registry changes of Gin Toolbar.
 *
 * @group gin_toolbar
 */
#[Group('gin_toolbar')]
#[RunTestsInSeparateProcesses]
final class GinToolbarThemeRegistryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'toolbar', 'gin_toolbar'];

  /**
   * Tests the navigation template on a theme that overrides it.
   *
   * Stable 9 has its own navigation.html.twig since Drupal 11.3, so the
   * registry entry of themes based on it points at that template name. The
   * test theme ships the same template.
   */
  public function testNavigationTemplateOnOverridingTheme(): void {
    $this->container->get('theme_installer')->install(['gin_toolbar_test_theme']);
    $this->config('system.theme')->set('default', 'gin_toolbar_test_theme')->save();

    $registry = $this->container->get('theme.registry')->getRuntime();
    $navigation = $registry->get('navigation');

    $module_path = $this->container->get('extension.list.module')->getPath('gin_toolbar');
    $this->assertSame($module_path . '/templates', $navigation['path']);
    $this->assertSame('navigation/navigation--gin', $navigation['template']);
    $this->assertFileExists($navigation['path'] . '/' . $navigation['template'] . '.html.twig');
  }

}
