<?php

namespace Drupal\ckeditor_media_embed\Command\Drush;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Install library dependencies for the CKEditor Media Embed plugin.
 */
#[AsCommand(
  name: 'ckeditor_media_embed:install',
  description: 'Install library dependencies for the CKEditor Media Embed plugin.',
)]
class CKEditorMediaEmbedInstallCommand extends CKEditorMediaEmbedCommandBase {

  /**
   * Constructs the command.
   *
   * @param \Drupal\ckeditor_media_embed\Command\Drush\InstallCommand $cli_command
   *   The CKEditor plugin install command.
   */
  public function __construct(
    #[Autowire(service: 'ckeditor_media_embed_install')]
    InstallCommand $cli_command,
  ) {
    parent::__construct();
    $this->cliCommand = $cli_command;
  }

}
