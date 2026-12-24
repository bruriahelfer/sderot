<?php

declare(strict_types=1);

namespace Drupal\Tests\views_ajax_history\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\views\Ajax\SetBrowserUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests views_ajax_history.js behavior in a real browser.
 *
 * @group views_ajax_history
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class AjaxHistoryJavascriptTest extends WebDriverTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'views_ajax_history',
    'views_ajax_history_test',
    'node',
    'views',
  ];

  /**
   * The path of the test view's page display.
   */
  protected const VIEW_PATH = 'test-3547913';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createContentType(['type' => 'page']);
    // Give the creation-date sort a stable order across pager requests.
    $this->createNode(['title' => 'Alpha Node', 'type' => 'page', 'created' => 1700000000]);
    $this->createNode(['title' => 'Beta Node', 'type' => 'page', 'created' => 1700000060]);

    $user = $this->drupalCreateUser(['access content']);
    $this->drupalLogin($user);
  }

  /**
   * Tests that submitting an exposed filter updates the URL via pushState.
   *
   * Drupal Core's setBrowserUrl command calls history.replaceState(), which
   * replaces the current entry. This module overrides that command and calls
   * history.pushState() via addState(), adding a new entry to the stack so the
   * filtered URL can be bookmarked.
   */
  public function testExposedFilterPushesUrlState(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->addressEquals(self::VIEW_PATH);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    // The URL must reflect the filter value so it can be bookmarked.
    $this->assertStringContainsString('title=Alpha', $this->getSession()->getCurrentUrl());
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextNotContains('Beta Node');
  }

  /**
   * Tests that the back button reverts to the previous filter state.
   *
   * Because this module uses history.pushState() rather than
   * history.replaceState() (as Drupal Core does), each exposed filter
   * submission adds a new entry to the browser history stack. Navigating back
   * triggers the popstate event which loadView() handles by re-fetching the
   * view with the previous state's filter data.
   */
  public function testBackButtonRevertsFilterState(): void {
    $this->drupalGet(self::VIEW_PATH);

    // Apply the first filter, capture the resulting URL.
    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Alpha Node');
    $url_after_alpha = $this->getSession()->getCurrentUrl();

    // Apply a second filter — this pushes another history entry on top.
    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');

    // Navigate back.
    $this->getSession()->back();

    // Wait until Beta Node disappears.
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('named', ['link', 'Beta Node']),
      'Beta Node should disappear after back button restores the Alpha filter state.',
    );
    $this->assertEquals($url_after_alpha, $this->getSession()->getCurrentUrl());
    $this->assertSession()->pageTextContains('Alpha Node');
  }

  /**
   * Tests that excluded args are absent from the URL after filter submission.
   *
   * Covers the cleanURL() and overridden setBrowserUrl logic in
   * views_ajax_history.js, used in combination with Views Reference Field to
   * prevent internal reference params from appearing in the browser URL.
   */
  public function testExcludeArgsAbsentFromUrl(): void {
    // Exclude the title filter's query key from the URL for this test only.
    \Drupal::configFactory()->getEditable('views.view.test_3547913')
      ->set('display.page_1.display_options.display_extenders.ajax_history.exclude_args', 'title')
      ->save();

    $this->drupalGet(self::VIEW_PATH);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    // The excluded arg must be absent from the URL even though the filter
    // was applied (the AJAX request still sent the data server-side).
    $this->assertStringNotContainsString('title=', $this->getSession()->getCurrentUrl());

    // The filter must still have been applied — only Alpha Node is visible.
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextNotContains('Beta Node');
  }

  /**
   * Tests that pager link clicks push a URL state with a page parameter.
   *
   * Pager links go through the overridden beforeSerialize() which calls
   * addState() with parameters extracted from the pager href, separate from
   * the beforeSubmit() path used by exposed filter form submissions. Pager
   * hrefs include the path, which must not end up in the query.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3499873
   */
  public function testPaginationLinkPushesUrlState(): void {
    $this->setItemsPerPage(1);

    $this->drupalGet(self::VIEW_PATH);

    // Find the pager next-page link and click it.
    $next = $this->getSession()->getPage()->find('css', 'a[rel="next"]');
    $this->assertNotNull($next, 'Next page pager link exists.');
    $next->click();
    $this->assertSession()->assertWaitOnAjaxRequest();

    // The URL must contain only the page parameter pushed via addState().
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?page=1');

    // Pager links rendered by the AJAX response work too.
    $this->getSession()->getPage()->find('css', 'a[rel="prev"]')->click();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?page=0');
  }

  /**
   * Tests that another view's setBrowserUrl does not keep this view's state.
   */
  public function testOtherViewDoesNotKeepHistoryState(): void {
    if (!class_exists(SetBrowserUrl::class)) {
      $this->markTestSkipped('The setBrowserUrl command requires Drupal 11.3 or later.');
    }
    $this->drupalPlaceBlock('views_block:test_3547913-block_1');
    $this->drupalGet(self::VIEW_PATH);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertNotNull($this->getSession()->evaluateScript('window.history.state'));

    // Refresh the block view, which has no exposed form.
    $this->getSession()->executeScript(<<<JS
      const view = [...document.querySelectorAll('[class*="js-view-dom-id-"]')]
        .find((element) => !element.querySelector('form'));
      jQuery(view).trigger('RefreshView');
    JS);
    $this->assertSession()->assertWaitOnAjaxRequest();

    $this->assertNull($this->getSession()->evaluateScript('window.history.state'));
  }

  /**
   * Tests that a view in a dialog does not change the page URL.
   */
  public function testDialogDoesNotChangeUrl(): void {
    // The block view loads Drupal's AJAX library on the host page.
    $this->drupalPlaceBlock('views_block:test_3547913-block_1');
    $this->drupalGet('user/' . $this->loggedInUser->id());
    $host_path = parse_url($this->getSession()->getCurrentUrl(), PHP_URL_PATH);

    $this->getSession()->executeScript("Drupal.ajax({url: Drupal.url('" . self::VIEW_PATH . "'), dialogType: 'modal', dialog: {}}).execute();");
    $dialog = $this->assertSession()->waitForElementVisible('css', '.ui-dialog');
    $this->assertNotNull($dialog);

    $dialog->fillField('title', 'Alpha');
    $dialog->find('css', '.ui-dialog-buttonpane button')->click();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->elementTextNotContains('css', '.ui-dialog-content', 'Beta Node');

    $this->assertSame($host_path, parse_url($this->getSession()->getCurrentUrl(), PHP_URL_PATH));
  }

  /**
   * Tests that filters applied after a reset are kept in the URL.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3310095
   */
  public function testFilterAfterResetKeepsUrlState(): void {
    $this->enableResetButton();
    $this->drupalGet(self::VIEW_PATH);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->pressReset();
    $this->assertSession()->pageTextContains('Beta Node');

    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');
    $url = $this->getSession()->getCurrentUrl();
    $this->assertStringContainsString('title=Beta', $url);
    $this->assertStringNotContainsString('reset', $url);

    // The URL can be bookmarked.
    $this->getSession()->visit($url);
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');
  }

  /**
   * Tests that pager links after a reset still push a page parameter.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3538328
   */
  public function testPaginationAfterResetPushesUrlState(): void {
    $this->enableResetButton();
    $this->setItemsPerPage(1);
    $this->drupalGet(self::VIEW_PATH);

    $this->submitForm(['title' => 'Node'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->pressReset();

    $this->getSession()->getPage()->find('css', 'a[rel="next"]')->click();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?page=1');
  }

  /**
   * Tests that applying a filter after paging returns to the first page.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3379638
   */
  public function testFilterAfterPagingResetsPage(): void {
    $this->setItemsPerPage(1);
    $this->drupalGet(self::VIEW_PATH);

    $this->getSession()->getPage()->find('css', 'a[rel="next"]')->click();
    $this->assertSession()->assertWaitOnAjaxRequest();

    // Only one result matches, so it is on the first page.
    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?title=Alpha');
  }

  /**
   * Tests that a checkbox name containing "+" survives a reload of the URL.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3496685
   */
  public function testCheckboxNameWithPlusSurvivesReload(): void {
    \Drupal::state()->set('views_ajax_history_test.grade_checkboxes', TRUE);
    $this->drupalGet(self::VIEW_PATH);

    $this->getSession()->getPage()->checkField('A+ grade');
    $this->getSession()->getPage()->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?grade%5BA%2B%20grade%5D=A%2B%20grade');

    // The server must decode the pushed URL back to the same checkbox.
    $this->getSession()->visit($this->getSession()->getCurrentUrl());
    $this->assertSession()->checkboxChecked('A+ grade');

    // Submitting again must keep the checkbox selected.
    $this->getSession()->getPage()->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->getSession()->visit($this->getSession()->getCurrentUrl());
    $this->assertSession()->checkboxChecked('A+ grade');
  }

  /**
   * Tests that a URL fragment stays after the query on filter submits.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3015301
   */
  public function testFragmentKeptAfterFilterSubmit(): void {
    $this->drupalGet(self::VIEW_PATH, ['query' => ['keep' => '1'], 'fragment' => 'main-content']);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha&keep=1#main-content', $this->getSession()->getCurrentUrl());

    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Beta&keep=1#main-content', $this->getSession()->getCurrentUrl());
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');
  }

  /**
   * Tests that a URL fragment stays after the query on pager clicks.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3015301
   */
  public function testFragmentKeptAfterPagerClick(): void {
    $this->setItemsPerPage(1);
    $this->drupalGet(self::VIEW_PATH, ['fragment' => 'main-content']);

    $this->getSession()->getPage()->find('css', 'a[rel="next"]')->click();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?page=1#main-content', $this->getSession()->getCurrentUrl());
  }

  /**
   * Tests that a fragment-only change does not reload the view.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3207011
   */
  public function testFragmentChangeDoesNotReloadView(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    $this->getSession()->executeScript("window.viewsAjaxRequests = 0; jQuery(document).on('ajaxSend', () => window.viewsAjaxRequests++);");
    $this->getSession()->executeScript("window.location.hash = 'main-content';");
    // Give a popstate-triggered request time to start.
    $this->getSession()->wait(1000);

    $this->assertSame(0, $this->getSession()->evaluateScript('window.viewsAjaxRequests'));
    $this->assertSession()->pageTextNotContains('Beta Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha#main-content', $this->getSession()->getCurrentUrl());
  }

  /**
   * Tests that going back to a fragment entry restores that entry's view.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3207011
   */
  public function testBackToFragmentEntryRestoresView(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->getSession()->executeScript("window.location.hash = 'main-content';");
    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Alpha Node');

    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Alpha Node'));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Beta Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha#main-content', $this->getSession()->getCurrentUrl());

    // Going back again only removes the fragment.
    $this->getSession()->back();
    $this->getSession()->wait(1000);
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextNotContains('Beta Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha', $this->getSession()->getCurrentUrl());
  }

  /**
   * Tests that the back button restores checked checkboxes.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3216707
   */
  public function testBackButtonRestoresCheckedCheckboxes(): void {
    \Drupal::state()->set('views_ajax_history_test.grade_checkboxes', TRUE);
    $this->drupalGet(self::VIEW_PATH);
    $page = $this->getSession()->getPage();

    $page->checkField('A+ grade');
    $page->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $page->uncheckField('A+ grade');
    $page->checkField('B grade');
    $page->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    $this->getSession()->back();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->checkboxChecked('A+ grade');
    $this->assertSession()->checkboxNotChecked('B grade');

    // The unchecked box must not come back when going forward.
    $this->getSession()->forward();
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->checkboxNotChecked('A+ grade');
    $this->assertSession()->checkboxChecked('B grade');
  }

  /**
   * Tests that loading the script a second time does not break filtering.
   *
   * This happens when the library is attached again by an AJAX response.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3221897
   */
  public function testScriptLoadedTwice(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->getSession()->executeScript(<<<JS
      const script = document.createElement('script');
      script.src = document.querySelector('script[src*="views_ajax_history.js"]').src;
      script.onload = () => { window.viewsAjaxHistoryReloaded = true; };
      document.body.appendChild(script);
    JS);
    $this->assertTrue($this->getSession()->wait(10000, 'window.viewsAjaxHistoryReloaded === true'));
    $history_length = $this->getSession()->evaluateScript('window.history.length');

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Beta Node');

    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');

    // Each submit adds exactly one history entry.
    $this->assertSame($history_length + 2, $this->getSession()->evaluateScript('window.history.length'));
  }

  /**
   * Tests that paging two views keeps both pagers in the URL.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3274286
   */
  public function testTwoPagersKeepEachOthersPage(): void {
    $this->setItemsPerPage(1);
    $this->setBlockItemsPerPage(1, 1);
    $this->drupalPlaceBlock('views_block:test_3547913-block_1');
    $this->drupalGet(self::VIEW_PATH);

    $this->clickPagerLink('page', 'next');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?page=1', $this->getSession()->getCurrentUrl());

    // The block's pager link was rendered before the page view changed page.
    $this->clickPagerLink('block', 'next');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?page=1%2C1', $this->getSession()->getCurrentUrl());

    $this->clickPagerLink('page', 'prev');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?page=0%2C1', $this->getSession()->getCurrentUrl());
  }

  /**
   * Clicks a pager link in the page view or the block view.
   *
   * @param string $view
   *   Either 'page' (the view with the exposed form) or 'block'.
   * @param string $rel
   *   The link's rel attribute, 'next' or 'prev'.
   */
  protected function clickPagerLink(string $view, string $rel): void {
    $has_form = $view === 'page' ? 'true' : 'false';
    $this->getSession()->executeScript(<<<JS
      [...document.querySelectorAll('[class*="js-view-dom-id-"]')]
        .find((element) => !!element.querySelector('form') === $has_form)
        .querySelector('a[rel="$rel"]')
        .click();
    JS);
    $this->assertSession()->assertWaitOnAjaxRequest();
  }

  /**
   * Tests that deselecting an input outside the form removes it from the URL.
   *
   * Inputs can sit outside the <form> tag and join it via the form attribute.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3599790
   */
  public function testInputOutsideFormIsRemovedFromUrl(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->getSession()->executeScript("document.body.insertAdjacentHTML('beforeend', '<input type=\"checkbox\" id=\"outside\" name=\"outside\" value=\"yes\">');");

    $this->submitWithOutsideCheckbox(TRUE);
    $this->assertStringContainsString('outside=yes', $this->getSession()->getCurrentUrl());

    $this->submitWithOutsideCheckbox(FALSE);
    $this->assertStringNotContainsString('outside=', $this->getSession()->getCurrentUrl());
  }

  /**
   * Sets the checkbox outside the form, then submits the exposed form.
   */
  protected function submitWithOutsideCheckbox(bool $checked): void {
    // The form id changes on every AJAX response, so associate it each time.
    $checked_js = $checked ? 'true' : 'false';
    $this->getSession()->executeScript(<<<JS
      const checkbox = document.getElementById('outside');
      checkbox.setAttribute('form', document.querySelector('form.views-exposed-form').id);
      checkbox.checked = $checked_js;
    JS);
    $this->getSession()->getPage()->pressButton('Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
  }

  /**
   * Tests that a query string in the Views AJAX path does not add "q".
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3157331
   */
  public function testAjaxPathWithQueryDoesNotAddQ(): void {
    \Drupal::state()->set('views_ajax_history_test.ajax_path_query', TRUE);
    $this->drupalGet(self::VIEW_PATH);
    $this->assertStringEndsWith('?language=en', $this->getSession()->evaluateScript('drupalSettings.views.ajax_path'));

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Beta Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha', $this->getSession()->getCurrentUrl());
  }

  /**
   * Tests that back and forward still work after reloading the page.
   *
   * @see https://www.drupal.org/project/views_ajax_history/issues/3090512
   */
  public function testBackAndForwardAfterReload(): void {
    $this->drupalGet(self::VIEW_PATH);
    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();

    $this->getSession()->reload();
    $this->assertSession()->pageTextNotContains('Alpha Node');

    // Back to the filter applied before the reload.
    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Alpha Node'));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Beta Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH . '?title=Alpha', $this->getSession()->getCurrentUrl());

    // Back to the page as first loaded, without filters.
    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Beta Node'));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertStringEndsWith('/' . self::VIEW_PATH, $this->getSession()->getCurrentUrl());

    // Forward again.
    $this->getSession()->forward();
    $this->assertTrue($this->assertSession()->waitForElementRemoved('named', ['link', 'Beta Node']));
    $this->assertSession()->pageTextContains('Alpha Node');
  }

  /**
   * Tests restoring a second view's initial page after a reload.
   */
  public function testSecondViewBackAndForwardAfterReload(): void {
    $this->setItemsPerPage(1);
    $config = \Drupal::configFactory()->getEditable('views.view.test_3547913');
    $pager = $config->get('display.default.display_options.pager');
    $pager['options']['id'] = 1;
    $config->set('display.block_1.display_options.pager', $pager)
      ->set('display.block_1.display_options.defaults.pager', FALSE)
      ->set('display.block_1.display_options.display_extenders.ajax_history.enable_history', TRUE)
      ->save();
    $block = $this->drupalPlaceBlock('views_block:test_3547913-block_1');
    $block_selector = '#block-' . $block->id();
    $this->drupalGet(self::VIEW_PATH);
    $initial_link = $this->getSession()->getPage()->find('css', $block_selector . ' .views-field-title a');
    $initial_title = $initial_link->getText();
    $initial_link_selector = $block_selector . ' .views-field-title a[href="' . $initial_link->getAttribute('href') . '"]';

    $this->clickPagerLink('block', 'next');
    $paged_url = $this->getSession()->getCurrentUrl();
    $this->assertSession()->elementTextNotContains('css', $block_selector, $initial_title);
    $this->getSession()->reload();
    $this->assertSession()->elementTextNotContains('css', $block_selector, $initial_title);

    $this->getSession()->back();
    $this->assertNotNull($this->assertSession()->waitForElement('css', $initial_link_selector));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->addressEquals(self::VIEW_PATH);

    $this->getSession()->forward();
    $this->assertTrue($this->assertSession()->waitForElementRemoved('css', $initial_link_selector));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSame($paged_url, $this->getSession()->getCurrentUrl());
  }

  /**
   * Tests that an empty filter overrides its default after a reload and Back.
   */
  public function testEmptyFilterBackAndForwardAfterReload(): void {
    \Drupal::configFactory()->getEditable('views.view.test_3547913')
      ->set('display.default.display_options.filters.title.value', 'Alpha')
      ->save();
    $this->drupalGet(self::VIEW_PATH, ['query' => ['title' => '']]);
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextContains('Beta Node');

    $this->submitForm(['title' => 'Beta'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->getSession()->reload();
    $this->assertSession()->pageTextNotContains('Alpha Node');

    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Alpha Node'));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->fieldValueEquals('title', '');
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?title=');

    $this->getSession()->forward();
    $this->assertTrue($this->assertSession()->waitForElementRemoved('named', ['link', 'Alpha Node']));
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->addressEquals(self::VIEW_PATH . '?title=Beta');
  }

  /**
   * Tests that URL query params cannot override reserved Views AJAX keys.
   *
   * Going back to an entry from before a reload rebuilds the request data from
   * that entry's URL. Only exposed input should be taken from it, not keys
   * that identify the view such as view_display_id or view_args.
   *
   * @dataProvider craftedQueries
   */
  #[DataProvider('craftedQueries')]
  public function testUrlCannotOverrideReservedKeysAfterReload(array $query): void {
    $this->visitWithCraftedQuery($query);

    $this->submitForm(['title' => 'Alpha'], 'Apply');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->getSession()->reload();
    $this->assertSession()->pageTextNotContains('Beta Node');

    // Back to the crafted entry, from before the reload.
    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Beta Node'), 'The first page of the page display is shown.');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Alpha Node');
  }

  /**
   * Tests that URL query params cannot override reserved keys via the pager.
   *
   * Pager links keep the page's query params, and those must not replace the
   * keys that identify the view in the pager's AJAX request, nor in the
   * history entry it adds.
   *
   * @dataProvider craftedQueries
   */
  #[DataProvider('craftedQueries')]
  public function testUrlCannotOverrideReservedKeysOnPager(array $query): void {
    $this->visitWithCraftedQuery($query);

    $this->clickPagerLink('page', 'next');
    $this->assertSession()->pageTextContains('Alpha Node');
    $this->assertSession()->pageTextNotContains('Beta Node');

    $this->getSession()->back();
    $this->assertTrue($this->assertSession()->waitForText('Beta Node'), 'The first page of the page display is shown.');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Alpha Node');

    // Forward to the entry the pager added.
    $this->getSession()->forward();
    $this->assertTrue($this->assertSession()->waitForText('Alpha Node'), 'The second page of the page display is shown.');
    $this->assertSession()->assertWaitOnAjaxRequest();
    $this->assertSession()->pageTextNotContains('Beta Node');
  }

  /**
   * Provides queries with params named like the keys that identify a view.
   *
   * @return array<string, array{array<string, mixed>}>
   *   The query to visit the view's page with.
   */
  public static function craftedQueries(): array {
    return [
      'plain keys' => [
        [
          'view_display_id' => 'block_1',
          // The ID of the "Alpha Node" node.
          'view_args' => '1',
          'view_dom_id' => 'crafted',
        ],
      ],
      'php-mangled key' => [
        [
          'view.display_id' => 'block_1',
          'view args' => '1',
        ],
      ],
      'array-form key' => [
        [
          'view_name' => ['crafted'],
        ],
      ],
    ];
  }

  /**
   * Visits the test view's page with a crafted query.
   *
   * The view is set up so that an overridden key changes which nodes are
   * listed: the page display lists one node per page, newest first, the block
   * display lists both, and an argument limits either one to a single node.
   *
   * @param array<string, mixed> $query
   *   The query to visit the page with.
   */
  protected function visitWithCraftedQuery(array $query): void {
    $this->setItemsPerPage(1);
    $this->setBlockItemsPerPage(10);
    \Drupal::configFactory()->getEditable('views.view.test_3547913')
      ->set('display.default.display_options.arguments.nid', [
        'id' => 'nid',
        'table' => 'node_field_data',
        'field' => 'nid',
        'entity_type' => 'node',
        'entity_field' => 'nid',
        'plugin_id' => 'node_nid',
      ])
      ->save();

    $this->drupalGet(self::VIEW_PATH, ['query' => $query]);
    $this->assertSession()->pageTextContains('Beta Node');
    $this->assertSession()->pageTextNotContains('Alpha Node');
  }

  /**
   * Gives the test view's block display its own pager.
   *
   * @param int $items_per_page
   *   The number of items per page.
   * @param int $pager_id
   *   The pager ID, to tell it apart from the page display's pager.
   */
  protected function setBlockItemsPerPage(int $items_per_page, int $pager_id = 0): void {
    $config = \Drupal::configFactory()->getEditable('views.view.test_3547913');
    $pager = $config->get('display.default.display_options.pager');
    $pager['options']['items_per_page'] = $items_per_page;
    $pager['options']['id'] = $pager_id;
    $config->set('display.block_1.display_options.pager', $pager)
      ->set('display.block_1.display_options.defaults.pager', FALSE)
      ->save();
  }

  /**
   * Sets the number of items per page on the test view.
   */
  protected function setItemsPerPage(int $items_per_page): void {
    \Drupal::configFactory()->getEditable('views.view.test_3547913')
      ->set('display.default.display_options.pager.options.items_per_page', $items_per_page)
      ->save();
  }

  /**
   * Presses the exposed form's reset button and waits for the reload.
   *
   * Core excludes the reset button from AJAX, so this reloads the page.
   */
  protected function pressReset(): void {
    $this->getSession()->getPage()->pressButton('Reset');
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelector('[name=\"title\"]').value === ''"));
  }

  /**
   * Enables the exposed form's reset button.
   */
  protected function enableResetButton(): void {
    \Drupal::configFactory()->getEditable('views.view.test_3547913')
      ->set('display.default.display_options.exposed_form.options.reset_button', TRUE)
      ->save();
  }

}
