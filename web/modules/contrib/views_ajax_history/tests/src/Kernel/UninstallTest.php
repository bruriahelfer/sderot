<?php

declare(strict_types=1);

namespace Drupal\Tests\views_ajax_history\Kernel;

use Drupal\Tests\views\Kernel\ViewsKernelTestBase;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that uninstalling the module removes its settings from views.
 *
 * @group views_ajax_history
 *
 * @see https://www.drupal.org/project/views_ajax_history/issues/3374112
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class UninstallTest extends ViewsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'views_ajax_history',
    'views_ajax_history_test',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp($import_test_views = TRUE): void {
    parent::setUp();

    $this->installEntitySchema('node');
    // Uninstalling modules clears user data.
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['views_ajax_history', 'views_ajax_history_test']);

    // Copy the test view, so it outlives the test module being uninstalled.
    $data = $this->config('views.view.test_3547913')->getRawData();
    $data['id'] = 'test_uninstall';
    unset($data['uuid']);
    $this->config('views.view.test_uninstall')->setData($data)->save();
    $this->container->get('module_installer')->uninstall(['views_ajax_history_test']);
  }

  /**
   * Tests that the display extender settings are removed on uninstall.
   */
  public function testUninstallRemovesDisplayExtenderSettings(): void {
    $this->assertArrayHasKey('ajax_history', $this->config('views.view.test_uninstall')->get('display.page_1.display_options.display_extenders'));

    $this->container->get('module_installer')->uninstall(['views_ajax_history']);

    $this->assertNotContains('ajax_history', $this->config('views.settings')->get('display_extenders'));
    $display_extenders = $this->config('views.view.test_uninstall')->get('display.page_1.display_options.display_extenders');
    $this->assertIsArray($display_extenders);
    $this->assertArrayNotHasKey('ajax_history', $display_extenders);

    // The view still works.
    $view = Views::getView('test_uninstall');
    $this->assertTrue($view->setDisplay('page_1'));
    $this->assertTrue($view->execute());
  }

  /**
   * Tests that views are left alone when uninstalling during a config sync.
   */
  public function testUninstallDuringSyncKeepsViews(): void {
    \Drupal::moduleHandler()->loadInclude('views_ajax_history', 'install');
    views_ajax_history_uninstall(TRUE);

    $this->assertArrayHasKey('ajax_history', $this->config('views.view.test_uninstall')->get('display.page_1.display_options.display_extenders'));
  }

}
