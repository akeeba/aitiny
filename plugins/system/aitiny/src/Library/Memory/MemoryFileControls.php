<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Memory;

\defined('_JEXEC') || die;

/**
 * Applies the memory file controls of the user's own profile: delete, restore a version, edit.
 *
 * The order is fixed: delete (which ends processing), then restore, then the edited content. The edited content is
 * saved, as source `user`, only when it differs from the version which was current when the profile was opened, and
 * from the version current after a restore; an emptied editor is not a change (deleting is what the Delete control is
 * for).
 *
 * @since 2.2.0
 */
final class MemoryFileControls
{
	/**
	 * The most characters a memory file may have. A line break counts as one character.
	 *
	 * The same limit as Dream's, MemoryDocument::CAP.
	 *
	 * @since 2.2.0
	 */
	public const CAP = MemoryDocument::CAP;

	/**
	 * The modifiers of formValidationRegex().
	 *
	 * @since 2.2.0
	 */
	public const FORM_VALIDATION_MODIFIERS = 's';

	/**
	 * Constructor.
	 *
	 * @param   MemoryRepository  $memory  The memory file store.
	 *
	 * @since   2.2.0
	 */
	public function __construct(private MemoryRepository $memory)
	{
	}

	/**
	 * Normalises memory file text: LF line breaks, no leading or trailing blank space.
	 *
	 * @param   string  $content  The text.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function normalise(string $content): string
	{
		return trim(str_replace(["\r\n", "\r"], "\n", $content));
	}

	/**
	 * Is the text longer than the memory file's limit, once normalised?
	 *
	 * @param   string  $content  The text.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function isTooLong(string $content): bool
	{
		return mb_strlen(self::normalise($content), 'UTF-8') > self::CAP;
	}

	/**
	 * Returns the regular expression (without delimiters) of Joomla's `regex` form rule which enforces CAP.
	 *
	 * Use it with FORM_VALIDATION_MODIFIERS (`s`); Joomla adds `u`. Browsers send textarea line breaks as CRLF, and
	 * `\r?.` counts CRLF as one character, as normalise() does. Leading and trailing blank space is not exempt, which
	 * only makes the form check a little stricter than the save. Do not use alternatives (`\R|\N`) in the group: PCRE
	 * expands a bounded repeat of a group, and the compiled pattern becomes too large.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function formValidationRegex(): string
	{
		return sprintf('^(?:\r?.){0,%d}+\z', self::CAP);
	}

	/**
	 * Applies the controls to the user's memory file.
	 *
	 * @param   int          $userId     The user, who must be the one who submitted the controls.
	 * @param   bool         $delete     Delete the memory file and all its history.
	 * @param   int          $restoreId  The ID of a version to restore; 0 for none.
	 * @param   string|null  $content    The editor's content; NULL when the editor was not submitted.
	 * @param   bool         $maySave    May new content be saved? False when the user may not use the memory file.
	 *
	 * @return  array{deleted: bool, restored: bool, saved: bool, tooLong: bool}
	 * @since   2.2.0
	 */
	public function apply(int $userId, bool $delete, int $restoreId, ?string $content, bool $maySave = true): array
	{
		$result = ['deleted' => false, 'restored' => false, 'saved' => false, 'tooLong' => false];

		if ($userId <= 0)
		{
			return $result;
		}

		$original = $this->memory->current($userId);

		if ($delete)
		{
			$this->memory->deleteForUser($userId);
			$result['deleted'] = true;

			return $result;
		}

		if ($restoreId > 0 && $original !== null && $restoreId !== $original->id)
		{
			$result['restored'] = $this->memory->rollback($userId, $restoreId) !== null;
		}

		if ($content === null || !$maySave)
		{
			return $result;
		}

		$new = self::normalise($content);

		// An emptied editor, or the content the profile was opened with: nothing was edited.
		if ($new === '' || $new === self::normalise((string) ($original->content ?? '')))
		{
			return $result;
		}

		if (mb_strlen($new, 'UTF-8') > self::CAP)
		{
			$result['tooLong'] = true;

			return $result;
		}

		$current = $result['restored'] ? $this->memory->current($userId) : $original;

		if ($current !== null && $new === self::normalise((string) $current->content))
		{
			return $result;
		}

		$this->memory->save($userId, $new, 'user');
		$result['saved'] = true;

		return $result;
	}
}
