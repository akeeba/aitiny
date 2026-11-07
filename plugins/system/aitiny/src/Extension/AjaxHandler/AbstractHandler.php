<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\Extras;
use Akeeba\Plugin\System\AITiny\Library\Helper\ExtrasSigner;
use Akeeba\Plugin\System\AITiny\Library\Helper\FileUpload;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

/**
 * Abstract implementation of an AJAX handler.
 *
 * @since    1.0.0
 */
abstract class AbstractHandler implements AjaxHandlerInterface
{
	use AccessLevelTrait;

	/**
	 * The public constructor for the AJAX handler.
	 *
	 * @param   CMSApplicationInterface  $app     The Joomla application.
	 * @param   CMSPlugin                $plugin  The plugin instance.
	 *
	 * @since   1.0.0
	 */
	public function __construct(private CMSApplicationInterface $app, private CMSPlugin $plugin)
	{
	}

	/**
	 * Returns the Joomla application instance.
	 *
	 * @return  CMSApplicationInterface|CMSApplication
	 *
	 * @since   1.0.0
	 */
	protected function getApplication(): CMSApplicationInterface
	{
		return $this->app;
	}

	/**
	 * Returns the plugin's configuration parameters.
	 *
	 * @return  Registry|null
	 * @since   1.0.0
	 */
	protected function getPluginParams(): ?Registry
	{
		return $this->plugin->params;
	}

	/**
	 * Returns the plugin instance.
	 *
	 * @return  CMSPlugin
	 * @since   3.0.0
	 */
	protected function getPlugin(): CMSPlugin
	{
		return $this->plugin;
	}

	/**
	 * Built-in actions which may include extension-specific information (extras) in their prompt.
	 *
	 * Custom actions (customaction*) may, too. Alt text and meta generation never do.
	 *
	 * @since 3.0.0
	 */
	private const EXTRAS_USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise', 'custom'];

	/**
	 * HTTP header carrying the notices about extras which were not sent to the AI service.
	 *
	 * @since 3.0.0
	 */
	private const NOTICES_HEADER = 'X-AITiny-Notices';

	/**
	 * Should this request's prompt include the extension-specific information (extras) sent by the browser?
	 *
	 * For the Custom… action the user decides with a checkbox in the dialog. For every other action, the site's
	 * administrator decides with the action's "Include extension-specific information" option; whatever the browser
	 * claims is ignored.
	 *
	 * @param   string                $useCase  The use case.
	 * @param   UseCaseConfiguration  $config   The use case's configuration.
	 * @param   Input                 $input    The request input.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	protected function shouldIncludeExtras(string $useCase, UseCaseConfiguration $config, Input $input): bool
	{
		if ($useCase === 'custom')
		{
			return $input->getBool('includeExtras', false);
		}

		if (!\in_array($useCase, self::EXTRAS_USE_CASES, true) && !str_starts_with($useCase, 'customaction'))
		{
			return false;
		}

		return $config->includeExtras;
	}

	/**
	 * Turn the extension-specific information (extras) sent by the browser into prompt items.
	 *
	 * Extras attachments share the per-request byte and file budget with the files uploaded in the same request.
	 *
	 * @param   Input               $input      The request input.
	 * @param   AIServiceInterface  $service    The AI service the prompt is for.
	 * @param   int                 $usedBytes  Combined size of the files already uploaded with this request.
	 * @param   int                 $usedFiles  Number of files already uploaded with this request.
	 *
	 * @return  array{items: array, notices: string[]}
	 * @since   3.0.0
	 */
	protected function getExtrasPrompt(Input $input, AIServiceInterface $service, int $usedBytes, int $usedFiles): array
	{
		$raw = $input->getRaw('extras', '');

		if (\is_array($raw))
		{
			$raw = json_encode($raw);
		}

		$extras = Extras::fromRequest(\is_string($raw) ? $raw : '');

		if (empty($extras))
		{
			return ['items' => [], 'notices' => []];
		}

		$app = $this->getApplication();

		try
		{
			$userId = (int) ($app->getIdentity()?->id ?? 0);
		}
		catch (\Throwable)
		{
			$userId = 0;
		}

		try
		{
			$signer = new ExtrasSigner((string) $app->get('secret', ''), $userId);
		}
		catch (\RuntimeException $e)
		{
			Logger::warning('Extras: ' . $e->getMessage());

			// Without the site secret no attachment token can be verified, but the text extras still apply.
			$signer = new ExtrasSigner(random_bytes(32), $userId);
		}

		Logger::debug(sprintf('Including extension-specific information from: %s', implode(', ', array_keys($extras))));

		return Extras::buildPrompt(
			$extras,
			$signer,
			$service->getSupportedAttachmentMimeTypes(),
			$service->getSupportedAttachmentUrlMimeTypes(),
			max(0, FileUpload::resolveMaxEmbedBytes() - $usedBytes),
			max(0, FileUpload::MAX_FILE_COUNT - $usedFiles)
		);
	}

	/**
	 * Tell the browser which extras were not sent to the AI service.
	 *
	 * The notices travel in an HTTP header, as base64-encoded JSON, because the response body is the AI's output: a
	 * JSON document, or a stream of Server-Sent Events relayed from the AI service.
	 *
	 * @param   string[]  $notices  The notices.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	protected function sendNoticesHeader(array $notices): void
	{
		if (empty($notices) || headers_sent())
		{
			return;
		}

		$notices = array_slice(array_values($notices), 0, Extras::MAX_NOTICES);
		$encoded = base64_encode(json_encode($notices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]');

		// Keep well below the usual 8 KiB server limit for a header.
		while (\strlen($encoded) > 4096 && \count($notices) > 1)
		{
			array_pop($notices);
			$encoded = base64_encode(json_encode($notices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]');
		}

		if (\strlen($encoded) > 4096)
		{
			return;
		}

		header(self::NOTICES_HEADER . ': ' . $encoded);
	}
}
