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
use PHPUnit\Framework\Attributes\DataProvider;

final class FluxServiceTest extends ImageServiceTestCase
{
	private function flux(array $config = []): object
	{
		$service = $this->makeImageService('Flux', $config + ['endpoint' => 'https://api.bfl.ai/v1/']);
		$service->downloadResult = self::IMAGE;

		return $service;
	}

	public function testCapabilities(): void
	{
		$service = $this->flux();

		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_IMG2IMG));
		$this->assertFalse($service->hasCapability(ImageServiceInterface::CAP_MULTI_IMAGE));
	}

	public function testPollsUntilReadyThenDownloads(): void
	{
		$service = $this->flux(['model' => 'flux-2-pro']);
		$service->fake
			->queue(['id' => 'job-1', 'polling_url' => 'https://api.bfl.ai/v1/get_result?id=job-1'])
			->queue(['status' => 'Pending'])
			->queue(['status' => 'Ready', 'result' => ['sample' => 'https://delivery.bfl.ai/x.png']]);

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('img-key', $service->requestsCreated[0]['headers']['x-key']);
		$this->assertSame('/flux-2-pro', $service->fake->calls[0]['path']);
		$this->assertSame('https://api.bfl.ai/v1/get_result?id=job-1', $service->fake->calls[1]['path']);
		$this->assertSame('GET', $service->fake->calls[1]['method']);
		$this->assertSame(1, $service->pauses);
		$this->assertSame(['https://delivery.bfl.ai/x.png'], $service->downloads);
	}

	public function testErrorStatusThrows(): void
	{
		$service = $this->flux();
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Error']);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}

	public function testDownloadFailureThrows(): void
	{
		$service = $this->flux();
		$service->downloadResult = false;
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}

	public static function sizing(): array
	{
		return [
			'flux 2 quantised to 16' => ['flux-2-pro', ImageSizeEnum::SMALL, AspectRatioEnum::SCREEN_LANDSCAPE, ['width' => 512, 'height' => 384]],
			'flux 1 quantised to 32' => ['flux-pro-1.1', ImageSizeEnum::SMALL, AspectRatioEnum::PHOTO_LANDSCAPE, ['width' => 608, 'height' => 416]],
			'kontext aspect ratio'   => ['flux-kontext-pro', ImageSizeEnum::SMALL, AspectRatioEnum::WIDESCREEN_PORTRAIT, ['aspect_ratio' => '9:16']],
		];
	}

	#[DataProvider('sizing')]
	public function testSizing(string $model, ImageSizeEnum $size, AspectRatioEnum $ratio, array $expected): void
	{
		$service = $this->flux(['model' => $model, 'size' => $size, 'aspectRatio' => $ratio]);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->textToImage('A red dot');

		$payload = json_decode($service->fake->calls[0]['postData'], true);

		foreach ($expected as $key => $value)
		{
			$this->assertSame($value, $payload[$key], $key);
		}
	}

	public function testReferenceImageReplacesSize(): void
	{
		$service = $this->flux(['model' => 'flux-2-pro']);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$payload = json_decode($service->fake->calls[0]['postData'], true);
		$this->assertArrayNotHasKey('width', $payload);
		$this->assertStringStartsWith("\x89PNG", base64_decode($payload['input_image']));
	}

	public function testQuantize(): void
	{
		$this->assertSame(64, $this->call($this->flux(), 'quantize', 64));
		$this->assertSame(96, $this->call($this->flux(), 'quantize', 65));
		$this->assertSame(80, $this->call($this->flux(), 'quantize', 65, 16));
	}
}
