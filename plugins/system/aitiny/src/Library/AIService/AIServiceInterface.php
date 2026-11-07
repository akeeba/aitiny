<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use RuntimeException;

/**
 * Interface for an AI service provider definition.
 *
 * @since  1.0.0
 */
interface AIServiceInterface
{
	/**
	 * The constructor of the instance.
	 *
	 * @param   AIServiceConfigurationInterface  $configuration  The service configuration to use.
	 *
	 * @since   1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $configuration);

	/**
	 * Retrieves the configured endpoint after performing validation checks.
	 *
	 * @return  string  The validated endpoint URL.
	 *
	 * @throws  RuntimeException If the endpoint is empty.
	 * @throws  RuntimeException If the endpoint is not a valid HTTP or HTTPS URL.
	 * @throws  RuntimeException If the endpoint's hostname cannot be resolved.
	 *
	 * @since   1.0.0
	 */
	public function getEndpoint(): string;

	/**
	 * Returns a list of models known to the service.
	 *
	 * @param   bool  $forceReload  Should I bypass the cache and reload the model list afresh?
	 * @param   bool  $withMeta     Set to true to return the raw model objects from the API.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array;

	/**
	 * Returns the MIME types this service supports for file attachments.
	 *
	 * An empty array means the service does not accept attachments.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	public function getSupportedAttachmentMimeTypes(): array;

	/**
	 * Returns the MIME types this service accepts as attachments given by URL, which it fetches itself.
	 *
	 * An empty array means the service does not accept attachments by URL.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	public function getSupportedAttachmentUrlMimeTypes(): array;

	/**
	 * Get generated text from the AI service.
	 *
	 * Strings in the prompts array are parsed as if they are user-originating TextMessage objects.
	 *
	 * @param   UseCaseConfigurationInterface                                $configuration  The use case configuration.
	 * @param   string|array<string|MessageInterface|EmbeddedAttachment|RemoteAttachment|array{role: string, message: string}>     $prompts        The prompts to parse.
	 * @param   array|null                                                   $jsonSchema     Optional. Use this JSON schema for replies.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	public function getChatCompletion(
		UseCaseConfigurationInterface $configuration, string|array $prompts, ?array $jsonSchema = null
	): string;

	/**
	 * Proxies the streaming results of a chat completion.
	 *
	 * WARNING! This may be prevented by server configuration. Experience will vary across servers.
	 *
	 * Strings in the prompts array are parsed as if they are user-originating TextMessage objects.
	 *
	 * @param   UseCaseConfigurationInterface                                $configuration  The use case configuration.
	 * @param   string|array<string|MessageInterface|EmbeddedAttachment|RemoteAttachment|array{role: string, message: string}>     $userPrompt     The user prompt(s) to use.
	 * @param   array|null                                                   $jsonSchema     Optional. JSON schema for replies.
	 *
	 * @return  never
	 * @since   1.0.0
	 */
	public function proxyChatCompletion(
		UseCaseConfigurationInterface $configuration, string|array $userPrompt, ?array $jsonSchema = null
	): never;

	/**
	 * Does the AI service support a specific API parameter, e.g. 'max_completion_tokens'?
	 *
	 * @param   string  $parameterName
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	public function supportsParameter(string $parameterName): bool;
}