<?php

declare(strict_types=1);

namespace Drupal\Tests\views_ajax_history\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// cspell:ignore Brien
/**
 * Tests the encoding of the query string written to the address bar.
 *
 * Drupal builds query strings with UrlHelper::buildQuery(), which uses
 * rawurlencode() so the result is a valid RFC 3986 URL. Every URL this module
 * produces has to keep that shape, so that an AJAX exposed form submit,
 * a pager click and a server rendered link all agree.
 *
 * The URL is written by cleanURL() via history.pushState(). Core's
 * setBrowserUrl command is removed for views using this module.
 *
 * @group views_ajax_history
 *
 * @see https://www.drupal.org/project/views_ajax_history/issues/3613938
 * @see \Drupal\views_ajax_history\EventSubscriber\RemoveCoreBrowserUrlSubscriber
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class AjaxHistoryUrlEncodingTest extends WebDriverTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * View id.
   */
  protected string $viewId = 'test_url_encoding';

  /**
   * Display id.
   */
  protected string $displayId = 'page_1';

  /**
   * Path of the test view's page display.
   */
  protected string $viewPath = '/test-url-encoding';

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'views',
    'views_ajax_history',
    'views_ajax_history_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createContentType(['type' => 'page', 'name' => 'Page']);
    $this->createNode(['type' => 'page', 'title' => 'STATE OF NEW JERSEY']);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
  }

  /**
   * Tests that a value with spaces keeps Drupal's RFC 3986 encoding.
   *
   * @dataProvider excludeArgsCases
   */
  #[DataProvider('excludeArgsCases')]
  public function testSpacesKeepCoreEncoding(string $exclude_args): void {
    $this->setExcludeArgs($exclude_args);

    $this->submitExposedFilter('STATE OF NEW JERSEY');

    $this->assertSession()->addressEquals($this->viewPath . '?title=STATE%20OF%20NEW%20JERSEY');
  }

  /**
   * Tests the characters where the module's encoder disagreed with Drupal's.
   *
   * The encodeURIComponent() function leaves ! ' ( ) * as literal characters,
   * while rawurlencode() escapes all five. The tilde has to survive
   * unescaped, since RFC 3986 lists it as unreserved and Drupal does not
   * escape it either. The ampersand is included to confirm that a separator
   * inside a value is not mistaken for a separator between pairs. Slashes
   * stay unescaped in values, as UrlHelper::buildQuery() decodes them.
   *
   * @dataProvider excludeArgsCases
   */
  #[DataProvider('excludeArgsCases')]
  public function testSpecialCharactersKeepCoreEncoding(string $exclude_args): void {
    $this->setExcludeArgs($exclude_args);

    $this->submitExposedFilter("O'Brien & Sons (NJ/NY) ~ 100%*");

    $this->assertSession()->addressEquals(
      $this->viewPath . '?title=O%27Brien%20%26%20Sons%20%28NJ/NY%29%20~%20100%25%2A'
    );
  }

  /**
   * Tests that the URL does not depend on whether exclude_args is configured.
   *
   * The setBrowserUrl override used to re-encode the URL as form data when
   * exclude_args was configured, producing "+" instead of %20.
   */
  public function testUrlIsIndependentOfExcludeArgs(): void {
    $this->setExcludeArgs('');
    $this->submitExposedFilter('STATE OF NEW JERSEY');
    $without = $this->getSession()->getCurrentUrl();

    $this->setExcludeArgs('some_unrelated_arg');
    $this->submitExposedFilter('STATE OF NEW JERSEY');
    $with = $this->getSession()->getCurrentUrl();

    $this->assertSame($without, $with);
  }

  /**
   * Tests that the URL cleanURL() pushes matches Drupal's encoding.
   */
  public function testPushedUrlMatchesCoreEncoding(): void {
    $this->drupalGet($this->viewPath);
    $this->assertSession()->fieldExists('title');

    $this->getSession()->executeScript(<<<'JS'
      window.viewsAjaxHistoryPushedUrls = [];
      var pushState = window.history.pushState;
      window.history.pushState = function (state, title, url) {
        window.viewsAjaxHistoryPushedUrls.push(String(url));
        return pushState.apply(window.history, arguments);
      };
    JS);

    $page = $this->getSession()->getPage();
    $page->fillField('title', "O'Brien & Sons (NJ/NY) ~ 100%*");
    $page->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    $pushed = $this->getSession()->evaluateScript('return window.viewsAjaxHistoryPushedUrls;');
    $this->assertNotEmpty($pushed, 'cleanURL() never pushed a history entry.');
    $this->assertStringEndsWith(
      '?title=O%27Brien%20%26%20Sons%20%28NJ/NY%29%20~%20100%25%2A',
      end($pushed)
    );
  }

  /**
   * Tests that excluded arguments are still stripped from the URL.
   *
   * Guards the exclusion behavior added in #3574963, which shares the code
   * path that decides the encoding.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3574963
   */
  public function testExcludedArgumentsAreRemoved(): void {
    $this->setExcludeArgs('tracking_id');

    $this->submitExposedFilter(
      'STATE OF NEW JERSEY',
      ['tracking_id' => 'abc 123', 'keep_me' => 'yes']
    );

    // The excluded parameter is gone and the surviving ones keep Drupal's
    // encoding.
    $this->assertSession()->addressEquals(
      $this->viewPath . '?title=STATE%20OF%20NEW%20JERSEY&keep_me=yes'
    );
  }

  /**
   * Tests that a "+" typed into the filter is kept.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3623095
   */
  public function testPlusSignsAreKept(): void {
    $this->submitExposedFilter('C++ 1+1');

    $this->assertSession()->addressEquals($this->viewPath . '?title=C%2B%2B%201%2B1');
  }

  /**
   * Tests that an already-encoded viewArgs value is not encoded again.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3623095
   */
  public function testEncodedViewArgsValueIsNotReEncoded(): void {
    // cleanURL() only writes parameters already in the URL.
    $this->drupalGet($this->viewPath, ['query' => ['title' => 'A, B']]);

    // Simulate viewArgs already holding a percent-encoded value, as happens
    // once it has round-tripped through cleanURL() before.
    $search = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var options = {
          data: {view_name: 'test_url_encoding', title: 'A%2C%20B'},
          url: '/views/ajax',
        };
        Drupal.Ajax.prototype.beforeSubmit.call({}, [], jQuery('<form></form>'), options);
        return window.location.search;
      })();
    JS);

    $this->assertSame('?title=A%2C%20B', $search);
  }

  /**
   * Provides exclude_args settings that must produce the same URL.
   */
  public static function excludeArgsCases(): array {
    return [
      'without exclude_args' => ['exclude_args' => ''],
      'with exclude_args' => ['exclude_args' => 'some_unrelated_arg'],
    ];
  }

  /**
   * Sets the ajax_history extender's exclude_args on the view's page display.
   */
  protected function setExcludeArgs(string $exclude_args): void {
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);
    $display = $view->displayHandlers->get($this->displayId);

    $display_extenders = $display->getOption('display_extenders');
    $display_extenders['ajax_history']['exclude_args'] = $exclude_args;
    $display->setOption('display_extenders', $display_extenders);

    $view->save();
  }

  /**
   * Types a value into the exposed "Title" filter and submits it over AJAX.
   *
   * The view is loaded with $query first, so that those parameters are part
   * of the URL the server sends back and can be asserted on.
   *
   * Returns once the AJAX request and all of its commands have finished.
   */
  protected function submitExposedFilter(string $value, array $query = []): void {
    $this->drupalGet($this->viewPath, $query ? ['query' => $query] : []);
    $this->assertSession()->fieldExists('title');

    $page = $this->getSession()->getPage();
    $page->fillField('title', $value);
    $page->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
  }

}
