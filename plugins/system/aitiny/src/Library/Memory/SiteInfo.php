<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Memory;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;

/**
 * Describes the site's software for the AI, e.g. "Joomla! 5.4.1, MySQL 8.0.36, PHP 8.3.6".
 *
 * Generated per request, so it is always current; never stored in the memory file.
 *
 * @since 3.0.0
 */
final class SiteInfo
{
	/**
	 * Display names of Joomla's database server types.
	 *
	 * @since 3.0.0
	 */
	private const SERVER_NAMES = [
		'mysql'      => 'MySQL',
		'mariadb'    => 'MariaDB',
		'postgresql' => 'PostgreSQL',
		'sqlite'     => 'SQLite',
		'mssql'      => 'Microsoft SQL Server',
		'oracle'     => 'Oracle',
	];

	/**
	 * Describes the site's Joomla, database server, and PHP versions.
	 *
	 * @param   DatabaseInterface  $db             The site's database driver.
	 * @param   string|null        $joomlaVersion  The Joomla version; NULL for JVERSION.
	 * @param   string|null        $phpVersion     The PHP version; NULL for PHP_VERSION.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public static function describe(
		DatabaseInterface $db, ?string $joomlaVersion = null, ?string $phpVersion = null
	): string
	{
		$joomlaVersion ??= \defined('JVERSION') ? (string) \constant('JVERSION') : '';
		$phpVersion    ??= PHP_VERSION;

		$parts = [trim('Joomla! ' . $joomlaVersion)];

		$database = self::database($db);

		if ($database !== '')
		{
			$parts[] = $database;
		}

		$parts[] = 'PHP ' . $phpVersion;

		return implode(', ', $parts);
	}

	/**
	 * Describes the database server, e.g. "MariaDB 10.11.6".
	 *
	 * @param   DatabaseInterface  $db  The database driver.
	 *
	 * @return  string  Empty when the server cannot tell.
	 * @since   3.0.0
	 */
	private static function database(DatabaseInterface $db): string
	{
		try
		{
			$type    = strtolower((string) $db->getServerType());
			$version = (string) $db->getVersion();
		}
		catch (\Throwable)
		{
			return '';
		}

		// MariaDB reports itself through the MySQL drivers, e.g. "10.11.6-MariaDB-0+deb12u1".
		if ($type === 'mysql' && stripos($version, 'mariadb') !== false)
		{
			$type = 'mariadb';
		}

		$name = self::SERVER_NAMES[$type] ?? ($type === '' ? '' : ucfirst($type));

		if (preg_match('/\d+(?:\.\d+)*/', $version, $matches))
		{
			$version = $matches[0];
		}
		else
		{
			$version = '';
		}

		return trim($name . ' ' . $version);
	}
}
