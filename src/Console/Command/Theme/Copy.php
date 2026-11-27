<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\WidgetThemeCopy\Console\Command\Theme;

use Infrangible\Core\Console\Command\Command;
use Magento\Framework\App\Area;
use Symfony\Component\Console\Input\InputOption;

/**
 * Console command widget:theme:copy: copies the widgets of one theme to another theme.
 */
class Copy extends Command
{
    /**
     * Returns the name of the command.
     *
     * @return string
     */
    protected function getCommandName(): string
    {
        return 'widget:theme:copy';
    }

    /**
     * Returns the description of the command.
     *
     * @return string
     */
    protected function getCommandDescription(): string
    {
        return 'Copy the widgets of a theme to another theme, for example after switching to a new theme';
    }

    /**
     * Returns the options of the command.
     *
     * @return array
     * @phpstan-return array<InputOption>
     */
    protected function getCommandDefinition(): array
    {
        return [
            new InputOption('from', null, InputOption::VALUE_REQUIRED, 'The theme to copy from, e.g. Magento/luma'),
            new InputOption('to', null, InputOption::VALUE_REQUIRED, 'The theme to copy to, e.g. Vendor/theme'),
            new InputOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would be copied'),
            new InputOption(
                'replace',
                null,
                InputOption::VALUE_NONE,
                'Replace widgets of the target theme with the same type and title instead of skipping them'
            )
        ];
    }

    /**
     * Returns the class name of the script that the command runs.
     *
     * @return string
     */
    protected function getClassName(): string
    {
        return Script\Copy::class;
    }

    /**
     * Returns the area that the script runs in.
     *
     * @return string
     */
    protected function getArea(): string
    {
        return Area::AREA_ADMINHTML;
    }
}
