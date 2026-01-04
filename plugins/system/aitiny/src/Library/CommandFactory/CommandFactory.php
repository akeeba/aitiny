<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\CommandFactory;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny;
use Joomla\Application\ApplicationInterface;
use Joomla\Console\Command\AbstractCommand;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * CLI command object factory.
 *
 * @since  2.0.0
 */
class CommandFactory implements CommandFactoryInterface, DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * Constructor method to initialise the class with required dependencies.
	 *
	 * @param   ApplicationInterface  $app  Joomla application object.
	 * @param   DatabaseInterface     $db   Database object instance.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function __construct(
		private ApplicationInterface $app,
		DatabaseInterface $db
	)
	{
		$this->setDatabase($db);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function getCLICommand(string $commandName): AbstractCommand
	{
		$classFQN = substr(AITiny::class, 0, -6) . 'CliCommand\\' . ucfirst($commandName);

		if (!class_exists($classFQN))
		{
			throw new \RuntimeException(sprintf('Unknown AITiny CLI command class ‘%s’.', $commandName));
		}

		$classParents = class_parents($classFQN);

		if (!in_array(AbstractCommand::class, $classParents))
		{
			throw new \RuntimeException(sprintf('Invalid AITiny CLI command object ‘%s’.', $commandName));
		}

		$o = new $classFQN;

		if (method_exists($o, 'setApplication'))
		{
			$o->setApplication($this->app);
		}

		if ($o instanceof DatabaseAwareInterface)
		{
			$o->setDatabase($this->getDatabase());
		}

		return $o;
	}
}