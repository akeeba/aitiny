<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

\defined('_JEXEC') || die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;

/**
 * Installation script for the System - AITiny plugin.
 *
 * Prevents the plugin from being installed on unsupported Joomla! and PHP versions.
 *
 * @since 2.0.2
 */
class PlgSystemAitinyInstallerScript
{
	/**
	 * The minimum Joomla! version required to install this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private const MINIMUM_JOOMLA = '5.4.0';

	/**
	 * The minimum PHP version required to install this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private const MINIMUM_PHP = '8.1.0';

	/**
	 * Runs before installation, update, or uninstallation of the plugin.
	 *
	 * @param   string            $type    Installation type: install, update, discover_install, or uninstall.
	 * @param   InstallerAdapter  $parent  The parent installer adapter.
	 *
	 * @return  boolean  False to abort the installation.
	 * @since   2.0.2
	 */
	public function preflight(string $type, InstallerAdapter $parent): bool
	{
		// Never block the removal of an already installed plugin.
		if ($type === 'uninstall')
		{
			return true;
		}

		if (version_compare(PHP_VERSION, self::MINIMUM_PHP, 'lt'))
		{
			$this->enqueueError(
				sprintf(
					'AITiny requires PHP %s or later. You are currently using PHP %s. Please ask your host to upgrade PHP.',
					self::MINIMUM_PHP,
					PHP_VERSION
				)
			);

			return false;
		}

		if (version_compare(JVERSION, self::MINIMUM_JOOMLA, 'lt'))
		{
			$this->enqueueError(
				sprintf(
					'AITiny requires Joomla! %s or later. You are currently using Joomla! %s. Please update Joomla! before installing this plugin.',
					self::MINIMUM_JOOMLA,
					JVERSION
				)
			);

			return false;
		}

		return true;
	}

	/**
	 * Displays an error message to the user, if there is an application to display it with.
	 *
	 * @param   string  $message  The message to display.
	 *
	 * @return  void
	 * @since   2.0.2
	 */
	private function enqueueError(string $message): void
	{
		try
		{
			$app = Factory::getApplication();
		}
		catch (Throwable $e)
		{
			$app = null;
		}

		if ($app instanceof CMSApplicationInterface)
		{
			$app->enqueueMessage($message, 'error');

			return;
		}

		echo $message . "\n";
	}
}
