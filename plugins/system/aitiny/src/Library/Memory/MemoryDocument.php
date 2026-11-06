<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Memory;

\defined('_JEXEC') || die;

/**
 * Pure functions on the Markdown text of a memory file, which enforce Dream's rules in PHP.
 *
 * A memory file is made of lines. Blank lines and headings are its structure. Every other line (a list item, a
 * paragraph line, …) is an entry, which is either:
 *
 * - **tagged**: it ends with a month date tag, e.g. `- Prefers TinyMCE over JCE. (2026-11)`. Dream writes every line
 *   it adds, changes or confirms with this month's tag. Tagged lines expire, and are the first dropped to stay within
 *   the size limit;
 * - **untagged**: written by the user (or the seed). Permanent: Dream may not change, move out or drop them.
 *
 * What a line says, and replacing an older line which a newer one contradicts, is the AI model's job; this class only
 * guards the result.
 *
 * @since 2.2.0
 */
final class MemoryDocument
{
	/**
	 * The most characters a memory file may have, once normalised. A line break counts as one character.
	 *
	 * @since 2.2.0
	 */
	public const CAP = 4000;

	/**
	 * A month date tag at the end of a line; captures the year and the month.
	 *
	 * @since 2.2.0
	 */
	public const TAG_PATTERN = '/\s\((\d{4})-(\d{2})\)\s*$/u';

	/**
	 * A rewrite of a previous version at least this long…
	 *
	 * @since 2.2.0
	 */
	public const SHRINK_MIN_PREVIOUS = 400;

	/**
	 * …is rejected when it is shorter than this fraction of the previous version.
	 *
	 * @since 2.2.0
	 */
	public const SHRINK_RATIO = 0.5;

	/**
	 * Normalises memory file text: LF line breaks, no leading or trailing blank space.
	 *
	 * The same normalisation as MemoryFileControls::normalise(), so both count characters the same way.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function normalise(string $text): string
	{
		return trim(str_replace(["\r\n", "\r"], "\n", $text));
	}

	/**
	 * Returns the length of the text, once normalised, in characters.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  int
	 * @since   2.2.0
	 */
	public static function length(string $text): int
	{
		return mb_strlen(self::normalise($text), 'UTF-8');
	}

	/**
	 * Is the line part of the document's structure (blank, or a heading), rather than an entry?
	 *
	 * @param   string  $line  One line.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function isStructure(string $line): bool
	{
		return trim($line) === '' || preg_match('/^\s{0,3}#{1,6}(\s|$)/u', $line) === 1;
	}

	/**
	 * Returns the date tag of an entry line, as a month number (year × 12 + month − 1).
	 *
	 * @param   string  $line  One line.
	 *
	 * @return  int|null  NULL for structure lines, untagged lines, and tags which are not a valid month.
	 * @since   2.2.0
	 */
	public static function tagOf(string $line): ?int
	{
		if (self::isStructure($line) || !preg_match(self::TAG_PATTERN, $line, $matches))
		{
			return null;
		}

		$year  = (int) $matches[1];
		$month = (int) $matches[2];

		if ($month < 1 || $month > 12)
		{
			return null;
		}

		return $year * 12 + $month - 1;
	}

	/**
	 * Is the line an entry without a date tag, i.e. written by the user?
	 *
	 * @param   string  $line  One line.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function isUntaggedEntry(string $line): bool
	{
		return !self::isStructure($line) && self::tagOf($line) === null;
	}

	/**
	 * Returns the date tag of a point in time, e.g. `2026-11`, in UTC.
	 *
	 * @param   \DateTimeInterface  $now  The point in time.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function monthTag(\DateTimeInterface $now): string
	{
		return \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m');
	}

	/**
	 * Are all untagged entries of the previous version still in the new one, word for word?
	 *
	 * Lines are compared with leading and trailing white space removed and runs of white space collapsed. An untagged
	 * line which appears twice must appear twice. An untagged line which gained a date tag is not preserved: it would
	 * then expire.
	 *
	 * @param   string  $previous  The previous version.
	 * @param   string  $new       The new version.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function untaggedLinesPreserved(string $previous, string $new): bool
	{
		$available = self::untaggedCounts($new);

		foreach (self::untaggedCounts($previous) as $line => $count)
		{
			if (($available[$line] ?? 0) < $count)
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Adds this month's date tag to the new version's untagged entries which are not untagged entries of the previous
	 * version.
	 *
	 * Dream must tag every line it writes. A line it wrote without a tag would otherwise count as written by the user,
	 * and become permanent.
	 *
	 * @param   string              $previous  The previous version.
	 * @param   string              $new       The new version.
	 * @param   \DateTimeInterface  $now       The current time.
	 *
	 * @return  string  The new version, normalised.
	 * @since   2.2.0
	 */
	public static function tagNewUntaggedLines(string $previous, string $new, \DateTimeInterface $now): string
	{
		$remaining = self::untaggedCounts($previous);
		$tag       = ' (' . self::monthTag($now) . ')';
		$lines     = self::lines($new);

		foreach ($lines as $i => $line)
		{
			if (!self::isUntaggedEntry($line))
			{
				continue;
			}

			$key = self::comparable($line);

			if (($remaining[$key] ?? 0) > 0)
			{
				$remaining[$key]--;

				continue;
			}

			$lines[$i] = rtrim($line) . $tag;
		}

		return self::normalise(implode("\n", $lines));
	}

	/**
	 * Replaces date tags later than the current month with the current month's tag.
	 *
	 * A tag in the future would keep a line from expiring for too long.
	 *
	 * @param   string              $text  The text.
	 * @param   \DateTimeInterface  $now   The current time.
	 *
	 * @return  string  The text, normalised.
	 * @since   2.2.0
	 */
	public static function clampFutureTags(string $text, \DateTimeInterface $now): string
	{
		$current = self::monthNumber($now);
		$tag     = ' (' . self::monthTag($now) . ')';
		$lines   = self::lines($text);

		foreach ($lines as $i => $line)
		{
			$month = self::tagOf($line);

			if ($month !== null && $month > $current)
			{
				$lines[$i] = preg_replace(self::TAG_PATTERN, $tag, $line);
			}
		}

		return self::normalise(implode("\n", $lines));
	}

	/**
	 * Drops the tagged entries whose tag is more than a number of months older than the current month.
	 *
	 * With 12 months, in November 2026 a line tagged (2025-11) is kept and a line tagged (2025-10) is dropped.
	 * Untagged lines and the structure are kept.
	 *
	 * @param   string              $text    The text.
	 * @param   \DateTimeInterface  $now     The current time.
	 * @param   int                 $months  The age, in months, beyond which a tagged line is dropped; 0 or less to keep
	 *                                       every line.
	 *
	 * @return  string  The text, normalised.
	 * @since   2.2.0
	 */
	public static function pruneExpired(string $text, \DateTimeInterface $now, int $months): string
	{
		if ($months <= 0)
		{
			return self::normalise($text);
		}

		$current = self::monthNumber($now);
		$lines   = array_filter(
			self::lines($text),
			function (string $line) use ($current, $months): bool {
				$month = self::tagOf($line);

				return $month === null || $current - $month <= $months;
			}
		);

		return self::normalise(implode("\n", $lines));
	}

	/**
	 * Drops tagged entries, oldest tag first and, among equal tags, the earliest line first, until the text is within
	 * the limit.
	 *
	 * Untagged lines and the structure are never dropped, so the result may still be over the limit when they alone
	 * are.
	 *
	 * @param   string  $text  The text.
	 * @param   int     $cap   The most characters, once normalised.
	 *
	 * @return  string  The text, normalised.
	 * @since   2.2.0
	 */
	public static function enforceCap(string $text, int $cap = self::CAP): string
	{
		$text = self::normalise($text);

		if (mb_strlen($text, 'UTF-8') <= $cap)
		{
			return $text;
		}

		$lines      = self::lines($text);
		$candidates = [];

		foreach ($lines as $i => $line)
		{
			$month = self::tagOf($line);

			if ($month !== null)
			{
				$candidates[] = [$month, $i];
			}
		}

		// Oldest tag first; among equal tags, the earliest line first.
		usort($candidates, fn(array $a, array $b): int => $a <=> $b);

		foreach ($candidates as [, $i])
		{
			unset($lines[$i]);

			$text = self::normalise(implode("\n", $lines));

			if (mb_strlen($text, 'UTF-8') <= $cap)
			{
				break;
			}
		}

		return $text;
	}

	/**
	 * May a rewrite replace the previous version?
	 *
	 * Rejected when empty, over the limit, or drastically shorter than a previous version of SHRINK_MIN_PREVIOUS
	 * characters or more (less than SHRINK_RATIO of it). Whether the user's lines survived is untaggedLinesPreserved().
	 *
	 * @param   string  $previous  The previous version; empty when there is none.
	 * @param   string  $new       The rewrite.
	 * @param   int     $cap       The most characters, once normalised.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function validateRewrite(string $previous, string $new, int $cap = self::CAP): bool
	{
		$newLength      = self::length($new);
		$previousLength = self::length($previous);

		if ($newLength === 0 || $newLength > $cap)
		{
			return false;
		}

		return $previousLength < self::SHRINK_MIN_PREVIOUS || $newLength >= $previousLength * self::SHRINK_RATIO;
	}

	/**
	 * Splits normalised text into lines.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  string[]
	 * @since   2.2.0
	 */
	private static function lines(string $text): array
	{
		$text = self::normalise($text);

		return $text === '' ? [] : explode("\n", $text);
	}

	/**
	 * Returns how many times each untagged entry appears, keyed by its comparable form.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  array<string, int>
	 * @since   2.2.0
	 */
	private static function untaggedCounts(string $text): array
	{
		$counts = [];

		foreach (self::lines($text) as $line)
		{
			if (self::isUntaggedEntry($line))
			{
				$key          = self::comparable($line);
				$counts[$key] = ($counts[$key] ?? 0) + 1;
			}
		}

		return $counts;
	}

	/**
	 * Returns a line with leading and trailing white space removed, and runs of white space collapsed.
	 *
	 * @param   string  $line  One line.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private static function comparable(string $line): string
	{
		return preg_replace('/\s+/u', ' ', trim($line));
	}

	/**
	 * Returns the month number (year × 12 + month − 1) of a point in time, in UTC.
	 *
	 * @param   \DateTimeInterface  $now  The point in time.
	 *
	 * @return  int
	 * @since   2.2.0
	 */
	private static function monthNumber(\DateTimeInterface $now): int
	{
		[$year, $month] = array_map('intval', explode('-', self::monthTag($now)));

		return $year * 12 + $month - 1;
	}
}
