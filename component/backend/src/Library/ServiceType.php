<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library;

defined('_JEXEC') || die;

/**
 * AI service type.
 *
 * @since  1.0.0
 */
enum ServiceType: string
{
	case ANTHROPIC  = 'anthropic';
	case COHERE     = 'cohere';
	case CUSTOM     = 'custom';
	case DEEPSEEK   = 'deepseek';
	case GOOGLE     = 'google';
	case GROQ       = 'groq';
	case MISTRAL    = 'mistral';
	case OPENAI     = 'openai';
	case OPENROUTER = 'openrouter';
	case SCALEWAY   = 'scaleway';

	/**
	 * Returns the human-readable name of the AI service represented by this enumeration instance.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	public function getHumanReadableName(): string
	{
		return match ($this->value)
		{
			'anthropic' => 'Anthropic (Claude)',
			'cohere' => 'Cohere (Command)',
			'openai' => 'OpenAI (ChatGPT)',
			'openrouter' => 'OpenRouter',
			default => ucfirst($this->value),
		};
	}
}
