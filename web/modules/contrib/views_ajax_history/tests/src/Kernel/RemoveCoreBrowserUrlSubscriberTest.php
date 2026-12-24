<?php

declare(strict_types=1);

namespace Drupal\Tests\views_ajax_history\Kernel;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\InsertCommand;
use Drupal\Tests\views\Kernel\ViewsKernelTestBase;
use Drupal\views\Ajax\SetBrowserUrl;
use Drupal\views\Ajax\ViewAjaxResponse;
use Drupal\views\Views;
use Drupal\views_ajax_history\EventSubscriber\RemoveCoreBrowserUrlSubscriber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Tests RemoveCoreBrowserUrlSubscriber strips the core setBrowserUrl command.
 *
 * Verifies the command is only removed when the module handles the view.
 *
 * @group views_ajax_history
 */
#[RunTestsInSeparateProcesses]
#[Group('views_ajax_history')]
class RemoveCoreBrowserUrlSubscriberTest extends ViewsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'views_ajax_history',
    'views_ajax_history_test',
    'node',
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
  protected function setUp($import_test_views = TRUE): void {
    parent::setUp();

    $this->installEntitySchema('node');
    $this->installConfig(['views_ajax_history', 'views_ajax_history_test']);

    if (!class_exists(SetBrowserUrl::class)) {
      $this->markTestSkipped('The setBrowserUrl command requires Drupal 11.3 or later.');
    }
  }

  /**
   * Builds a ViewAjaxResponse containing a setBrowserUrl command.
   *
   * @param bool $history_enabled
   *   Whether to enable the ajax_history display extender.
   * @param array $extra_commands
   *   Additional commands to add before the setBrowserUrl command.
   *
   * @return \Drupal\views\Ajax\ViewAjaxResponse
   *   The response with the view and commands attached.
   */
  protected function buildResponse(bool $history_enabled, array $extra_commands = []): ViewAjaxResponse {
    $view = Views::getView($this->viewId);
    $view->setDisplay($this->displayId);

    $display_extenders = $view->displayHandlers->get($this->displayId)->getOption('display_extenders');
    $display_extenders['ajax_history'] = [
      'enable_history' => $history_enabled,
      'exclude_args' => '',
    ];
    $view->displayHandlers->get($this->displayId)->setOption('display_extenders', $display_extenders);

    $response = new ViewAjaxResponse();
    $response->setView($view);

    foreach ($extra_commands as $command) {
      $response->addCommand($command);
    }
    $response->addCommand(new SetBrowserUrl('/some/path?filter=value'));

    return $response;
  }

  /**
   * Wraps a response in a ResponseEvent using the container's http_kernel.
   */
  protected function createResponseEvent(AjaxResponse $response): ResponseEvent {
    return new ResponseEvent(
      $this->container->get('http_kernel'),
      Request::create('/views/ajax'),
      HttpKernelInterface::MAIN_REQUEST,
      $response
    );
  }

  /**
   * Tests the command is removed before core renders the response.
   */
  public function testSetBrowserUrlRemovedFromRenderedResponse(): void {
    $response = $this->buildResponse(history_enabled: TRUE, extra_commands: [new InsertCommand('.test', 'test')]);
    $event = $this->createResponseEvent($response);
    $event->getRequest()->headers->set('Accept', 'application/json');
    $request_stack = $this->container->get('request_stack');
    $request_stack->push($event->getRequest());
    $this->container->get('event_dispatcher')->dispatch($event, KernelEvents::RESPONSE);
    $request_stack->pop();

    $command_names = array_column(json_decode($response->getContent(), TRUE), 'command');
    $this->assertContains('insert', $command_names);
    $this->assertNotContains('setBrowserUrl', $command_names);
  }

  /**
   * Tests that setBrowserUrl is removed when ajax_history is enabled.
   */
  public function testSetBrowserUrlRemovedWhenHistoryEnabled(): void {
    $response = $this->buildResponse(history_enabled: TRUE);

    $subscriber = new RemoveCoreBrowserUrlSubscriber();
    $subscriber->onResponse($this->createResponseEvent($response));

    $command_names = array_column($response->getCommands(), 'command');
    $this->assertNotContains('setBrowserUrl', $command_names);
  }

  /**
   * Tests that other commands are preserved when setBrowserUrl is stripped.
   */
  public function testOtherCommandsPreservedWhenSetBrowserUrlRemoved(): void {
    $response = $this->buildResponse(history_enabled: TRUE, extra_commands: [new InsertCommand('.test', 'test')]);

    $subscriber = new RemoveCoreBrowserUrlSubscriber();
    $subscriber->onResponse($this->createResponseEvent($response));

    $commands = $response->getCommands();
    $command_names = array_column($commands, 'command');

    $this->assertNotContains('setBrowserUrl', $command_names);
    $this->assertContains('insert', $command_names);
    $this->assertCount(1, $commands);
  }

  /**
   * Tests that setBrowserUrl is NOT removed when ajax_history is disabled.
   */
  public function testSetBrowserUrlKeptWhenHistoryDisabled(): void {
    $response = $this->buildResponse(history_enabled: FALSE);

    $subscriber = new RemoveCoreBrowserUrlSubscriber();
    $subscriber->onResponse($this->createResponseEvent($response));

    $command_names = array_column($response->getCommands(), 'command');
    $this->assertContains('setBrowserUrl', $command_names);
  }

  /**
   * Tests that a plain AjaxResponse (not ViewAjaxResponse) is not modified.
   */
  public function testDoesNotModifyNonViewAjaxResponse(): void {
    $response = new AjaxResponse();
    $response->addCommand(new SetBrowserUrl('/some/path'));

    $subscriber = new RemoveCoreBrowserUrlSubscriber();
    $subscriber->onResponse($this->createResponseEvent($response));

    $command_names = array_column($response->getCommands(), 'command');
    $this->assertContains('setBrowserUrl', $command_names);
  }

  /**
   * Tests that a ViewAjaxResponse without a view set is not modified.
   */
  public function testDoesNotModifyResponseWithNoView(): void {
    $response = new ViewAjaxResponse();
    $response->addCommand(new SetBrowserUrl('/some/path'));

    $subscriber = new RemoveCoreBrowserUrlSubscriber();
    $subscriber->onResponse($this->createResponseEvent($response));

    $command_names = array_column($response->getCommands(), 'command');
    $this->assertContains('setBrowserUrl', $command_names);
  }

}
