<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ImageServiceTestCase;

final class A1111ServiceTest extends ImageServiceTestCase
{
	public function testPayload(): void
	{
		$service = $this->makeImageService(
			'A1111',
			['endpoint' => 'http://127.0.0.1:7860/', 'sampler' => 'DPM2', 'steps' => 30, 'cfg_scale' => 6.5, 'size' => ImageSizeEnum::SMALL, 'aspectRatio' => AspectRatioEnum::SCREEN_LANDSCAPE]
		);
		$service->fake->queue(['images' => [base64_encode(self::IMAGE)]]);

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('http://127.0.0.1:7860/', $service->requestsCreated[0]['endpoint']);
		$this->assertArrayNotHasKey('Authorization', $service->requestsCreated[0]['headers']);
		$this->assertSame('/sdapi/v1/txt2img', $service->fake->calls[0]['path']);

		$payload = $service->fake->lastPayload();
		$this->assertSame(30, $payload['steps']);
		$this->assertSame('6.5', $payload['cfg_scale']);
		$this->assertSame('DPM2', $payload['sampler_index']);
		$this->assertSame([512, 384], [$payload['width'], $payload['height']]);
		$this->assertNotEmpty($payload['negative_prompt']);
	}

	public function testNoImageEditing(): void
	{
		$this->assertFalse($this->makeImageService('A1111', ['endpoint' => 'http://x/'])->hasCapability(ImageServiceInterface::CAP_IMG2IMG));
	}

	public function testEmptyReplyThrows(): void
	{
		$service = $this->makeImageService('A1111', ['endpoint' => 'http://x/']);
		$service->fake->queue(['images' => []]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}
}
