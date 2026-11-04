<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Request\StreamFilterInterface;

/**
 * Removes a leading `<think>…</think>` block from an OpenAI-compatible server-sent events stream.
 *
 * Only `data:` lines whose JSON has `choices[0].delta.content` as a string are ever rewritten. Everything else
 * (blank lines, other fields, comments, `[DONE]`, undecodable JSON, other providers' event shapes) passes through
 * byte for byte, as does a rewritable line whose content did not change.
 *
 * One filter instance serves one response.
 *
 * @since  2.2.0
 */
final class SseReasoningFilter implements StreamFilterInterface
{
	private string $buffer = '';

	private ReasoningStripper $stripper;

	private bool $flushed = false;

	public function __construct()
	{
		$this->stripper = new ReasoningStripper();
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function write(string $chunk): string
	{
		$this->buffer .= $chunk;
		$out           = '';

		while (($pos = strpos($this->buffer, "\n")) !== false)
		{
			$line         = substr($this->buffer, 0, $pos + 1);
			$this->buffer = substr($this->buffer, $pos + 1);
			$out         .= $this->processLine($line);
		}

		return $out;
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function finish(): string
	{
		$out          = $this->processLine($this->buffer);
		$this->buffer = '';

		return $out . $this->flushStripper();
	}

	private function processLine(string $line): string
	{
		if ($line === '' || !str_starts_with($line, 'data:'))
		{
			return $line;
		}

		if (!preg_match('/^data:[ \t]?(.*?)(\r?\n)?$/s', $line, $matches))
		{
			return $line;
		}

		$payload = $matches[1];
		$ending  = $matches[2] ?? '';

		if (trim($payload) === '[DONE]')
		{
			return $this->flushStripper() . $line;
		}

		$json = json_decode($payload, true);

		if (!is_array($json) || !is_string($json['choices'][0]['delta']['content'] ?? null))
		{
			return $line;
		}

		$original = $json['choices'][0]['delta']['content'];
		$stripped = $this->stripper->feed($original);

		if ($stripped === $original)
		{
			return $line;
		}

		$json['choices'][0]['delta']['content'] = $stripped;

		return 'data: ' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . $ending;
	}

	/**
	 * Emits whatever the stripper held back as one synthetic chunk.
	 */
	private function flushStripper(): string
	{
		if ($this->flushed)
		{
			return '';
		}

		$this->flushed = true;
		$rest          = $this->stripper->finish();

		if ($rest === '')
		{
			return '';
		}

		return 'data: '
			. json_encode(
				['choices' => [['index' => 0, 'delta' => ['content' => $rest]]]],
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			)
			. "\n\n";
	}
}
