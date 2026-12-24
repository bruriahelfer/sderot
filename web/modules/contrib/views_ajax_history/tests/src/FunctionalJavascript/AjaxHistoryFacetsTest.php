<?php

declare(strict_types=1);

namespace Drupal\Tests\views_ajax_history\FunctionalJavascript;

use Composer\InstalledVersions;
use Drupal\block\Entity\Block;
use Drupal\Component\Utility\DeprecationHelper;
use Drupal\entity_test\EntityTestHelper;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\search_api\Entity\Index;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// cspell:ignore aitem fulltext
/**
 * Tests AJAX history with Search API and Facets.
 *
 * @group views_ajax_history
 *
 * @see https://www.drupal.org/project/views_ajax_history/issues/3283764
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class AjaxHistoryFacetsTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'facets',
    'facets_search_api_dependency',
    // The test content has a formatted body field.
    'text',
    'views_ajax_history',
  ];

  /**
   * Path of the search view's page display.
   */
  protected const VIEW_PATH = 'search-api-test-fulltext';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    if (!InstalledVersions::isInstalled('drupal/facets')) {
      $this->markTestSkipped('Facets is required for the Facets integration tests.');
    }

    parent::setUp();

    // Example content as in the Facets module's own tests.
    foreach (['item', 'article'] as $bundle) {
      DeprecationHelper::backwardsCompatibleCall(
        \Drupal::VERSION,
        '11.2.0',
        fn () => EntityTestHelper::createBundle($bundle, NULL, 'entity_test_mulrev_changed'),
        fn () => entity_test_create_bundle($bundle, NULL, 'entity_test_mulrev_changed'),
      );
    }
    $storage = $this->container->get('entity_type.manager')->getStorage('entity_test_mulrev_changed');
    $storage->create(['name' => 'foo bar baz', 'body' => 'test test', 'type' => 'item'])->save();
    $storage->create(['name' => 'foo test', 'body' => 'bar test', 'type' => 'item'])->save();
    $storage->create(['name' => 'bar', 'body' => 'test foobar', 'type' => 'item'])->save();
    $storage->create(['name' => 'foo baz', 'body' => 'test test test', 'type' => 'article'])->save();
    $storage->create(['name' => 'bar baz', 'body' => 'foo', 'type' => 'article'])->save();
    Index::load('database_search_index')->indexItems();

    // Enable AJAX and AJAX history on the search page.
    $view = Views::getView('search_api_test_view');
    $view->setDisplay('page_1');
    $display = $view->displayHandlers->get('page_1');
    $display->setOption('use_ajax', TRUE);
    $display->setOption('display_extenders', [
      'ajax_history' => ['enable_history' => TRUE, 'exclude_args' => ''],
    ]);
    $view->save();

    // A facet on the content type, shown in a block.
    $this->container->get('entity_type.manager')->getStorage('facets_facet')->create([
      'id' => 'type',
      'name' => 'Type',
      'url_alias' => 'type',
      'facet_source_id' => 'search_api:views_page__search_api_test_view__page_1',
      'field_identifier' => 'type',
      'empty_behavior' => ['behavior' => 'none'],
      'widget' => ['type' => 'links', 'config' => ['show_numbers' => TRUE]],
      'processor_configs' => [
        'url_processor_handler' => [
          'processor_id' => 'url_processor_handler',
          'weights' => ['pre_query' => -10, 'build' => -10],
          'settings' => [],
        ],
      ],
      'query_operator' => 'AND',
    ])->save();
    Block::create([
      'id' => 'type_block',
      'plugin' => 'facet_block:type',
      'region' => 'content',
      'theme' => $this->defaultTheme,
    ])->save();

    $this->drupalLogin($this->drupalCreateUser(['access content', 'view test entity']));
  }

  /**
   * Tests that changing an exposed filter resets the selected facets.
   *
   * This is what Search API does without AJAX history, unless the view's
   * "Preserve facets while using filters" option is enabled.
   */
  public function testExposedFilterResetsFacets(): void {
    [$without_facet, $with_facet] = $this->getResultCounts();

    $this->drupalGet(self::VIEW_PATH, ['query' => ['f' => ['type:item']]]);
    $this->submitForm(['search_api_fulltext' => 'foo'], 'Search');
    $this->assertSession()->assertWaitOnAjaxRequest();

    $this->assertNotSame($without_facet, $with_facet, 'The facet changes the result count.');
    $this->assertSession()->pageTextContains("Displaying $without_facet search results");
    $this->assertStringNotContainsString('f%5B0%5D', $this->getSession()->getCurrentUrl());

    // The URL gives the same results when reloaded.
    $this->getSession()->visit($this->getSession()->getCurrentUrl());
    $this->assertSession()->pageTextContains("Displaying $without_facet search results");
  }

  /**
   * Tests that facets are kept when the view is set to preserve them.
   */
  public function testExposedFilterPreservesFacets(): void {
    $view = Views::getView('search_api_test_view');
    $view->setDisplay('page_1');
    $query = $view->displayHandlers->get('page_1')->getOption('query');
    $query['options']['preserve_facet_query_args'] = TRUE;
    $view->displayHandlers->get('default')->setOption('query', $query);
    $view->save();

    $this->drupalGet(self::VIEW_PATH, ['query' => ['f' => ['type:item']]]);
    $this->submitForm(['search_api_fulltext' => 'foo'], 'Search');
    $this->assertSession()->assertWaitOnAjaxRequest();

    // Only the URL is checked: Facets does not apply the preserved facets to
    // Views AJAX results, with or without this module.
    $this->assertStringContainsString('f%5B0%5D=type%3Aitem', $this->getSession()->getCurrentUrl());
  }

  /**
   * Returns the result counts for "foo", without and with the item facet.
   *
   * @return string[]
   *   The counts, from full page loads.
   */
  protected function getResultCounts(): array {
    $counts = [];
    foreach ([[], ['type:item']] as $facets) {
      $this->drupalGet(self::VIEW_PATH, ['query' => ['search_api_fulltext' => 'foo'] + ($facets ? ['f' => $facets] : [])]);
      preg_match('/Displaying (\d+) search results/', $this->getSession()->getPage()->getText(), $matches);
      $this->assertNotEmpty($matches, 'The result count is shown.');
      $counts[] = $matches[1];
    }
    return $counts;
  }

}
