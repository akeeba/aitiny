<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Unit test bootstrap. Loads Composer's autoloader and stand-ins for the handful of Joomla CMS classes the Library
 * code touches. It does not boot Joomla.
 */

define('_JEXEC', 1);
define('AKEEBA_AITINY_DISABLE_LOGGING', 1);

require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * `phing git` runs `composer install --no-dev`, which removes the framework packages these tests need.
 */
if (!class_exists(\Joomla\Registry\Registry::class) || !class_exists(\Joomla\Database\DatabaseDriver::class))
{
	fwrite(STDERR, "The unit tests need the Composer dev dependencies. Run `composer install` and try again.\n");

	exit(1);
}

foreach (
	[
		\Joomla\CMS\Language\Text::class   => 'Text.php',
		\Joomla\CMS\Log\Log::class         => 'Log.php',
		\Joomla\CMS\Factory::class         => 'Factory.php',
		\Joomla\CMS\Uri\Uri::class         => 'Uri.php',
		\Joomla\CMS\Plugin\PluginHelper::class => 'PluginHelper.php',
		\Joomla\CMS\Cache\Controller\CallbackController::class => 'CallbackController.php',
		\Joomla\CMS\User\User::class     => 'User.php',
		\Joomla\CMS\Session\Session::class => 'Session.php',
	] as $class => $file
)
{
	if (!class_exists($class, false))
	{
		require_once __DIR__ . '/Stubs/' . $file;
	}
}

foreach (
	[
		\Joomla\Component\Media\Administrator\Adapter\AdapterInterface::class => 'Media/AdapterInterface.php',
		\Joomla\Component\Media\Administrator\Provider\ProviderManager::class => 'Media/ProviderManager.php',
	] as $class => $file
)
{
	if (!class_exists($class, false) && !interface_exists($class, false))
	{
		require_once __DIR__ . '/Stubs/' . $file;
	}
}

foreach (
	[
		\Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent::class => 'Scheduler/ExecuteTaskEvent.php',
		\Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait::class => 'Scheduler/TaskPluginTrait.php',
	] as $class => $file
)
{
	if (!class_exists($class, false) && !trait_exists($class, false))
	{
		require_once __DIR__ . '/Stubs/' . $file;
	}
}

/**
 * Translate (code which also runs in the CLI) uses the application's language object. Like the Text stub, return
 * the language key, and "KEY:arg1|arg2" for sprintf(), so tests assert on keys, not translations.
 */
\Akeeba\Plugin\System\AITiny\Library\Helper\Translate::setTranslator(
	fn(string $key, array $args): string => $args === [] ? $key : $key . ':' . implode('|', array_map('strval', $args))
);
