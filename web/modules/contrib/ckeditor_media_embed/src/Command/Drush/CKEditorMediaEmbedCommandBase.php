<?php

namespace Drupal\ckeditor_media_embed\Command\Drush;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs a CKEditor Media Embed CLI command as a Symfony Console command.
 *
 * A plain Console command runs under Drush 13 (drush.services.yml, tagged
 * console.command) and under Drupal 12's console, which discovers the
 * #[AsCommand] classes in src/Command. Drush 15 has no DrushCommands base
 * class any more.
 */
abstract class CKEditorMediaEmbedCommandBase extends Command {

  /**
   * The CKEditor plugin command that does the work.
   *
   * @var \Drupal\ckeditor_media_embed\Command\Drush\InstallCommand
   */
  protected InstallCommand $cliCommand;

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $this->cliCommand->execute($input, $output, new SymfonyStyle($input, $output));
    return Command::SUCCESS;
  }

}
