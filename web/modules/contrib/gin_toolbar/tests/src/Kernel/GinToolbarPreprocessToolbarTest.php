<?php

declare(strict_types=1);

namespace Drupal\Tests\gin_toolbar\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests the toolbar preprocessing of Gin Toolbar.
 *
 * @group gin_toolbar
 */
#[Group('gin_toolbar')]
#[RunTestsInSeparateProcesses]
final class GinToolbarPreprocessToolbarTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'toolbar', 'gin_toolbar'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->container->get('theme_installer')->install(['gin']);
    // Gin's default toolbar variant is not the classic one.
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->setUpCurrentUser([], ['access toolbar']);
    $request = $this->container->get('request_stack')->getCurrentRequest();
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'system.admin');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/admin'));
  }

  /**
   * Tests that the Admin Toolbar Search items are moved to the start.
   *
   * The items must keep their keys, because the toolbar templates look up the
   * tray of each tab by its key, and their order, because Admin Toolbar's CSS
   * only hides the redundant item while the first one precedes the second.
   *
   * @param string[] $search_keys
   *   The keys of the search items, in the order Admin Toolbar sorts them.
   */
  #[DataProvider('providerSearchKeys')]
  public function testSearchItemsMovedToStart(array $search_keys): void {
    $tabs = [];
    foreach (['administration', 'shortcuts', 'user', ...$search_keys] as $key) {
      $tabs[$key] = ['link' => ['#markup' => $key]];
    }
    $variables = ['tabs' => $tabs];

    gin_toolbar_preprocess_toolbar($variables);

    $this->assertSame('new', $variables['toolbar_variant']);
    $expected = [];
    foreach ([...$search_keys, 'administration', 'shortcuts', 'user'] as $key) {
      $expected[$key] = $tabs[$key];
    }
    $this->assertSame($expected, $variables['tabs']);
  }

  /**
   * Provides the search item keys of the Admin Toolbar releases.
   *
   * @return array<string, array{string[]}>
   *   The test cases.
   */
  public static function providerSearchKeys(): array {
    return [
      'Admin Toolbar 3.6.2 and earlier' => [['administration_mobile_search', 'administration_search']],
      'Admin Toolbar 3.6.3' => [['administration_search_field', 'administration_search']],
      'Admin Toolbar 3.6.4 and later' => [['admin_toolbar_search_field', 'admin_toolbar_search']],
    ];
  }

}
