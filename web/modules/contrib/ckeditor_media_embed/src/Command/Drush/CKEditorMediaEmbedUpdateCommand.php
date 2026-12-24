<?php

namespace Drupal\ckeditor_media_embed\Command\Drush;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Update library dependencies for the CKEditor Media Embed plugin.
 */
#[AsCommand(
  name: 'ckeditor_media_embed:update',
  description: 'Update library dependencies for the CKEditor Media Embed plugin.',
)]
class CKEditorMediaEmbedUpdateCommand extends CKEditorMediaEmbedCommandBase {

  /**
   * Constructs the command.
   *
   * @param \Drupal\ckeditor_media_embed\Command\Drush\InstallCommand $cli_command
   *   The CKEditor plugin update command.
   */
  public function __construct(
    #[Autowire(service: 'ckeditor_media_embed_update')]
    InstallCommand $cli_command,
  ) {
    parent::__construct();
    $this->cliCommand = $cli_command;
  }

}
