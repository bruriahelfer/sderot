<?php

declare(strict_types=1);

namespace Drupal\views_ajax_history\EventSubscriber;

use Drupal\views\Ajax\ViewAjaxResponse;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Removes core's setBrowserUrl command when this module handles the view.
 *
 * Drupal core 11.3+ injects a setBrowserUrl (replaceState) command on every
 * AJAX views response. This module uses pushState instead, which is what
 * enables back-button navigation. Both running simultaneously would collapse
 * the history stack, so we strip the core command when the module is active.
 *
 * Runs before core's AjaxResponseSubscriber (-100) renders the commands.
 *
 * @internal
 */
class RemoveCoreBrowserUrlSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => 'onResponse'];
  }

  /**
   * Removes the core setBrowserUrl command if this module handles the view.
   */
  public function onResponse(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$response instanceof ViewAjaxResponse) {
      return;
    }

    $view = $response->getView();
    if (!$view) {
      return;
    }

    $display_extenders = $view->display_handler->getOption('display_extenders');
    if (empty($display_extenders['ajax_history']['enable_history'])) {
      return;
    }

    $commands = &$response->getCommands();
    $commands = array_values(
      array_filter($commands, static fn(array $cmd) => $cmd['command'] !== 'setBrowserUrl')
    );
  }

}
