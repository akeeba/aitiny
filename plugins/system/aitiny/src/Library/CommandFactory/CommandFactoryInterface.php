<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\CommandFactory;

defined('_JEXEC') || die;

use Joomla\Console\Command\AbstractCommand;

/**
 * Interface to a CLI command object factory.
 *
 * @since  2.0.0
 */
interface CommandFactoryInterface
{
	/**
	 * Retrieves a CLI command based on the specified command name.
	 *
	 * @param   string  $commandName  The name of the CLI command to retrieve.
	 *
	 * @return  AbstractCommand The instance of the requested CLI command.
	 * @since   2.0.0
	 */
	public function getCLICommand(string $commandName): AbstractCommand;
}