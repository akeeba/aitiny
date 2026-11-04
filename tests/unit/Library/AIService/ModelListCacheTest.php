<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\AIService;

use Akeeba\Plugin\System\AITiny\Library\AIService\OpenAI\Service;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\FakeRequest;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ServiceTestCase;
use Joomla\CMS\Cache\Controller\CallbackController;

/**
 * Refreshing the model list must only remove a cache entry which exists: Joomla's file storage raises a PHP warning
 * when asked to unlink a cache file which is not there.
 */
final class ModelListCacheTest extends ServiceTestCase
{
	private function makeCachedService(CallbackController $cache): Service
	{
		$service = new class(new AIServiceConfiguration(['apiKey' => 'test-key', 'model' => 'test-model'])) extends Service {
			public CallbackController $cacheController;

			protected function getCacheController(): CallbackController
			{
				return $this->cacheController;
			}
		};

		$service->cacheController = $cache;

		$fake = new FakeRequest();
		$fake->queue(['data' => [['id' => 'gpt-test']]]);
		$fake->queue(['data' => [['id' => 'gpt-test']]]);
		(new \ReflectionProperty($service, 'requestProcessor'))->setValue($service, $fake);

		return $service;
	}

	public function testForcedReloadDoesNotRemoveAMissingCacheEntry(): void
	{
		$cache   = new CallbackController();
		$service = $this->makeCachedService($cache);

		$service->getModels(true);

		$this->assertSame([], $cache->removed);
	}

	public function testForcedReloadRemovesAnExistingCacheEntry(): void
	{
		$cache   = new CallbackController();
		$service = $this->makeCachedService($cache);

		$service->getModels();
		$this->assertCount(1, $cache->items);

		$service->getModels(true);

		$this->assertCount(1, $cache->removed);
	}
}
