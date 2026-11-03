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

final class GeminiServiceTest extends ImageServiceTestCase
{
	private static function reply(): array
	{
		return ['candidates' => [['content' => ['parts' => [
			['text' => 'Here you go'],
			['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode(self::IMAGE)]],
		]]]]];
	}

	public function testCapabilities(): void
	{
		$service = $this->makeImageService('Gemini');

		foreach ([ImageServiceInterface::CAP_TXT2IMG, ImageServiceInterface::CAP_IMG_REFERENCE, ImageServiceInterface::CAP_IMG2IMG, ImageServiceInterface::CAP_MULTI_IMAGE] as $cap)
		{
			$this->assertTrue($service->hasCapability($cap));
		}
	}

	public function testTextToImage(): void
	{
		$service = $this->makeImageService('Gemini', ['model' => 'gemini-2.5-flash-image', 'aspectRatio' => AspectRatioEnum::WIDESCREEN_LANDSCAPE]);
		$service->fake->queue(self::reply());

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/', $service->requestsCreated[0]['endpoint']);
		$this->assertSame('img-key', $service->requestsCreated[0]['headers']['x-goog-api-key']);
		$this->assertSame('gemini-2.5-flash-image:generateContent', $service->fake->calls[0]['path']);

		$payload = $service->fake->lastPayload();
		$this->assertSame([['text' => 'A red dot']], $payload['contents'][0]['parts']);
		$this->assertSame(['Image'], $payload['generationConfig']['responseModalities']);
		$this->assertSame('16:9', $payload['generationConfig']['imageConfig']['aspectRatio']);
	}

	public function testUnknownModelFallsBackToFirst(): void
	{
		$service = $this->makeImageService('Gemini', ['model' => 'nope']);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertSame('gemini-3-pro-image-preview:generateContent', $service->fake->calls[0]['path']);
	}

	public function testImageToImageSendsEveryImageInline(): void
	{
		$service = $this->makeImageService('Gemini');
		$service->fake->queue(self::reply());

		$service->imageToImage('Make it blue', [self::pngBytes(), self::pngBytes(8, 8)]);

		$parts = $service->fake->lastPayload()['contents'][0]['parts'];
		$this->assertCount(3, $parts);
		$this->assertSame('image/png', $parts[1]['inlineData']['mimeType']);
		$this->assertStringStartsWith("\x89PNG", base64_decode($parts[2]['inlineData']['data']));
	}

	public function testReplyWithoutImageThrows(): void
	{
		$service = $this->makeImageService('Gemini');
		$service->fake->queue(['candidates' => [['content' => ['parts' => [['text' => 'I cannot draw that']]]]]]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}

	public function testHttpErrorPropagates(): void
	{
		$service = $this->makeImageService('Gemini');
		$service->fake->queue(new \RuntimeException('PLG_SYSTEM_AITINY_LIB_ERR_HTTP:400|Bad'));

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_HTTP:400|Bad');

		$service->textToImage('A red dot');
	}
}
