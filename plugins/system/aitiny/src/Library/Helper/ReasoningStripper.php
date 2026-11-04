<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

defined('_JEXEC') || die;

/**
 * Removes the inline reasoning block some models put at the start of their reply.
 *
 * Reasoning models served by Ollama, LM Studio, OpenRouter, MiniMax and others return their reasoning as a
 * `<think>…</think>` block in front of the answer. Only ONE LEADING block is removed (together with the whitespace
 * around it). A `<think>` anywhere else is content and is left alone. A block which is opened and never closed
 * yields an empty reply.
 *
 * Known limitation: a closing tag without an opening tag (chat templates which put `<think>` in the prompt) is not
 * handled; doing so would require buffering the entire stream.
 *
 * The stripper is incremental: feed it text as it arrives, then call finish(). It works on bytes; the tags are ASCII.
 *
 * @since  2.2.0
 */
final class ReasoningStripper
{
	private const OPEN = '<think>';

	private const CLOSE = '</think>';

	private const START = 0;

	private const IN_THINK = 1;

	private const AFTER_THINK = 2;

	private const PASS = 3;

	/** @var int One of the state constants. */
	private int $state = self::START;

	/** @var string Text held back: the possible start of the opening tag, or the tail of the reasoning block. */
	private string $held = '';

	/**
	 * Strips the reasoning block from a complete reply.
	 *
	 * @param   string  $reply  The complete reply.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function strip(string $reply): string
	{
		$stripper = new self();

		return $stripper->feed($reply) . $stripper->finish();
	}

	/**
	 * Feeds more text, returns the text which may be emitted now.
	 *
	 * @param   string  $text  The next piece of the reply.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public function feed(string $text): string
	{
		switch ($this->state)
		{
			case self::PASS:
				return $text;

			case self::START:
				$this->held .= $text;
				$trimmed    = ltrim($this->held, " \t\r\n");

				if ($trimmed === '')
				{
					return '';
				}

				$length = min(strlen($trimmed), strlen(self::OPEN));

				if (strncasecmp($trimmed, self::OPEN, $length) !== 0)
				{
					$out        = $this->held;
					$this->held = '';
					$this->state = self::PASS;

					return $out;
				}

				if (strlen($trimmed) < strlen(self::OPEN))
				{
					return '';
				}

				$this->held  = '';
				$this->state = self::IN_THINK;

				return $this->feed(substr($trimmed, strlen(self::OPEN)));

			case self::IN_THINK:
				$buffer = $this->held . $text;
				$pos    = stripos($buffer, self::CLOSE);

				if ($pos === false)
				{
					$keep       = strlen(self::CLOSE) - 1;
					$this->held = strlen($buffer) > $keep ? substr($buffer, -$keep) : $buffer;

					return '';
				}

				$this->held  = '';
				$this->state = self::AFTER_THINK;

				return $this->feed(substr($buffer, $pos + strlen(self::CLOSE)));

			case self::AFTER_THINK:
			default:
				$text = ltrim($text, " \t\r\n");

				if ($text === '')
				{
					return '';
				}

				$this->state = self::PASS;

				return $text;
		}
	}

	/**
	 * Flushes anything held back, once the reply is complete.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public function finish(): string
	{
		$out        = $this->state === self::START ? $this->held : '';
		$this->held = '';

		if ($this->state === self::START)
		{
			$this->state = self::PASS;
		}

		return $out;
	}
}
