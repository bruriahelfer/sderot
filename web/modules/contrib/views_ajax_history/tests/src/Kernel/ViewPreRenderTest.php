<?php

namespace Drupal\Tests\views_ajax_history\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\views\Kernel\ViewsKernelTestBase;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test render view with ajax history enabled.
 *
 * @group views_ajax_history
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class ViewPreRenderTest extends ViewsKernelTestBase {

  /**
   * View id.
   *
   * @var string
   */
  protected string $viewId = 'test_3547913';

  /**
   * Display id.
   *
   * @var string
   */
  protected string $displayId = 'page_1';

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
    $this->installConfig(['views_ajax_history', 'views_ajax_history_test']);
  }

  /**
   * Returns a view configured with AJAX and AJAX history enabled.
   *
   * @param array $extender_options
   *   Options to merge into the ajax_history display extender.
   *
   * @return \Drupal\views\ViewExecutable
   *   The configured and saved view.
   */
  protected function getViewWithAjaxHistory(array $extender_options = []): ViewExecutable {
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);
    $view->displayHandlers->get($this->displayId)->setOption('use_ajax', TRUE);

    $display_extenders = $view->displayHandlers->get($this->displayId)->getOption('display_extenders');
    $display_extenders['ajax_history'] = $extender_options + [
      'enable_history' => TRUE,
      'exclude_args' => '',
    ];
    $view->displayHandlers->get($this->displayId)->setOption('display_extenders', $display_extenders);
    $view->save();

    return $view;
  }

  /**
   * Tests that the AJAX history display extender works correctly.
   */
  public function testViewWithAjaxHistoryPreRender(): void {
    $view = $this->getViewWithAjaxHistory(['exclude_args' => 'excluded_argument']);

    $this->executeView($view);
    $output = $view->render();

    // Ensure that all AJAX history settings set correctly.
    $this->assertNotEmpty($output['#attached']['drupalSettings']['viewsAjaxHistory']['excludeArgs']);
    $this->assertNotEmpty($output['#attached']['drupalSettings']['viewsAjaxHistory']['initialExposedInput']);
    $this->assertEquals(['excluded_argument'], $output['#attached']['drupalSettings']['viewsAjaxHistory']['excludeArgs']);

    $this->assertContains('views_ajax_history/history', $output['#attached']['library']);
    // The legacy procedural hook must not run as well as the OOP hook.
    $this->assertCount(1, array_keys($output['#attached']['library'], 'views_ajax_history/history'));
  }

  /**
   * Tests that no AJAX history attachments are made when history is disabled.
   */
  public function testViewWithAjaxHistoryDisabled(): void {
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);
    $view->displayHandlers->get($this->displayId)->setOption('use_ajax', TRUE);

    $display_extenders = $view->displayHandlers->get($this->displayId)->getOption('display_extenders');
    $display_extenders['ajax_history'] = ['enable_history' => FALSE, 'exclude_args' => ''];
    $view->displayHandlers->get($this->displayId)->setOption('display_extenders', $display_extenders);
    $view->save();

    $this->executeView($view);
    $output = $view->render();

    $this->assertNotContains('views_ajax_history/history', $output['#attached']['library'] ?? []);
    $this->assertArrayNotHasKey('viewsAjaxHistory', $output['#attached']['drupalSettings'] ?? []);
  }

  /**
   * Tests that no AJAX history attachments are made when AJAX is disabled.
   */
  public function testViewWithAjaxDisabledOnDisplay(): void {
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);
    $view->displayHandlers->get($this->displayId)->setOption('use_ajax', FALSE);

    $display_extenders = $view->displayHandlers->get($this->displayId)->getOption('display_extenders');
    $display_extenders['ajax_history'] = ['enable_history' => TRUE, 'exclude_args' => ''];
    $view->displayHandlers->get($this->displayId)->setOption('display_extenders', $display_extenders);
    $view->save();

    $this->executeView($view);
    $output = $view->render();

    $this->assertNotContains('views_ajax_history/history', $output['#attached']['library'] ?? []);
    $this->assertArrayNotHasKey('viewsAjaxHistory', $output['#attached']['drupalSettings'] ?? []);
  }

  /**
   * Tests exclude_args parsing with multi-line values, spaces, and blank lines.
   *
   * Covers the preg_split() and array_filter() logic in
   * views_ajax_history_views_pre_render().
   */
  public function testExcludeArgsMultiLineParsing(): void {
    // Use newlines, surrounding spaces, and a blank line between entries.
    $exclude_args = "first_arg\n  second_arg  \n\nthird_arg";
    $view = $this->getViewWithAjaxHistory(['exclude_args' => $exclude_args]);

    $this->executeView($view);
    $output = $view->render();

    $actual = array_values($output['#attached']['drupalSettings']['viewsAjaxHistory']['excludeArgs']);
    $this->assertSame(['first_arg', 'second_arg', 'third_arg'], $actual);
  }

  /**
   * Tests that initial exposed input is stored under the correct key.
   *
   * Supplies exposed filter values and asserts they are stored under
   * views_dom_id:<id> in the initialExposedInput drupalSettings.
   */
  public function testInitialExposedInputWithValues(): void {
    $view = $this->getViewWithAjaxHistory();

    $this->executeView($view);
    $dom_id = $view->dom_id;

    // Set exposed input after execute so it is available during render's
    // pre_render phase when views_ajax_history_views_pre_render() runs.
    $view->setExposedInput(['status' => '1']);
    $output = $view->render();

    $expected_key = 'views_dom_id:' . $dom_id;
    $initial_input = $output['#attached']['drupalSettings']['viewsAjaxHistory']['initialExposedInput'];
    $this->assertArrayHasKey($expected_key, $initial_input);
    $this->assertSame(['status' => '1'], $initial_input[$expected_key]);
  }

  /**
   * Tests that hook_help() returns the module's help text.
   */
  public function testHelp(): void {
    $help = \Drupal::moduleHandler()->invoke('views_ajax_history', 'help', [
      'help.page.views_ajax_history',
      \Drupal::routeMatch(),
    ]);
    $this->assertStringContainsString('Views AJAX History project pages', (string) $help);
  }

  /**
   * Tests the procedural hooks used on Drupal versions without OOP hooks.
   */
  public function testLegacyHooksDelegateToHooksClass(): void {
    $this->assertStringContainsString('Views AJAX History project pages', (string) views_ajax_history_help('help.page.views_ajax_history', \Drupal::routeMatch()));

    $view = $this->getViewWithAjaxHistory();
    $this->executeView($view);
    $view->element['#attached'] = [];
    views_ajax_history_views_pre_render($view);
    $this->assertContains('views_ajax_history/history', $view->element['#attached']['library']);
  }

}
