<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Memory;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Creates the first version (seed) of a user's memory file.
 *
 * The seed has the user's name and preferred language, and the empty sections the AI and the user fill in later. Its
 * lines carry no date tag, so Dream keeps them forever. It never has the site information: that is added to every
 * request instead, so it stays current.
 *
 * The preferred language is, in this order: the user's own language setting; the most frequent language of the
 * articles they created, ignoring "All" (*); the site's default language.
 *
 * @since 2.2.0
 */
final class MemorySeeder
{
	/**
	 * Returns the native name of a language tag, or NULL when unknown.
	 *
	 * @var   \Closure
	 * @since 2.2.0
	 */
	private \Closure $nativeName;

	/**
	 * Constructor.
	 *
	 * @param   DatabaseInterface  $db          The database driver.
	 * @param   \Closure|null      $nativeName  fn(string $tag): ?string; default: PHP intl, when available.
	 *
	 * @since   2.2.0
	 */
	public function __construct(private DatabaseInterface $db, ?\Closure $nativeName = null)
	{
		$this->nativeName = $nativeName ?? fn(string $tag): ?string => self::intlNativeName($tag);
	}

	/**
	 * Returns the seed of a user's memory file.
	 *
	 * @param   int     $userId        The user.
	 * @param   string  $name          The user's name.
	 * @param   string  $userLanguage  The user's own language setting; empty when they have none.
	 * @param   string  $siteLanguage  The site's default language.
	 *
	 * @return  string  Markdown.
	 * @since   2.2.0
	 */
	public function seed(int $userId, string $name, string $userLanguage, string $siteLanguage): string
	{
		$name     = trim(preg_replace('/\s+/u', ' ', strip_tags($name)) ?? '');
		$language = $this->preferredLanguage($userId, $userLanguage, $siteLanguage);
		$lines    = [
			'# Memory',
			'',
			'- Name: ' . $name,
		];

		if ($language !== '')
		{
			$native  = null;

			try
			{
				$native = ($this->nativeName)($language);
			}
			catch (\Throwable)
			{
				// No native name, then.
			}

			$native  = is_string($native) ? trim(preg_replace('/\s+/u', ' ', $native) ?? '') : '';
			$lines[] = '- Preferred language: ' . $language . ($native !== '' ? ' (' . $native . ')' : '');
		}

		return implode("\n", $lines) . "\n\n## About me\n\n## Preferences\n\n## Decisions\n";
	}

	/**
	 * Returns the user's preferred language tag.
	 *
	 * @param   int     $userId        The user.
	 * @param   string  $userLanguage  The user's own language setting; empty when they have none.
	 * @param   string  $siteLanguage  The site's default language.
	 *
	 * @return  string  A language tag such as en-GB; empty when none is known.
	 * @since   2.2.0
	 */
	public function preferredLanguage(int $userId, string $userLanguage, string $siteLanguage): string
	{
		if (self::isTag($userLanguage))
		{
			return trim($userLanguage);
		}

		$articleLanguage = $this->articleLanguage($userId);

		if ($articleLanguage !== null)
		{
			return $articleLanguage;
		}

		return self::isTag($siteLanguage) ? trim($siteLanguage) : '';
	}

	/**
	 * Returns the most frequent language of the articles the user created, ignoring "All" (*).
	 *
	 * Ties go to the alphabetically first tag, so the result is stable.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  string|null  NULL when the user has no article in a specific language.
	 * @since   2.2.0
	 */
	private function articleLanguage(int $userId): ?string
	{
		if ($userId <= 0)
		{
			return null;
		}

		$db    = $this->db;
		$all   = '*';
		$empty = '';
		$query = $db->createQuery()
			->select([$db->quoteName('language'), 'COUNT(*) AS ' . $db->quoteName('total')])
			->from($db->quoteName('#__content'))
			->where($db->quoteName('created_by') . ' = :user_id')
			->where($db->quoteName('language') . ' <> :all')
			->where($db->quoteName('language') . ' <> :empty')
			->group($db->quoteName('language'))
			->order('COUNT(*) DESC')
			->order($db->quoteName('language') . ' ASC')
			->bind(':user_id', $userId, ParameterType::INTEGER)
			->bind(':all', $all)
			->bind(':empty', $empty);

		try
		{
			foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row)
			{
				if (self::isTag((string) $row->language))
				{
					return trim((string) $row->language);
				}
			}
		}
		catch (\Throwable)
		{
			// No articles table, or the query failed: fall back to the site language.
		}

		return null;
	}

	/**
	 * Is this a plausible language tag, such as en-GB or el-GR?
	 *
	 * @param   string  $tag  The value.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private static function isTag(string $tag): bool
	{
		return (bool) preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', trim($tag));
	}

	/**
	 * Returns the native name of a language with PHP's intl extension, e.g. "Ελληνικά (Ελλάδα)" for el-GR.
	 *
	 * @param   string  $tag  The language tag.
	 *
	 * @return  string|null  NULL when the intl extension is missing or does not know the language.
	 * @since   2.2.0
	 */
	public static function intlNativeName(string $tag): ?string
	{
		if (!class_exists(\Locale::class))
		{
			return null;
		}

		$locale = str_replace('-', '_', $tag);
		$name   = \Locale::getDisplayName($locale, $locale);

		// intl echoes back the locale when it does not know it.
		if (!is_string($name) || $name === '' || strcasecmp($name, $locale) === 0)
		{
			return null;
		}

		return $name;
	}
}
