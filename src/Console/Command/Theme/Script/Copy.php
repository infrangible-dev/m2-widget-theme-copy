<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\WidgetThemeCopy\Console\Command\Theme\Script;

use Infrangible\Core\Console\Command\Script;
use Infrangible\WidgetThemeCopy\Model\Copier;
use Magento\Framework\Exception\LocalizedException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Copies the widgets of the theme of the option "from" to the theme of the option "to" and lists them.
 */
class Copy extends Script
{
    /**
     * @param Copier $copier
     */
    public function __construct(protected Copier $copier)
    {
    }

    /**
     * Copies the widgets and writes one line per widget: copied, would be copied (dry run) or skipped.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int 0 if the widgets were copied, 1 if a theme was not found or both are the same
     * @throws \Exception if a widget could not be saved or deleted
     */
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $from = $input->getOption('from');
        $to = $input->getOption('to');
        $dryRun = (bool)$input->getOption('dry-run');

        try {
            $source = $this->copier->getTheme(is_scalar($from) ? (string)$from : '');
            $target = $this->copier->getTheme(is_scalar($to) ? (string)$to : '');

            $results = $this->copier->copy($source, $target, $dryRun, (bool)$input->getOption('replace'));
        } catch (LocalizedException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));

            return 1;
        }

        $copied = 0;

        foreach ($results as $result) {
            if ($result[ 'status' ] === Copier::STATUS_COPIED) {
                $copied++;

                $output->writeln(
                    $dryRun ? sprintf('Would copy: %s (%s)', $result[ 'title' ], $result[ 'type' ]) :
                        sprintf('Copied: %s (%s) as widget %d', $result[ 'title' ], $result[ 'type' ], $result[ 'id' ])
                );
            } else {
                $output->writeln(
                    sprintf('Skipped, already in the target theme: %s (%s)', $result[ 'title' ], $result[ 'type' ])
                );
            }
        }

        $output->writeln(
            sprintf(
                '%s %d of %d widgets from %s to %s.',
                $dryRun ? 'Would copy' : 'Copied',
                $copied,
                count($results),
                $source->getFullPath(),
                $target->getFullPath()
            )
        );

        return 0;
    }
}
