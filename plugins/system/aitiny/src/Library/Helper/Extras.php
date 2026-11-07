<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;

/**
 * Extension-specific information ("extras") which third-party extensions add to AI prompts.
 *
 * Extensions publish extras in the `plg_system_aitiny_extras` script options, keyed by a string of their choosing:
 *
 * ```php
 * $document->addScriptOptions('plg_system_aitiny_extras', [
 *     'com_example' => [
 *         'title'       => 'Product data',
 *         'content'     => 'Markdown, HTML or plain text',
 *         'attachments' => ['images/foo.jpg', 'local-images:/bar.png', '/abs/path/spec.pdf', 'https://example.com/a.jpg'],
 *     ],
 * ]);
 * ```
 *
 * The lifecycle has two halves:
 * - Page render (forPage): the attachments are resolved and replaced by tokens (see ExtrasSigner), so the browser
 *   never sees server paths, and cannot substitute its own.
 * - AI request (buildPrompt): the browser sends the extras back; tokens are verified, and the extras are turned into
 *   prompt items: text, embedded files, inlined text files, and URLs for the AI service to fetch itself.
 *
 * @since 3.0.0
 */
abstract class Extras
{
	/**
	 * The script options key extensions publish their extras under.
	 *
	 * @since 3.0.0
	 */
	public const OPTION_KEY = 'plg_system_aitiny_extras';

	/**
	 * Maximum size of a text file inlined into the prompt (256 KiB, tens of thousands of tokens).
	 *
	 * @since 3.0.0
	 */
	public const MAX_INLINE_TEXT_BYTES = 262144;

	/**
	 * Maximum number of notices reported back to the user.
	 *
	 * @since 3.0.0
	 */
	public const MAX_NOTICES = 10;

	/**
	 * MIME types, besides text/*, which are inlined into the prompt as text.
	 *
	 * @since 3.0.0
	 */
	private const TEXT_MIME_TYPES = [
		'application/json',
		'application/xml',
		'application/x-ndjson',
		'application/csv',
		'application/x-yaml',
		'application/yaml',
	];

	/**
	 * MIME types of attachments given by URL, guessed from the extension of the URL's path.
	 *
	 * @since 3.0.0
	 */
	private const URL_EXTENSION_MIME_TYPES = [
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'pdf'  => 'application/pdf',
	];

	/**
	 * Normalise raw extras, as published in the script options or sent back by the browser.
	 *
	 * Entries with numeric keys are dropped: Joomla merges script options with array_replace_recursive(), which blends
	 * numerically indexed entries from different extensions into one another.
	 *
	 * @param   mixed  $raw  The raw extras.
	 *
	 * @return  array<string, array{title: string, content: string, attachments: array}>
	 * @since   3.0.0
	 */
	public static function normalise(mixed $raw): array
	{
		if (\is_object($raw))
		{
			$raw = (array) $raw;
		}

		if (!\is_array($raw))
		{
			return [];
		}

		$ret = [];

		foreach ($raw as $key => $entry)
		{
			if (!\is_string($key) || $key === '')
			{
				Logger::warning('Ignoring an extension-supplied extras entry with a numeric key.');

				continue;
			}

			if (\is_object($entry))
			{
				$entry = (array) $entry;
			}

			if (!\is_array($entry))
			{
				continue;
			}

			$title       = \is_scalar($entry['title'] ?? null) ? trim((string) $entry['title']) : '';
			$content     = \is_scalar($entry['content'] ?? null) ? trim((string) $entry['content']) : '';
			$attachments = $entry['attachments'] ?? [];
			$attachments = \is_object($attachments) ? (array) $attachments : $attachments;
			$attachments = \is_array($attachments) ? array_values($attachments) : [];

			if ($title === '' && $content === '' && $attachments === [])
			{
				continue;
			}

			$ret[$key] = [
				'title'       => $title,
				'content'     => $content,
				'attachments' => $attachments,
			];
		}

		return $ret;
	}

	/**
	 * Convert normalised extras to the form published in the page: attachments are replaced by tokens.
	 *
	 * Attachments which cannot be resolved to a readable file, or an http(s) URL, are dropped and logged.
	 *
	 * @param   array          $extras            Normalised extras.
	 * @param   ExtrasSigner   $signer            Issues the attachment tokens.
	 * @param   string         $siteRoot          The site's root directory, for relative paths.
	 * @param   callable|null  $mediaUriResolver  fn(string $adapter, string $path): ?string — resolves a Joomla
	 *                                            media URI to an absolute local path or a URL.
	 *
	 * @return  array<string, array{title: string, content: string, attachments: array<array{name: string, token: string}>}>
	 * @since   3.0.0
	 */
	public static function forPage(
		array $extras, ExtrasSigner $signer, string $siteRoot, ?callable $mediaUriResolver = null
	): array
	{
		$ret = [];

		foreach ($extras as $key => $entry)
		{
			$attachments = [];

			foreach ($entry['attachments'] ?? [] as $reference)
			{
				$resolved = \is_string($reference)
					? self::resolveReference($reference, $siteRoot, $mediaUriResolver)
					: null;

				if ($resolved === null)
				{
					Logger::warning(
						sprintf(
							'Extras entry ‘%s’: dropping an attachment which is not a readable file or an http(s) URL.',
							$key
						)
					);

					continue;
				}

				$attachments[] = [
					'name'  => self::displayName($resolved['type'], $resolved['ref']),
					'token' => $signer->sign($resolved['type'], $resolved['ref']),
				];
			}

			$ret[$key] = [
				'title'       => $entry['title'] ?? '',
				'content'     => $entry['content'] ?? '',
				'attachments' => $attachments,
			];
		}

		return $ret;
	}

	/**
	 * Resolve an attachment reference to an absolute, real file path or an http(s) URL.
	 *
	 * Accepts http(s) URLs; Joomla media URIs (local-images:/foo.jpg), including media field values
	 * (images/foo.jpg#joomlaImage://local-images/foo.jpg?width=…); absolute paths; and paths relative to the site root.
	 * Any other scheme (file://, phar://, …) is rejected.
	 *
	 * @param   string         $reference         The reference.
	 * @param   string         $siteRoot          The site's root directory, for relative paths.
	 * @param   callable|null  $mediaUriResolver  See forPage().
	 *
	 * @return  array{type: string, ref: string}|null  NULL if it does not resolve to a readable file or a URL.
	 * @since   3.0.0
	 */
	public static function resolveReference(string $reference, string $siteRoot, ?callable $mediaUriResolver = null): ?array
	{
		$reference = trim($reference);

		if ($reference === '' || str_contains($reference, "\0"))
		{
			return null;
		}

		if (preg_match('#^https?://#i', $reference))
		{
			return self::isHttpUrl($reference) ? ['type' => ExtrasSigner::TYPE_URL, 'ref' => $reference] : null;
		}

		// A media field value: drop the #joomlaImage://… fragment.
		if (str_contains($reference, '#joomlaImage://'))
		{
			$reference = explode('#', $reference, 2)[0];
		}

		$path = null;

		if (preg_match('#^([a-z0-9_]+-[a-z0-9_.-]+):(/.*)$#i', $reference, $matches))
		{
			// A Joomla media URI, e.g. local-images:/foo/bar.jpg
			try
			{
				$resolved = $mediaUriResolver === null ? null : $mediaUriResolver($matches[1], $matches[2]);
			}
			catch (\Throwable)
			{
				$resolved = null;
			}

			if (!\is_string($resolved) || $resolved === '')
			{
				return null;
			}

			if (preg_match('#^https?://#i', $resolved))
			{
				return self::isHttpUrl($resolved) ? ['type' => ExtrasSigner::TYPE_URL, 'ref' => $resolved] : null;
			}

			$path = $resolved;
		}
		elseif (str_contains($reference, '://'))
		{
			// Any other scheme, e.g. file:// or phar://
			return null;
		}
		elseif (str_starts_with($reference, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $reference))
		{
			$path = $reference;
		}
		else
		{
			$path = rtrim($siteRoot, '/\\') . '/' . ltrim($reference, '/\\');
		}

		$realPath = realpath($path);

		if ($realPath === false || !is_file($realPath) || !is_readable($realPath))
		{
			return null;
		}

		return ['type' => ExtrasSigner::TYPE_FILE, 'ref' => $realPath];
	}

	/**
	 * Decode the extras the browser sent back with an AI request.
	 *
	 * Only the title, the content and the attachment tokens are kept. Attachment names are not: they are derived from
	 * the verified tokens instead.
	 *
	 * @param   string  $json  The JSON-encoded extras.
	 *
	 * @return  array<string, array{title: string, content: string, attachments: string[]}>
	 * @since   3.0.0
	 */
	public static function fromRequest(string $json): array
	{
		if (trim($json) === '')
		{
			return [];
		}

		try
		{
			$raw = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
		}
		catch (\JsonException)
		{
			return [];
		}

		$ret = [];

		foreach (self::normalise($raw) as $key => $entry)
		{
			$tokens = [];

			foreach ($entry['attachments'] as $attachment)
			{
				$token = \is_array($attachment) ? ($attachment['token'] ?? null) : $attachment;

				if (\is_string($token) && $token !== '')
				{
					$tokens[] = $token;
				}
			}

			$entry['attachments'] = $tokens;
			$ret[$key]            = $entry;
		}

		return $ret;
	}

	/**
	 * Turn the extras sent back by the browser into prompt items.
	 *
	 * Each entry yields a text item ("## Title" followed by the content), followed by its attachments:
	 * - files of a type the AI service accepts are embedded as data URIs;
	 * - other text files are inlined into the prompt;
	 * - URLs of a type the AI service accepts by URL are passed to it as-is;
	 * - anything else is skipped, with a notice for the user.
	 *
	 * The files are never moved, copied or deleted.
	 *
	 * @param   array          $extras        Extras, as returned by fromRequest().
	 * @param   ExtrasSigner   $signer        Verifies the attachment tokens.
	 * @param   string[]       $mimeTypes     MIME types the AI service accepts as embedded files.
	 * @param   string[]       $urlMimeTypes  MIME types the AI service accepts by URL.
	 * @param   int            $maxBytes      Combined size limit for the embedded and inlined files.
	 * @param   int            $maxFiles      Maximum number of embedded files and URLs.
	 * @param   callable|null  $isSafeFile    Safety check for a $_FILES-style entry; defaults to InputFilter::isSafeFile().
	 *
	 * @return  array{items: array<string|EmbeddedAttachment|RemoteAttachment>, notices: string[]}
	 * @since   3.0.0
	 */
	public static function buildPrompt(
		array $extras, ExtrasSigner $signer, array $mimeTypes, array $urlMimeTypes, int $maxBytes, int $maxFiles,
		?callable $isSafeFile = null
	): array
	{
		$mimeTypes    = array_map('strtolower', $mimeTypes);
		$urlMimeTypes = array_map('strtolower', $urlMimeTypes);
		$items        = [];
		$notices      = [];
		$usedBytes    = 0;
		$usedFiles    = 0;

		foreach ($extras as $entry)
		{
			$text = self::entryText($entry['title'] ?? '', $entry['content'] ?? '');

			if ($text !== '')
			{
				$items[] = $text;
			}

			foreach ($entry['attachments'] ?? [] as $token)
			{
				$verified = \is_string($token) ? $signer->verify($token) : null;

				if ($verified === null)
				{
					Logger::warning('Extras: rejecting an attachment token which is invalid, expired, or not issued to this user.');

					$notices[] = Text::_('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_INVALID');

					continue;
				}

				$name = self::displayName($verified['type'], $verified['ref']);

				if ($verified['type'] === ExtrasSigner::TYPE_URL)
				{
					$mime = self::guessUrlMimeType($verified['ref']);

					if ($mime === null || !\in_array($mime, $urlMimeTypes, true))
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_URL_UNSUPPORTED', $name);

						continue;
					}

					if ($usedFiles >= $maxFiles)
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_MANY', $name, $maxFiles);

						continue;
					}

					$items[] = new RemoteAttachment($verified['ref'], $name, $mime);
					$usedFiles++;

					continue;
				}

				$path = $verified['ref'];
				$size = is_file($path) && is_readable($path) ? filesize($path) : false;
				$mime = $size === false ? null : FileUpload::detectFileMimeType($path);

				if ($mime === null)
				{
					$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_MISSING', $name);

					continue;
				}

				if (\in_array($mime, $mimeTypes, true))
				{
					if ($usedFiles >= $maxFiles)
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_MANY', $name, $maxFiles);

						continue;
					}

					if ($usedBytes + $size > $maxBytes)
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_LARGE', $name);

						continue;
					}

					try
					{
						$attachment = FileUpload::attachmentFromLocalFile($path, $mimeTypes, $maxBytes - $usedBytes, $isSafeFile);
						$embedded   = FileUpload::embedFilesAsDataUris([$attachment]);
					}
					catch (\Throwable $e)
					{
						Logger::warning(sprintf('Extras: skipping attachment ‘%s’: %s', $name, $e->getMessage()));

						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSAFE', $name);

						continue;
					}

					array_push($items, ...$embedded);
					$usedBytes += $size;
					$usedFiles++;

					continue;
				}

				if (self::isTextMimeType($mime))
				{
					if ($size > self::MAX_INLINE_TEXT_BYTES || $usedBytes + $size > $maxBytes)
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_LARGE', $name);

						continue;
					}

					$isSafeFile ??= static fn(array $file): bool => InputFilter::isSafeFile($file);
					$fileEntry  = [
						'name'     => basename($path),
						'type'     => $mime,
						'tmp_name' => $path,
						'error'    => UPLOAD_ERR_OK,
						'size'     => $size,
					];

					if (!$isSafeFile($fileEntry))
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSAFE', $name);

						continue;
					}

					$contents = @file_get_contents($path);

					if ($contents === false)
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_MISSING', $name);

						continue;
					}

					// Invalid UTF-8 would make the JSON-encoded request to the AI service fail as a whole.
					if (!mb_check_encoding($contents, 'UTF-8'))
					{
						$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_ENCODING', $name);

						continue;
					}

					$items[]   = '### ' . $name . "\n\n" . $contents;
					$usedBytes += $size;

					continue;
				}

				$notices[] = Text::sprintf('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSUPPORTED', $name);
			}
		}

		return [
			'items'   => $items,
			'notices' => array_slice(array_values(array_unique($notices)), 0, self::MAX_NOTICES),
		];
	}

	/**
	 * Is this a text type, to be inlined into the prompt?
	 *
	 * @param   string  $mime  Lower-cased MIME type.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public static function isTextMimeType(string $mime): bool
	{
		return str_starts_with($mime, 'text/') || \in_array($mime, self::TEXT_MIME_TYPES, true);
	}

	/**
	 * Guess the MIME type of a file given by URL, from the extension of the URL's path.
	 *
	 * @param   string  $url  The URL.
	 *
	 * @return  string|null  NULL if the extension is not one we know of.
	 * @since   3.0.0
	 */
	public static function guessUrlMimeType(string $url): ?string
	{
		$path      = (string) parse_url($url, PHP_URL_PATH);
		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		return self::URL_EXTENSION_MIME_TYPES[$extension] ?? null;
	}

	/**
	 * The text prompt item for an entry.
	 *
	 * @param   string  $title    The entry's title.
	 * @param   string  $content  The entry's content.
	 *
	 * @return  string  Empty if both are empty.
	 * @since   3.0.0
	 */
	private static function entryText(string $title, string $content): string
	{
		$title   = trim(preg_replace('#\s+#u', ' ', $title) ?? '');
		$content = trim($content);

		if ($title === '')
		{
			return $content;
		}

		return trim('## ' . $title . "\n\n" . $content);
	}

	/**
	 * The name to show the user for an attachment: the file name, never the full path.
	 *
	 * @param   string  $type  ExtrasSigner::TYPE_FILE or ExtrasSigner::TYPE_URL
	 * @param   string  $ref   The path or URL.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private static function displayName(string $type, string $ref): string
	{
		if ($type === ExtrasSigner::TYPE_URL)
		{
			$name = basename((string) parse_url($ref, PHP_URL_PATH));

			return $name !== '' ? rawurldecode($name) : (string) parse_url($ref, PHP_URL_HOST);
		}

		return basename(str_replace('\\', '/', $ref));
	}

	/**
	 * Is this a well-formed http(s) URL with a host?
	 *
	 * @param   string  $url  The URL.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private static function isHttpUrl(string $url): bool
	{
		return filter_var($url, FILTER_VALIDATE_URL) !== false
		       && \in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
		       && (string) parse_url($url, PHP_URL_HOST) !== '';
	}
}
