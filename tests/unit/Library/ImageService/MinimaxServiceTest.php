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

final class MinimaxServiceTest extends ImageServiceTestCase
{
	private static function reply(): array
	{
		return ['data' => ['image_base64' => [base64_encode(self::IMAGE)]], 'base_resp' => ['status_code' => 0]];
	}

	public function testCapabilities(): void
	{
		$service = $this->makeImageService('Minimax');

		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_IMG_REFERENCE));
		$this->assertFalse($service->hasCapability(ImageServiceInterface::CAP_IMG2IMG));
	}

	public function testPayload(): void
	{
		$service = $this->makeImageService('Minimax', ['size' => ImageSizeEnum::MEDIUM, 'aspectRatio' => AspectRatioEnum::PHOTO_LANDSCAPE]);
		$service->fake->queue(self::reply());

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('https://api.minimax.io/v1/', $service->requestsCreated[0]['endpoint']);
		$this->assertSame('Bearer img-key', $service->requestsCreated[0]['headers']['Authorization']);
		$this->assertSame('/image_generation', $service->fake->calls[0]['path']);
		$this->assertSame(
			['model' => 'image-01', 'prompt' => 'A red dot', 'width' => 1024, 'height' => 682, 'response_format' => 'base64', 'n' => 1, 'prompt_optimizer' => true],
			$service->fake->lastPayload()
		);
	}

	public function testReferenceImageBecomesSubjectReference(): void
	{
		$service = $this->makeImageService('Minimax');
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot', self::pngBytes());

		$reference = $service->fake->lastPayload()['subject_reference'][0];
		$this->assertSame('character', $reference['type']);
		$this->assertStringStartsWith('data:image/png;base64,', $reference['image_file']);
	}

	public function testApiErrorCodeIsReported(): void
	{
		$service = $this->makeImageService('Minimax');
		$service->fake->queue(['base_resp' => ['status_code' => 1008]]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED 1008: Insufficient balance in your Minimax account');

		$service->textToImage('A red dot');
	}

	public function testMissingImageThrows(): void
	{
		$service = $this->makeImageService('Minimax');
		$service->fake->queue(['data' => [], 'base_resp' => ['status_code' => 0]]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}
}
