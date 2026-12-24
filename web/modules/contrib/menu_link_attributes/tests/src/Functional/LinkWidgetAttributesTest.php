<?php

namespace Drupal\Tests\menu_link_attributes\Functional;

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests menu links using a link widget with its own attribute fields.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class LinkWidgetAttributesTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'menu_link_attributes',
    'menu_link_attributes_widget_test',
    'menu_ui',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The menu link.
   */
  protected MenuLinkContentInterface $menuLink;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->menuLink = MenuLinkContent::create([
      'title' => 'Products',
      'menu_name' => 'main',
      'link' => [
        'uri' => 'internal:/user',
        'options' => [
          'attributes' => [
            'class' => ['old-link'],
            'target' => '_blank',
            'data-foo' => 'old-foo',
          ],
          'container_attributes' => ['class' => ['old-item']],
        ],
      ],
    ]);
    $this->menuLink->save();
  }

  /**
   * Configures the attributes offered by the module.
   */
  protected function setAttributes(array $names): void {
    $this->config('menu_link_attributes.config')
      ->set('attributes', array_fill_keys($names, ['label' => 'Attribute']))
      ->save();
  }

  /**
   * Logs in and submits the menu link form.
   *
   * @return array
   *   The saved link options.
   */
  protected function editMenuLink(array $permissions, array $values): array {
    $this->drupalLogin($this->drupalCreateUser(array_merge(['administer menu', 'link to any page'], $permissions)));
    $this->drupalGet($this->menuLink->toUrl('edit-form'));
    $this->submitForm($values, 'Save');
    $this->assertSession()->pageTextContains('The menu link has been saved.');
    return $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content')
      ->loadUnchanged($this->menuLink->id())
      ->get('link')->first()->options;
  }

  /**
   * Tests that attributes of the link widget aren't offered twice.
   */
  public function testNoDuplicateAttributes(): void {
    $this->setAttributes(['class', 'target', 'data-foo', 'container_class']);

    $options = $this->editMenuLink(['use menu link attributes'], [
      'link[0][options][attributes][class]' => 'new-link second',
      'link[0][options][attributes][target]' => '',
      'attributes[container_class]' => 'new-item',
    ]);
    $this->assertSame(['new-link', 'second'], $options['attributes']['class']);
    $this->assertArrayNotHasKey('target', $options['attributes']);
    // Attributes the widget doesn't provide are still offered and kept.
    $this->assertSame('old-foo', $options['attributes']['data-foo']);
    $this->assertSame(['new-item'], $options['container_attributes']['class']);

    $assert = $this->assertSession();
    $assert->fieldNotExists('attributes[class]');
    $assert->fieldNotExists('attributes[target]');
    $assert->fieldValueEquals('attributes[data-foo]', 'old-foo');
    $assert->fieldValueEquals('attributes[container_class]', 'new-item');
    $assert->elementTextEquals('css', '#edit-attributes summary', 'Menu link attributes');

    // Both kinds of attributes are rendered.
    $this->drupalPlaceBlock('system_menu_block:main');
    $this->drupalGet('<front>');
    $assert->elementExists('css', 'li.new-item > a.new-link.second[data-foo="old-foo"]');
  }

  /**
   * Tests that container attributes are kept if the widget has the others.
   */
  public function testOnlyContainerAttributes(): void {
    $this->setAttributes(['class', 'target', 'container_class']);
    $options = $this->editMenuLink(['use menu link attributes'], [
      'link[0][options][attributes][class]' => 'new-link',
    ]);
    $this->assertSame(['new-link'], $options['attributes']['class']);
    $this->assertSame(['old-item'], $options['container_attributes']['class']);
    $this->assertSession()->elementTextEquals('css', '#edit-attributes summary', 'Menu link attributes');
  }

  /**
   * Tests that no empty section is shown if the widget provides everything.
   */
  public function testAllAttributesProvidedByWidget(): void {
    $this->setAttributes(['class', 'target']);
    $options = $this->editMenuLink(['use menu link attributes'], [
      'link[0][options][attributes][class]' => 'new-link',
    ]);
    $this->assertSame(['new-link'], $options['attributes']['class']);
    $this->assertSame('_blank', $options['attributes']['target']);
    $this->assertSession()->elementNotExists('css', '#edit-attributes');
  }

  /**
   * Tests editing without the permission to use menu link attributes.
   */
  public function testWithoutPermission(): void {
    $this->setAttributes(['class', 'target', 'data-foo', 'container_class']);
    $options = $this->editMenuLink([], [
      'link[0][options][attributes][class]' => 'new-link',
      'link[0][options][attributes][target]' => '',
    ]);
    $this->assertSame(['new-link'], $options['attributes']['class']);
    $this->assertArrayNotHasKey('target', $options['attributes']);
    // Attributes the user can't edit are kept.
    $this->assertSame('old-foo', $options['attributes']['data-foo']);
    $this->assertSame(['old-item'], $options['container_attributes']['class']);
  }

}
