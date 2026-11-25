<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

\defined('_JEXEC') || die;

use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;

/**
 * AITiny's own plugin Access (`#__extensions.access`), which must always be Public.
 *
 * Joomla loads a plugin only for users who have the plugin's Access level. The command line, Scheduled Tasks and the
 * Joomla API load plugins as a guest, so with any Access other than Public AITiny silently does not load there: its
 * CLI commands, Dream's Scheduled Tasks, its API endpoints and the clean-up of a user deleted from the CLI stop working.
 *
 * @since 3.0.0
 */
final class PluginAccessLevel
{
	/**
	 * The Public view level.
	 *
	 * @since 3.0.0
	 */
	public const PUBLIC_VIEW_LEVEL = 1;

	/**
	 * Notice for a user who can fix the Access: it carries the "Set the Access to Public" button.
	 *
	 * @since 3.0.0
	 */
	public const NOTICE_FIX = 'fix';

	/**
	 * Notice for a user who cannot edit plugins: it asks them to contact an administrator.
	 *
	 * @since 3.0.0
	 */
	public const NOTICE_ASK = 'ask';

	/**
	 * The AJAX task which sets the Access to Public.
	 *
	 * @since 3.0.0
	 */
	public const FIX_TASK = 'fixAccess';

	/**
	 * Constructor.
	 *
	 * @param   DatabaseInterface  $db  The site's database driver.
	 *
	 * @since   3.0.0
	 */
	public function __construct(private DatabaseInterface $db)
	{
	}

	/**
	 * Reads AITiny's stored Access, and the title of that view level.
	 *
	 * @return  array{level: int, title: string|null}|null  NULL when AITiny's row does not exist. The title is NULL
	 *                                                     when the view level does not exist (it was deleted).
	 * @since   3.0.0
	 */
	public function read(): ?array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select([$db->quoteName('e.access'), $db->quoteName('v.title')])
			->from($db->quoteName('#__extensions', 'e'))
			->join('LEFT', $db->quoteName('#__viewlevels', 'v'), $db->quoteName('v.id') . ' = ' . $db->quoteName('e.access'));

		$this->whereAITiny($query, 'e.');
		$query->setLimit(1);

		$row = $db->setQuery($query)->loadAssoc();

		if (!is_array($row))
		{
			return null;
		}

		return [
			'level' => (int) $row['access'],
			'title' => isset($row['title']) && $row['title'] !== '' ? (string) $row['title'] : null,
		];
	}

	/**
	 * Sets AITiny's stored Access to Public.
	 *
	 * The caller must clean the `com_plugins` cache afterwards, as core's plugin model does when it saves a plugin.
	 *
	 * @return  void
	 * @throws  \RuntimeException  When the database update fails.
	 * @since   3.0.0
	 */
	public function makePublic(): void
	{
		$db     = $this->db;
		$public = self::PUBLIC_VIEW_LEVEL;
		$query  = $db->createQuery()
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('access') . ' = :access')
			->bind(':access', $public, ParameterType::INTEGER);

		$this->whereAITiny($query, '');

		$db->setQuery($query)->execute();
	}

	/**
	 * Is this stored Access the one AITiny needs?
	 *
	 * @param   int|null  $level  The stored Access; NULL when unknown.
	 *
	 * @return  bool  TRUE for Public, and when the Access is unknown (nothing to warn about).
	 * @since   3.0.0
	 */
	public static function isPublic(?int $level): bool
	{
		return $level === null || $level === self::PUBLIC_VIEW_LEVEL;
	}

	/**
	 * Could this user see the notice at all? Decides whether the stored Access needs to be read.
	 *
	 * @param   bool  $usesAITiny      Can the user use any of AITiny's features?
	 * @param   bool  $canEditPlugins  Does the user have core.edit on com_plugins?
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public static function canSeeNotice(bool $usesAITiny, bool $canEditPlugins): bool
	{
		return $usesAITiny || $canEditPlugins;
	}

	/**
	 * Which notice, if any, a user gets.
	 *
	 * @param   int|null  $level           The stored Access; NULL when unknown.
	 * @param   bool      $usesAITiny      Can the user use any of AITiny's features?
	 * @param   bool      $canEditPlugins  Does the user have core.edit on com_plugins?
	 *
	 * @return  string|null  NOTICE_FIX, NOTICE_ASK, or NULL for no notice.
	 * @since   3.0.0
	 */
	public static function noticeFor(?int $level, bool $usesAITiny, bool $canEditPlugins): ?string
	{
		if (self::isPublic($level) || !self::canSeeNotice($usesAITiny, $canEditPlugins))
		{
			return null;
		}

		return $canEditPlugins ? self::NOTICE_FIX : self::NOTICE_ASK;
	}

	/**
	 * Is this request AITiny's own plugin edit page? Its options show the Access warning as a form field instead.
	 *
	 * @param   string  $option       The request's `option`.
	 * @param   string  $view         The request's `view`.
	 * @param   int     $extensionId  The request's `extension_id`.
	 * @param   int     $pluginId     AITiny's extension ID.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public static function isOwnEditPage(string $option, string $view, int $extensionId, int $pluginId): bool
	{
		return $pluginId > 0
		       && strtolower($option) === 'com_plugins'
		       && strtolower($view) === 'plugin'
		       && $extensionId === $pluginId;
	}

	/**
	 * The relative backend URL of the link which sets the Access to Public.
	 *
	 * @param   string  $formToken  The session's anti-CSRF token name.
	 * @param   string  $returnUrl  Where to go afterwards; the handler only follows internal URLs.
	 *
	 * @return  string  Not HTML-escaped.
	 * @since   3.0.0
	 */
	public static function fixUrl(string $formToken, string $returnUrl): string
	{
		return 'index.php?option=com_ajax&plugin=aitiny&group=system&format=raw&aktask=' . self::FIX_TASK
		       . '&' . rawurlencode($formToken) . '=1'
		       . '&return=' . rawurlencode(base64_encode($returnUrl));
	}

	/**
	 * Decodes the `return` parameter of the fix link.
	 *
	 * @param   string  $encoded  The base64-encoded URL.
	 *
	 * @return  string|null  The URL, or NULL when it is missing or not valid base64.
	 * @since   3.0.0
	 */
	public static function decodeReturnUrl(string $encoded): ?string
	{
		if ($encoded === '')
		{
			return null;
		}

		$decoded = base64_decode($encoded, true);

		return is_string($decoded) && $decoded !== '' ? $decoded : null;
	}

	/**
	 * The name to show for the stored Access: its view level title, or the level's ID when the level is missing.
	 *
	 * @param   array{level: int, title: string|null}  $stored  What read() returned.
	 *
	 * @return  string  Not HTML-escaped.
	 * @since   3.0.0
	 */
	public static function levelName(array $stored): string
	{
		$title = trim((string) ($stored['title'] ?? ''));

		return $title !== ''
			? $title
			: Text::sprintf('PLG_SYSTEM_AITINY_ACCESSCHECK_UNKNOWN_LEVEL', (int) ($stored['level'] ?? 0));
	}

	/**
	 * Limits a query to AITiny's row of #__extensions.
	 *
	 * @param   DatabaseQuery  $query   The query.
	 * @param   string         $prefix  The table alias with its dot, or an empty string.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function whereAITiny(DatabaseQuery $query, string $prefix): void
	{
		$db      = $this->db;
		$type    = 'plugin';
		$folder  = 'system';
		$element = 'aitiny';

		$query
			->where($db->quoteName($prefix . 'type') . ' = :type')
			->where($db->quoteName($prefix . 'folder') . ' = :folder')
			->where($db->quoteName($prefix . 'element') . ' = :element')
			->bind(':type', $type)
			->bind(':folder', $folder)
			->bind(':element', $element);
	}
}
