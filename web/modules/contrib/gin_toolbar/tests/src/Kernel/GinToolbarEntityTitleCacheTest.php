<?php

declare(strict_types=1);

namespace Drupal\Tests\gin_toolbar\Kernel;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the cacheability of the entity title and edit link in the toolbar.
 *
 * @group gin_toolbar
 */
#[Group('gin_toolbar')]
#[RunTestsInSeparateProcesses]
final class GinToolbarEntityTitleCacheTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'entity_test',
    'toolbar',
    'gin_toolbar',
  ];

  /**
   * Tests that the toolbar varies with the entity it links to.
   *
   * The toolbar shows the title of the entity on its canonical route and links
   * to its edit form, so it has to be invalidated when the entity changes.
   */
  public function testEntityCacheTags(): void {
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->container->get('theme_installer')->install(['stark', 'gin']);
    $this->config('system.theme')
      ->set('default', 'stark')
      ->set('admin', 'gin')
      ->save();
    $this->container->get('router.builder')->rebuild();

    $this->setUpCurrentUser([], [
      'access toolbar',
      'view test entity',
      'administer entity_test content',
    ]);
    $entity = EntityTest::create(['name' => 'Original title']);
    $entity->save();

    $request_stack = $this->container->get('request_stack');
    $request = Request::create($entity->toUrl()->toString());
    $request->setSession($request_stack->getSession());
    $request->attributes->add($this->container->get('router')->matchRequest($request));
    $request_stack->push($request);

    $build = [
      '#theme' => 'toolbar',
      '#attributes' => [],
      '#bar' => [
        '#attributes' => [],
        '#heading' => 'Toolbar items',
      ],
    ];
    $renderer = $this->container->get('renderer');
    $output = (string) $renderer->executeInRenderContext(new RenderContext(), function () use ($renderer, &$build) {
      return $renderer->render($build);
    });
    $this->assertStringContainsString('Original title', $output);

    $cacheability = CacheableMetadata::createFromRenderArray($build);
    $this->assertContains('entity_test:' . $entity->id(), $cacheability->getCacheTags());
    $this->assertContains('route', $cacheability->getCacheContexts());
  }

}
