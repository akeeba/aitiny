<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

defined('_JEXEC') || die;

/**
 * Helpers for preparing prompts for, and parsing replies from, the AI features which expect JSON back.
 *
 * @since  2.2.0
 */
final class AIReply
{
	/**
	 * Decodes a JSON reply, tolerating a Markdown code fence around it.
	 *
	 * @param   string  $reply  The raw AI reply.
	 *
	 * @return  mixed  The decoded JSON; objects are returned as stdClass.
	 * @throws  \JsonException  If the reply is not valid JSON.
	 * @since   2.2.0
	 */
	public static function decodeJson(string $reply): mixed
	{
		if (str_starts_with($reply, '```json'))
		{
			$reply = '```' . substr($reply, 7);
		}

		if (str_starts_with($reply, '`'))
		{
			$reply = trim($reply, '`');
		}

		return json_decode($reply, false, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Truncates text to a specified length while preserving whole words.
	 *
	 * @param   string  $text   The text to truncate
	 * @param   int     $limit  Maximum number of characters
	 *
	 * @return  string  The truncated text
	 * @since   2.2.0
	 */
	public static function truncateText(string $text, int $limit): string
	{
		if (strlen($text) <= $limit)
		{
			return $text;
		}

		$truncated = substr($text, 0, $limit);
		$lastSpace = strrpos($truncated, ' ');

		if ($lastSpace !== false)
		{
			$truncated = substr($truncated, 0, $lastSpace);
		}

		return trim($truncated);
	}

	/**
	 * Keeps strings, in order, until their combined length reaches a character limit; the string crossing the limit
	 * is truncated, and the rest are dropped.
	 *
	 * @param   array  $strings              Array of strings to process
	 * @param   int    $charLimit            Maximum character count
	 * @param   bool   $passThroughDataUris  Pass data:image/… strings through without counting them
	 *
	 * @return  array   Filtered array of strings
	 * @since   2.2.0
	 */
	public static function limitStrings(array $strings, int $charLimit, bool $passThroughDataUris = false): array
	{
		$result     = [];
		$totalChars = 0;

		foreach ($strings as $string)
		{
			if ($passThroughDataUris && str_starts_with($string, 'data:image/'))
			{
				$result[] = $string;

				continue;
			}

			$stringLength = strlen($string);

			if (($totalChars + $stringLength) > $charLimit)
			{
				$result[] = self::truncateText($string, $charLimit - $totalChars);

				break;
			}

			$result[]   = $string;
			$totalChars += $stringLength;
		}

		return $result;
	}
}
