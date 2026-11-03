<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Base for AI text service tests: builds a real service and swaps its HTTP layer for a FakeRequest.
 */
abstract class ServiceTestCase extends TestCase
{
	use KnownBug;

	/**
	 * @return  array{0: AIServiceInterface, 1: FakeRequest}
	 */
	protected function makeService(string $connector, array $config = []): array
	{
		$service = (new AIServiceFactory())->get(
			$connector,
			new AIServiceConfiguration(
				$config + [
					'endpoint'     => $connector === 'Custom' ? 'http://llm.local/v1' : null,
					'apiKey'       => 'test-key',
					'model'        => 'test-model',
					'systemPrompt' => 'GLOBAL SYSTEM',
					'temperature'  => 0.7,
					'top_p'        => 0.95,
				]
			)
		);

		$fake = new FakeRequest();
		$property = new \ReflectionProperty($service, 'requestProcessor');
		$property->setValue($service, $fake);

		return [$service, $fake];
	}

	protected function useCase(array $params = [], string $useCase = 'gen'): UseCaseConfiguration
	{
		return UseCaseConfiguration::fromPlugin(
			$useCase,
			new Registry($params + [$useCase . '_system_prompt' => '', 'tone' => 'none'])
		);
	}

	/**
	 * Calls a protected/private method of a service.
	 */
	protected function call(object $object, string $method, mixed ...$args): mixed
	{
		return (new \ReflectionMethod($object, $method))->invoke($object, ...$args);
	}

	protected static function chatReply(string $text): array
	{
		return ['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]]];
	}
}
