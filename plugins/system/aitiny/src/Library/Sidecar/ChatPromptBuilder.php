<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;

/**
 * Builds the use case configuration and the prompt of an AI overlay (Ask tab) request.
 *
 * Pure: no database, no Joomla application. The prompt has the shape AbstractOpenAICompatService::mapUserPrompt()
 * accepts: the conversation so far as ['role' => …, 'message' => …] entries, then the new user message (a string),
 * then the images (data URIs), then the embedded attachments.
 *
 * @since 3.0.0
 */
final class ChatPromptBuilder
{
	/**
	 * The heading of the memory file section appended to the system prompt. English: the AI reads it.
	 *
	 * @since 3.0.0
	 */
	public const MEMORY_HEADING = '## What you know about the user';

	/**
	 * The heading of the site information section appended to the system prompt. English: the AI reads it.
	 *
	 * @since 3.0.0
	 */
	public const SITE_HEADING = '## The user\'s site';

	/**
	 * The fixed system prompt of the conversation title request.
	 *
	 * @since 3.0.0
	 */
	public const TITLE_SYSTEM_PROMPT = 'Reply with a title of at most 6 words for this conversation, in the '
	                                   . 'conversation\'s language, no quotes or punctuation at the end.';

	/**
	 * The most characters of each message sent with the title request.
	 *
	 * @since 3.0.0
	 */
	public const TITLE_MESSAGE_CHARS = 2000;

	/**
	 * Builds the configuration and prompt of a chat reply.
	 *
	 * @param   UseCaseConfiguration  $config       The Custom action's configuration.
	 * @param   string|null           $tonePrompt   The tone of voice prompt; NULL keeps the configuration's, '' for none.
	 * @param   string|null           $memory       The user's memory file; NULL or blank for none.
	 * @param   string|null           $siteInfo     The site information line; NULL or blank for none.
	 * @param   array                 $history      The conversation so far, oldest first: [{role, content|message}].
	 * @param   string                $message      The new user message.
	 * @param   string[]              $images       Validated image data URIs.
	 * @param   EmbeddedAttachment[]  $attachments  Embedded file attachments.
	 * @param   string|null           $model        The model to use; NULL or empty keeps the configuration's.
	 *
	 * @return  array{0: UseCaseConfiguration, 1: array}
	 * @since   3.0.0
	 */
	public function build(
		UseCaseConfiguration $config, ?string $tonePrompt, ?string $memory, ?string $siteInfo, array $history,
		string $message, array $images = [], array $attachments = [], ?string $model = null
	): array
	{
		$options = $config->toArray();

		if ($tonePrompt !== null)
		{
			$options['tonePrompt'] = $tonePrompt;
		}

		if ($model !== null && trim($model) !== '')
		{
			$options['model'] = trim($model);
		}

		$sections = [];

		if ($memory !== null && trim($memory) !== '')
		{
			$sections[] = self::MEMORY_HEADING . "\n\n" . trim($memory);
		}

		if ($siteInfo !== null && trim($siteInfo) !== '')
		{
			$sections[] = self::SITE_HEADING . "\n\n" . trim($siteInfo);
		}

		if ($sections)
		{
			$systemPrompt = trim((string) ($options['systemPrompt'] ?? ''));

			/**
			 * Without a Custom system prompt the service sends only its own. "Override" only replaces the service's
			 * prompt when there is a Custom prompt to replace it with, so it must not start dropping it now that the
			 * memory makes the Custom prompt non-empty.
			 */
			if ($systemPrompt === '')
			{
				$options['overrideSystem'] = false;
			}

			$options['systemPrompt'] = implode("\n\n", array_merge($systemPrompt === '' ? [] : [$systemPrompt], $sections));
		}

		$prompt = [];

		foreach ($history as $entry)
		{
			$entry   = (array) $entry;
			$role    = (string) ($entry['role'] ?? '');
			$content = (string) ($entry['content'] ?? $entry['message'] ?? '');

			if (!in_array($role, ['user', 'assistant'], true) || trim($content) === '')
			{
				continue;
			}

			$prompt[] = ['role' => $role, 'message' => $content];
		}

		$prompt[] = $message;

		foreach ($images as $image)
		{
			$prompt[] = $image;
		}

		foreach ($attachments as $attachment)
		{
			if ($attachment instanceof EmbeddedAttachment)
			{
				$prompt[] = $attachment;
			}
		}

		return [new UseCaseConfiguration($options), $prompt];
	}

	/**
	 * Builds the configuration and prompt of a conversation title request.
	 *
	 * The prompt is the first user message and the first reply, each shortened to TITLE_MESSAGE_CHARS characters,
	 * as one text. The configuration keeps the Custom action's model and limits, with the fixed title system prompt
	 * replacing every other system prompt and no tone of voice.
	 *
	 * @param   UseCaseConfiguration  $config    The Custom action's configuration.
	 * @param   array                 $messages  The conversation, oldest first: [{role, content|message}].
	 * @param   string|null           $model     The model to use; NULL or empty keeps the configuration's.
	 *
	 * @return  array{0: UseCaseConfiguration, 1: string}
	 * @throws  \InvalidArgumentException  When there is no user message.
	 * @since   3.0.0
	 */
	public function buildTitle(UseCaseConfiguration $config, array $messages, ?string $model = null): array
	{
		$firstByRole = [];

		foreach ($messages as $entry)
		{
			$entry   = (array) $entry;
			$role    = (string) ($entry['role'] ?? '');
			$content = trim((string) ($entry['content'] ?? $entry['message'] ?? ''));

			if (!in_array($role, ['user', 'assistant'], true) || $content === '' || isset($firstByRole[$role]))
			{
				continue;
			}

			$firstByRole[$role] = $content;
		}

		if (!isset($firstByRole['user']))
		{
			throw new \InvalidArgumentException('There is no message to make a title from.');
		}

		$text = 'USER: ' . $this->shorten($firstByRole['user']);

		if (isset($firstByRole['assistant']))
		{
			$text .= "\n\nASSISTANT: " . $this->shorten($firstByRole['assistant']);
		}

		$options                   = $config->toArray();
		$options['systemPrompt']   = self::TITLE_SYSTEM_PROMPT;
		$options['overrideSystem'] = true;
		$options['tonePrompt']     = null;

		if ($model !== null && trim($model) !== '')
		{
			$options['model'] = trim($model);
		}

		return [new UseCaseConfiguration($options), $text];
	}

	/**
	 * Shortens a text to TITLE_MESSAGE_CHARS characters.
	 *
	 * @param   string  $text  The text.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function shorten(string $text): string
	{
		return mb_strlen($text) > self::TITLE_MESSAGE_CHARS
			? mb_substr($text, 0, self::TITLE_MESSAGE_CHARS) . '…'
			: $text;
	}
}
