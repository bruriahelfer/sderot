<?php

namespace Drupal\Tests\views_ajax_history\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\Tests\BrowserTestBase;
use Drupal\views\Views;

/**
 * Test ajax history view functional.
 *
 * @group views_ajax_history
 */
#[Group('views_ajax_history')]
#[RunTestsInSeparateProcesses]
class AjaxHistoryOnViewUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'views_ajax_history',
    'views_ajax_history_test',
    'views',
    'views_ui',
  ];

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
  protected function setUp(): void {
    parent::setUp();

    $admin = $this->drupalCreateUser([], NULL, TRUE);
    $this->drupalLogin($admin);
  }

  /**
   * Tests enabling ajax history through View UI.
   *
   * @dataProvider useAjaxParamsCases
   */
  #[DataProvider('useAjaxParamsCases')]
  public function testAjaxHistoryPluginOnViewUi(bool $use_ajax): void {
    $this->drupalGet("/admin/structure/views/view/{$this->viewId}/edit/{$this->displayId}");

    // The selector #views-page-1-use-ajax is coupled to Views UI markup: the
    // button ID is generated from the view machine name and display ID.
    $this->click('#views-page-1-use-ajax');
    $this->assertSession()->fieldExists('enable_history');
    $this->submitForm([
      'use_ajax' => $use_ajax,
      'enable_history' => TRUE,
      'exclude_args' => 'test',
    ], 'Apply');
    $this->submitForm([], 'Save');

    // Load view with last changes.
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);

    $display_extenders = $view->displayHandlers->get($this->displayId)->getOption('display_extenders');

    // Ensure that settings applied successfully.
    $this->assertNotEmpty($display_extenders['ajax_history']);
    $use_ajax ?
      $this->assertTrue($display_extenders['ajax_history']['enable_history']) :
      $this->assertFalse($display_extenders['ajax_history']['enable_history']);
    $this->assertSame('test', $display_extenders['ajax_history']['exclude_args']);
  }

  /**
   * Provides test cases with enabled and disabled AJAX.
   */
  public static function useAjaxParamsCases(): array {
    return [
      'with ajax enabled' => ['use_ajax' => TRUE],
      'with ajax disabled' => ['use_ajax' => FALSE],
    ];
  }

}
