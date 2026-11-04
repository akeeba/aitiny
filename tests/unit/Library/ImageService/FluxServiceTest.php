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

	/**
	 * BFL reports a refused prompt or image, and an unknown task, as a final status: polling on would never end.
	 *
	 * @link https://docs.bfl.ai/api-reference/utility/get-result
	 */
	public static function finalFailureStatuses(): array
	{
		return [
			'Request Moderated' => ['Request Moderated'],
			'Content Moderated' => ['Content Moderated'],
			'Task not found'    => ['Task not found'],
			'Error'             => ['Error'],
			'Failed'            => ['Failed'],
		];
	}

	#[DataProvider('finalFailureStatuses')]
	public function testFinalFailureStatusStopsPolling(string $status): void
	{
		$service = $this->flux();
		$service->fake
			->queue(['id' => 'j', 'polling_url' => 'u'])
			->queue(['status' => 'Pending'])
			->queue(['status' => $status])
			// Never reached: polling must stop at the failure.
			->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		try
		{
			$service->textToImage('A red dot');
			$this->fail('The failure status was not reported');
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringContainsString('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED', $e->getMessage());
			$this->assertStringContainsString($status, $e->getMessage());
		}

		$this->assertCount(3, $service->fake->calls, 'Flux was polled after the failure status');
		$this->assertSame([], $service->downloads);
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

	/**
	 * Flux takes a single reference image: an unusable first image must not hide a usable second one (gh-45).
	 */
	public function testUnusableFirstReferenceImageIsSkipped(): void
	{
		$service = $this->flux(['model' => 'flux-2-pro']);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->imageToImage('Make it blue', ['not an image', self::pngBytes()]);

		$payload = json_decode($service->fake->calls[0]['postData'], true);
		$this->assertStringStartsWith("\x89PNG", base64_decode($payload['input_image']));
	}

	/**
	 * FLUX.1 [pro] (flux-pro) was retired by BFL; FLUX 3 was added (gh-46).
	 */
	public function testModels(): void
	{
		$this->assertSame(
			[
				'flux-3-image', 'flux-3-image-klein', 'flux-2-max', 'flux-2-pro', 'flux-2-flex', 'flux-2-klein-4b',
				'flux-2-klein-9b', 'flux-kontext-max', 'flux-kontext-pro', 'flux-pro-1.1-ultra', 'flux-pro-1.1', 'flux-dev',
			],
			array_keys($this->flux()->getModels())
		);
	}

	public function testRetiredFluxProFallsBackToFlux3(): void
	{
		$service = $this->flux(['model' => 'flux-pro']);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->textToImage('A red dot');

		$this->assertSame('/flux-3-image', $service->fake->calls[0]['path']);
	}

	public static function flux3Resolutions(): array
	{
		return [
			'small'  => [ImageSizeEnum::SMALL, '768sq'],
			'medium' => [ImageSizeEnum::MEDIUM, '1k'],
			'large'  => [ImageSizeEnum::LARGE, '2k'],
		];
	}

	/**
	 * FLUX 3 rejects unknown fields, so it gets only the fields its API defines: no prompt_upsampling, no
	 * safety_tolerance above the default its route may not allow, and output_format on Klein only.
	 */
	#[DataProvider('flux3Resolutions')]
	public function testFlux3TextToImagePayload(ImageSizeEnum $size, string $resolution): void
	{
		$service = $this->flux(['model' => 'flux-3-image', 'size' => $size, 'aspectRatio' => AspectRatioEnum::CINEMASCOPE]);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('/flux-3-image', $service->fake->calls[0]['path']);
		$this->assertSame(
			['prompt' => 'A red dot', 'aspect_ratio' => '21:9', 'resolution' => $resolution],
			json_decode($service->fake->calls[0]['postData'], true)
		);
	}

	public function testFlux3KleinTextToImagePayload(): void
	{
		$service = $this->flux(['model' => 'flux-3-image-klein', 'size' => ImageSizeEnum::LARGE, 'aspectRatio' => AspectRatioEnum::SCREEN_PORTRAIT]);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->textToImage('A red dot');

		$this->assertSame('/flux-3-image-klein', $service->fake->calls[0]['path']);
		$this->assertSame(
			['prompt' => 'A red dot', 'aspect_ratio' => '3:4', 'resolution' => '2k', 'output_format' => 'png'],
			json_decode($service->fake->calls[0]['postData'], true)
		);
	}

	/**
	 * With a reference image FLUX 3 keeps its framing and size; it takes images[] instead of input_image.
	 */
	public function testFlux3ReferenceImage(): void
	{
		$service = $this->flux(['model' => 'flux-3-image']);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$payload = json_decode($service->fake->calls[0]['postData'], true);
		$this->assertSame(['prompt', 'images', 'resolution'], array_keys($payload));
		$this->assertSame('match_input', $payload['resolution']);
		$this->assertCount(1, $payload['images']);
		$this->assertStringStartsWith("\x89PNG", base64_decode($payload['images'][0]));
	}

	public function testFlux3KleinReferenceImage(): void
	{
		$service = $this->flux(['model' => 'flux-3-image-klein']);
		$service->fake->queue(['id' => 'j', 'polling_url' => 'u'])->queue(['status' => 'Ready', 'result' => ['sample' => 's']]);

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$payload = json_decode($service->fake->calls[0]['postData'], true);
		$this->assertSame(['prompt', 'output_format', 'images'], array_keys($payload));
		$this->assertStringStartsWith("\x89PNG", base64_decode($payload['images'][0]));
	}

	public function testQuantize(): void
	{
		$this->assertSame(64, $this->call($this->flux(), 'quantize', 64));
		$this->assertSame(96, $this->call($this->flux(), 'quantize', 65));
		$this->assertSame(80, $this->call($this->flux(), 'quantize', 65, 16));
	}
}
