<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

/**
 * Validation and normalisation of the AI overlay's AJAX input and output. Pure functions.
 *
 * Methods throwing \InvalidArgumentException signal bad input; the AJAX handlers turn it into HTTP 400. Exception
 * messages never contain the input itself.
 *
 * @since 2.2.0
 */
final class SidecarInput
{
	/**
	 * The most entries of a client-side conversation history (`context`).
	 *
	 * @since 2.2.0
	 */
	public const MAX_CONTEXT = 100;

	/**
	 * The most characters of a message.
	 *
	 * @since 2.2.0
	 */
	public const MAX_MESSAGE_CHARS = 200000;

	/**
	 * The most characters of a generated title.
	 *
	 * @since 2.2.0
	 */
	public const MAX_TITLE_CHARS = 60;

	/**
	 * The most characters of a title the user types.
	 *
	 * @since 2.2.0
	 */
	public const MAX_USER_TITLE_CHARS = 255;

	/**
	 * The most characters of a conversation search.
	 *
	 * @since 2.2.0
	 */
	public const MAX_SEARCH_CHARS = 200;

	/**
	 * The most images per message.
	 *
	 * @since 2.2.0
	 */
	public const MAX_IMAGES = 10;

	/**
	 * Allowed model names.
	 *
	 * @since 2.2.0
	 */
	private const MODEL_PATTERN = '#^[A-Za-z0-9._:/@-]{1,200}$#';

	/**
	 * Normalises a client-side conversation history.
	 *
	 * Accepts a JSON string or an already decoded array (e.g. form fields `context[0][role]`), of entries with `role`
	 * (user or assistant) and `message` (or `content`). Empty input means no history. Blank messages are skipped.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  array<array{role: string, message: string}>
	 * @throws  \InvalidArgumentException  When the input is malformed, too long, or has an invalid role.
	 * @since   2.2.0
	 */
	public static function context(mixed $raw): array
	{
		if ($raw === null || $raw === '' || $raw === [])
		{
			return [];
		}

		if (is_string($raw))
		{
			try
			{
				$raw = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
			}
			catch (\JsonException)
			{
				throw new \InvalidArgumentException('The conversation history is not valid JSON.');
			}
		}

		if (!is_array($raw) || isset($raw['role']))
		{
			throw new \InvalidArgumentException('The conversation history must be a list.');
		}

		if (count($raw) > self::MAX_CONTEXT)
		{
			throw new \InvalidArgumentException('The conversation history is too long.');
		}

		$context = [];

		foreach ($raw as $entry)
		{
			if (!is_array($entry))
			{
				throw new \InvalidArgumentException('Invalid conversation history entry.');
			}

			$role    = $entry['role'] ?? null;
			$message = $entry['message'] ?? $entry['content'] ?? null;

			if (!is_string($role) || !in_array($role, ConversationRepository::ROLES, true) || !is_string($message))
			{
				throw new \InvalidArgumentException('Invalid conversation history entry.');
			}

			if (trim($message) === '')
			{
				continue;
			}

			$context[] = ['role' => $role, 'message' => $message];
		}

		return $context;
	}

	/**
	 * Validates a user message.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  string  The message, unchanged.
	 * @throws  \InvalidArgumentException  When it is not a string, blank, or too long.
	 * @since   2.2.0
	 */
	public static function message(mixed $raw): string
	{
		if (!is_string($raw) || trim($raw) === '')
		{
			throw new \InvalidArgumentException('The message is empty.');
		}

		if (mb_strlen($raw) > self::MAX_MESSAGE_CHARS)
		{
			throw new \InvalidArgumentException('The message is too long.');
		}

		return $raw;
	}

	/**
	 * Splits the `prompt[]` field the editor's AI client sends into text and images.
	 *
	 * Image data URIs become images; the other non-blank strings are joined with blank lines into the message.
	 *
	 * @param   mixed  $raw  The raw `prompt` input: a string or a list of strings.
	 *
	 * @return  array{0: string, 1: string[]}  The message text and the image data URIs.
	 * @since   2.2.0
	 */
	public static function splitPrompt(mixed $raw): array
	{
		$items  = is_array($raw) ? $raw : [$raw];
		$texts  = [];
		$images = [];

		foreach ($items as $item)
		{
			if (!is_string($item) || trim($item) === '')
			{
				continue;
			}

			if (str_starts_with($item, 'data:image/'))
			{
				$images[] = $item;

				continue;
			}

			$texts[] = $item;
		}

		return [implode("\n\n", $texts), $images];
	}

	/**
	 * Splits stored messages into the history and the newest message, which must be the user's.
	 *
	 * @param   object[]  $messages  The conversation's messages, oldest first (role, content).
	 *
	 * @return  array{0: array<array{role: string, content: string}>, 1: string}
	 * @throws  \InvalidArgumentException  When there are no messages or the newest is not the user's.
	 * @since   2.2.0
	 */
	public static function splitStoredMessages(array $messages): array
	{
		$last = end($messages);

		if (!is_object($last) || ($last->role ?? '') !== 'user')
		{
			throw new \InvalidArgumentException('The conversation does not end with a user message.');
		}

		$history = array_map(
			fn(object $message): array => ['role' => (string) $message->role, 'content' => (string) $message->content],
			array_slice($messages, 0, -1)
		);

		return [$history, (string) $last->content];
	}

	/**
	 * Validates a model name.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  string  The trimmed model name; empty when none was given.
	 * @throws  \InvalidArgumentException  When it has characters a model name never has, or is too long.
	 * @since   2.2.0
	 */
	public static function model(mixed $raw): string
	{
		if ($raw === null)
		{
			return '';
		}

		if (!is_string($raw))
		{
			throw new \InvalidArgumentException('Invalid model.');
		}

		$raw = trim($raw);

		if ($raw === '')
		{
			return '';
		}

		if (!preg_match(self::MODEL_PATTERN, $raw))
		{
			throw new \InvalidArgumentException('Invalid model.');
		}

		return $raw;
	}

	/**
	 * Validates a tone of voice key against the known ones.
	 *
	 * @param   mixed     $raw    The raw input.
	 * @param   string[]  $known  The known tone keys.
	 *
	 * @return  string  The key; empty when none was given.
	 * @throws  \InvalidArgumentException  When it is not a known tone.
	 * @since   2.2.0
	 */
	public static function tone(mixed $raw, array $known): string
	{
		if ($raw === null || $raw === '')
		{
			return '';
		}

		if (!is_string($raw) || !in_array($raw, $known, true))
		{
			throw new \InvalidArgumentException('Invalid tone of voice.');
		}

		return $raw;
	}

	/**
	 * Cleans up a title the AI generated: first line, no markup, no surrounding quotes or trailing punctuation, at
	 * most MAX_TITLE_CHARS characters.
	 *
	 * @param   string  $raw  The AI's reply.
	 *
	 * @return  string  Empty when nothing usable is left.
	 * @since   2.2.0
	 */
	public static function generatedTitle(string $raw): string
	{
		$title = strip_tags($raw);
		$lines = preg_split('/\R/u', trim($title)) ?: [];
		$title = '';

		foreach ($lines as $line)
		{
			if (trim($line) !== '')
			{
				$title = trim($line);

				break;
			}
		}

		// Markdown heading markers and emphasis.
		$title = preg_replace('/^#+\s*/u', '', $title) ?? '';
		$title = trim($title, " \t*_`");

		// "Title: …"
		$title = preg_replace('/^title\s*:\s*/iu', '', $title) ?? '';

		$title = self::stripQuotesAndPunctuation($title);
		$title = preg_replace('/\s+/u', ' ', $title) ?? '';

		if (mb_strlen($title) > self::MAX_TITLE_CHARS)
		{
			$title = rtrim(mb_substr($title, 0, self::MAX_TITLE_CHARS));
		}

		return $title;
	}

	/**
	 * Cleans up a title the user typed: no markup, one line, at most MAX_USER_TITLE_CHARS characters.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  string
	 * @throws  \InvalidArgumentException  When nothing is left.
	 * @since   2.2.0
	 */
	public static function userTitle(mixed $raw): string
	{
		$title = is_string($raw) ? strip_tags($raw) : '';
		$title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');

		if ($title === '')
		{
			throw new \InvalidArgumentException('The title is empty.');
		}

		return mb_substr($title, 0, self::MAX_USER_TITLE_CHARS);
	}

	/**
	 * Cleans up a conversation search.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function search(mixed $raw): string
	{
		if (!is_string($raw))
		{
			return '';
		}

		return mb_substr(trim($raw), 0, self::MAX_SEARCH_CHARS);
	}

	/**
	 * Converts attachment metadata sent by the client to the stored form: a list of {name, mime}.
	 *
	 * Accepts a JSON string or a decoded list. Invalid entries are dropped; never fails.
	 *
	 * @param   mixed  $raw  The raw input.
	 *
	 * @return  array<array{name: string, mime: string}>
	 * @since   2.2.0
	 */
	public static function attachmentMetadata(mixed $raw): array
	{
		if (is_string($raw))
		{
			$raw = json_decode($raw, true, 4);
		}

		if (!is_array($raw))
		{
			return [];
		}

		$ret = [];

		foreach (array_slice(array_values($raw), 0, 20) as $entry)
		{
			if (!is_array($entry) || !is_string($entry['name'] ?? null) || !is_string($entry['mime'] ?? null))
			{
				continue;
			}

			$name = trim(strip_tags($entry['name']));
			$mime = strtolower(trim($entry['mime']));

			if ($name === '' || !preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $mime))
			{
				continue;
			}

			$ret[] = ['name' => mb_substr($name, 0, 255), 'mime' => $mime];
		}

		return $ret;
	}

	/**
	 * Converts a stored UTC datetime (Y-m-d H:i:s) to ISO-8601 with a Z suffix.
	 *
	 * @param   string|null  $sqlDate  The stored datetime.
	 *
	 * @return  string|null  NULL for an empty or invalid value.
	 * @since   2.2.0
	 */
	public static function isoDate(?string $sqlDate): ?string
	{
		if ($sqlDate === null || trim($sqlDate) === '' || str_starts_with($sqlDate, '0000-00-00'))
		{
			return null;
		}

		try
		{
			$date = new \DateTimeImmutable($sqlDate, new \DateTimeZone('UTC'));
		}
		catch (\Exception)
		{
			return null;
		}

		return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
	}

	/**
	 * Removes surrounding quotes and trailing punctuation.
	 *
	 * @param   string  $title  The title.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private static function stripQuotesAndPunctuation(string $title): string
	{
		$quotes = '"\'“”‘’«»„‚`';

		do
		{
			$before = $title;
			$title  = trim($title);
			$title  = preg_replace('/^[' . preg_quote($quotes, '/') . ']+|[' . preg_quote($quotes, '/') . ']+$/u', '', $title)
			          ?? '';
			$title  = preg_replace('/[\s.,;:!?。、！？…]+$/u', '', $title) ?? '';
		}
		while ($title !== $before);

		return $title;
	}
}
