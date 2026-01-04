<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `imagePrompt` AJAX command which generates a prompt for AI image generation.
 *
 * @since  2.0.0
 */
class ImagePrompt extends AbstractHandler implements AjaxHandlerInterface
{
	private const PROMPT = <<< MARKDOWN
You are a creative copy‑writer tasked with turning an article into a single, compelling image prompt for an AI art generator.  

Given the *article title* and the *full article text*, produce a concise yet vivid prompt that can be fed straight to an AI image‑generation model (e.g., Midjourney, Stable Diffusion, DALL‑E).

The prompt should:

1. **Capture the core theme** – Identify the main idea or emotion of the article and translate it into a visual concept.
2. **Be descriptive yet brief** – Aim for 1–5 sentences (≈20–30 words each) that include key nouns, verbs, colors, and styles but avoid unnecessary detail.
3. **Suggest style & mood** – Mention an artistic style or mood (e.g., “cinematic”, “minimalist”, “vibrant illustration”) if it fits the article’s tone.
4. **Include composition hints** – Suggest focal points, perspective, or layout that would make the image eye‑catching in a news feed.
5. **Avoid brand or copyright specifics** – Do not reference any trademarks unless explicitly stated in the full article text.

Return ONLY THE PROMPT. The prompt must be the only output; it must be presented bare, without any text or punctuation before or after it.

# Article Title

{{ title }}

# Full Article Text

{{ text }}

MARKDOWN;


	/**
	 * @inheritDoc
	 */
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: imagePrompt');

		// CSRF token check
		if (!$this->getApplication()->checkToken('post'))
		{
			Logger::critical('Anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}

		// Get the input
		$input       = $this->getApplication()->input->post;
		$title       = $input->getRaw('title', '');
		$articleText = $input->getCmd('article', '');

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName  = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseConfig = UseCaseConfiguration::fromPlugin('custom', $pluginParams);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			if (!$useCaseConfig->show)
			{
				Logger::alert(sprintf('The ‘%s’ feature has been disabled.', 'custom'));
			}
			else
			{
				Logger::alert(
					sprintf(
						'User ‘%s’ does not have access to feature ‘%s’.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)',
						'custom'
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		$tempConfigSource               = $useCaseConfig->toArray();
		$tempConfigSource['tonePrompt'] = '';
		$useCaseConfig                  = new UseCaseConfiguration($tempConfigSource);

		Logger::info('Sending chat completion request to the AI service and returning the final results');

		$prompt = [
			str_replace(
				[
					'{{ title }}',
					'{{ text }}',
				],
				[
					$title,
					$articleText,
				],
				self::PROMPT
			),
		];

		try
		{
			return $service->getChatCompletion($useCaseConfig, $prompt);
		}
		catch (\Throwable $e)
		{
			Logger::critical('Chat completion failed: ' . $e->getMessage());
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
	}
}