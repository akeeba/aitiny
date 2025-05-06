<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Filter;

defined('_JEXEC') || die;

use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Exception\CommonMarkException;

/**
 * Text filter for AI-generated text
 *
 * @since   1.0.0
 */
class TextFilter
{
	/**
	 * The singleton instance of the class.
	 *
	 * @var     self
	 * @since   1.0.0
	 */
	private static TextFilter $instance;

	/**
	 * Get a static instance of the class.
	 *
	 * @return  self
	 * @since   1.0.0
	 */
	public static function getInstance(): self
	{
		return self::$instance ??= new self();
	}

	/**
	 * List of end tokens used as delimiters or markers for various parsing and processing tasks.
	 *
	 * @since   1.0.0
	 */
	private const END_TOKENS = ["<|end|>", "<end_of_turn>", '<|end_of_text|>', '<|eot_id|>', '<|eom_id|>', '<|endoftext|>',
		'<|im_end|>', '<|END_OF_TURN_TOKEN|>', '<| end▁of▁sentence |>', '<|im_sep|>'];

	/**
	 * Cleans the provided AI-generated content.
	 *
	 * @param   string  $content  The content to be cleaned.
	 *
	 * @return  string  The cleaned content.
	 * @since   1.0.0
	 */
	public function clean(string $content): string
	{
		// Convert from Markdown to HTML
		try
		{
			$content = (new CommonMarkConverter())->convert($content);
		}
		catch (CommonMarkException)
		{
			// No worries, we'll just use the original content.
		}

		// Remove end tokens
		$content = str_replace(self::END_TOKENS, '', $content);

		// If wrapped in <html> tags, remove them.
		$content = preg_replace('/^<html[^>]*>/i', '', $content);
		$content = preg_replace('/</html[^>]*>$/i', '', $content);

		// Return the cleaned content
		return $content;
	}
}