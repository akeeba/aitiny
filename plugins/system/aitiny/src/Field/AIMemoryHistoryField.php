<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\RadioField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Throwable;

/**
 * The stored versions of the current user's memory file, as a "Restore this version on save" radio list.
 *
 * The first option (value 0) keeps the current version. Each older version is an option whose value is its ID, labelled
 * with its date, where it came from, and its first line. The user ID comes from the `userid` attribute, which
 * UserProfileTrait sets to the current user's (only the owner sees this field); the save re-checks ownership.
 *
 * @since 2.2.0
 */
class AIMemoryHistoryField extends RadioField
{
	/**
	 * The form field type.
	 *
	 * @var   string
	 * @since 2.2.0
	 */
	protected $type = 'AIMemoryHistory';

	/**
	 * The most characters of a version's first line shown.
	 *
	 * @since 2.2.0
	 */
	private const FIRST_LINE_LENGTH = 80;

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function getOptions()
	{
		$versions = $this->getVersions();
		$current  = array_shift($versions);
		$options  = [];

		$options[] = (object) [
			'value' => '0',
			'text'  => $current === null
				? $this->escape(Text::_('PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_HISTORY_NONE'))
				: $this->escape(
					Text::sprintf('PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_HISTORY_KEEP', $this->describe($current))
				),
		];

		foreach ($versions as $version)
		{
			$options[] = (object) [
				'value' => (string) (int) $version->id,
				'text'  => $this->escape($this->describe($version)),
			];
		}

		return $options;
	}

	/**
	 * Returns the stored versions of the user's memory file, newest (the current one) first.
	 *
	 * @return  object[]
	 * @since   2.2.0
	 */
	private function getVersions(): array
	{
		$userId = (int) $this->element['userid'];

		if ($userId <= 0)
		{
			return [];
		}

		try
		{
			$plugin = Factory::getApplication()->bootPlugin('aitiny', 'system');

			return $plugin instanceof AITiny ? $plugin->getMemoryRepository()->history($userId) : [];
		}
		catch (Throwable)
		{
			return [];
		}
	}

	/**
	 * Describes a version: date, source, first line.
	 *
	 * @param   object  $version  The version {id, content, source, created}.
	 *
	 * @return  string  Plain text; not escaped.
	 * @since   2.2.0
	 */
	private function describe(object $version): string
	{
		try
		{
			$date = HTMLHelper::date((string) $version->created, Text::_('DATE_FORMAT_LC5'));
		}
		catch (Throwable)
		{
			$date = (string) $version->created;
		}

		$sourceKey = 'PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_SOURCE_' . strtoupper((string) $version->source);
		$source    = Text::_($sourceKey);
		$source    = $source === $sourceKey ? (string) $version->source : $source;

		return Text::sprintf(
			'PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_HISTORY_VERSION',
			$date,
			$source,
			$this->firstLine((string) $version->content)
		);
	}

	/**
	 * Returns the first line with text of a memory file, without Markdown heading or list markers, shortened.
	 *
	 * @param   string  $content  The memory file.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function firstLine(string $content): string
	{
		foreach (preg_split('/\R/u', $content) ?: [] as $line)
		{
			$line = trim(preg_replace('/^\s*(?:#+|[-*+]|\d+[.)])\s*/u', '', $line) ?? '');

			if ($line === '')
			{
				continue;
			}

			return mb_strlen($line, 'UTF-8') > self::FIRST_LINE_LENGTH
				? rtrim(mb_substr($line, 0, self::FIRST_LINE_LENGTH - 1, 'UTF-8')) . '…'
				: $line;
		}

		return '';
	}

	/**
	 * Escapes text for HTML. The radio layout outputs option texts as they are.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function escape(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
