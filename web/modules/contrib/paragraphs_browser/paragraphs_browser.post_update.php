<?php

/**
 * @file
 * Post-update hooks for paragraphs_browser.
 */

/**
 * Rebuilds routes for change to paragraphs_browser.paragraphs_browser_controller.
 */
function paragraphs_browser_post_update_paragraphs_browser_controller_stop_upcast(): void {
  // Empty hook forces a router rebuild, we don't have to call it explicitly.
}
