<?php

declare(strict_types=1);

namespace Drupal\Tests\gin_toolbar\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\gin_toolbar\Render\Element\GinToolbar;
use Drupal\toolbar\Controller\ToolbarController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the toolbar alterations of Gin Toolbar.
 *
 * @group gin_toolbar
 */
#[Group('gin_toolbar')]
#[RunTestsInSeparateProcesses]
final class GinToolbarToolbarAlterTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'toolbar', 'gin_toolbar'];

  /**
   * Tests the pre render callbacks of the administration tray.
   *
   * Gin Toolbar replaces the callbacks that build the administration menu,
   * those of core and of Admin Toolbar, and keeps all other callbacks.
   */
  public function testAdministrationTrayPreRender(): void {
    $this->installEntitySchema('user');
    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->setUpCurrentUser([], ['access toolbar']);

    $unrelated = static fn (array $element): array => $element;
    $items = [
      'administration' => [
        'tray' => [
          'toolbar_administration' => [
            '#pre_render' => [
              [ToolbarController::class, 'preRenderAdministrationTray'],
              $unrelated,
              // The callback is only compared, so Admin Toolbar doesn't need to
              // be installed.
              // @phpstan-ignore renderCallback.nonCallableCallback
              'Drupal\admin_toolbar\Render\Element\AdminToolbar::preRenderTray',
            ],
          ],
        ],
      ],
    ];
    $this->container->get('module_handler')->alter('toolbar', $items);

    $this->assertSame([
      [GinToolbar::class, 'preRenderTray'],
      $unrelated,
    ], $items['administration']['tray']['toolbar_administration']['#pre_render']);
  }

}
