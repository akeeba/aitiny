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

final class OpenAIServiceTest extends ImageServiceTestCase
{
	private static function reply(): array
	{
		return ['data' => [['b64_json' => base64_encode(self::IMAGE)]]];
	}

	public function testCapabilities(): void
	{
		$service = $this->makeImageService('OpenAI');

		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_TXT2IMG));
		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_IMG2IMG));
		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_MULTI_IMAGE));
		$this->assertFalse($service->hasCapability(ImageServiceInterface::CAP_IMG_REFERENCE));
	}

	public function testTextToImageUsesCreateRequest(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'dall-e-3']);
		$service->fake->queue(self::reply());

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));
		$this->assertCount(1, $service->fake->calls);
	}

	public function testDallE3Payload(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'dall-e-3', 'aspectRatio' => AspectRatioEnum::WIDESCREEN_LANDSCAPE]);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertSame('https://api.openai.com/v1/', $service->requestsCreated[0]['endpoint']);
		$this->assertSame('Bearer img-key', $service->requestsCreated[0]['headers']['Authorization']);
		$this->assertSame('/images/generations', $service->fake->calls[0]['path']);
		$this->assertSame(
			['prompt' => 'A red dot', 'model' => 'dall-e-3', 'n' => 1, 'partial_images' => 0, 'response_format' => 'b64_json', 'size' => '1792x1024'],
			$service->fake->lastPayload()
		);
	}

	public function testUnknownModelFallsBackToFirst(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'no-such-model']);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertSame('gpt-image-1-mini', $service->fake->lastPayload()['model']);
	}

	public function testGptImage1GetsNoResponseFormat(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-1']);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$payload = $service->fake->lastPayload();
		$this->assertArrayNotHasKey('response_format', $payload);
		$this->assertSame('png', $payload['output_format']);
		$this->assertSame('1024x1024', $payload['size']);
	}

	/**
	 * GPT Image models as saved in the plugin options => the model ID sent to the API.
	 *
	 * Up to 2.1.0 GPT Image 1.5 was saved as gpt-image-1-5, which is not an OpenAI model ID (gh-41).
	 */
	public static function gptImageModels(): array
	{
		return [
			'GPT Image 1'                 => ['gpt-image-1', 'gpt-image-1'],
			'GPT Image 1 Mini'            => ['gpt-image-1-mini', 'gpt-image-1-mini'],
			'GPT Image 1.5'               => ['gpt-image-1.5', 'gpt-image-1.5'],
			'GPT Image 1.5, pre-2.2.0 key' => ['gpt-image-1-5', 'gpt-image-1.5'],
		];
	}

	#[DataProvider('gptImageModels')]
	public function testGptImageModelsGenerationPayload(string $model, string $apiModel): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => $model, 'aspectRatio' => AspectRatioEnum::PHOTO_PORTRAIT]);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$payload = $service->fake->lastPayload();
		$this->assertSame($apiModel, $payload['model']);
		$this->assertArrayNotHasKey('response_format', $payload);
		$this->assertSame('png', $payload['output_format']);
		$this->assertSame('low', $payload['moderation']);
		$this->assertSame('1024x1536', $payload['size']);
	}

	#[DataProvider('gptImageModels')]
	public function testGptImageModelsEditingPayload(string $model, string $apiModel): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => $model, 'aspectRatio' => AspectRatioEnum::PHOTO_LANDSCAPE]);
		$service->multipartQueue[] = self::reply();

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$fields = $service->multipartCalls[0]['fields'];
		$this->assertSame($apiModel, $fields['model']);
		$this->assertArrayNotHasKey('response_format', $fields);
		$this->assertSame('png', $fields['output_format']);
		$this->assertSame('high', $fields['input_fidelity']);
		$this->assertSame('1536x1024', $fields['size']);
	}

	public function testDallE2EditingKeepsResponseFormat(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'dall-e-2', 'size' => ImageSizeEnum::LARGE]);
		$service->multipartQueue[] = self::reply();

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$fields = $service->multipartCalls[0]['fields'];
		$this->assertSame('dall-e-2', $fields['model']);
		$this->assertSame('b64_json', $fields['response_format']);
		$this->assertArrayNotHasKey('input_fidelity', $fields);
		$this->assertSame('1024x1024', $fields['size']);
	}

	public static function aspectRatios(): array
	{
		return [
			'gpt-image-1 landscape' => ['gpt-image-1', AspectRatioEnum::PHOTO_LANDSCAPE, ImageSizeEnum::SMALL, '1536x1024'],
			'gpt-image-1 portrait'  => ['gpt-image-1', AspectRatioEnum::WIDESCREEN_PORTRAIT, ImageSizeEnum::SMALL, '1024x1536'],
			'gpt-image-1 square'    => ['gpt-image-1', AspectRatioEnum::SQUARE, ImageSizeEnum::SMALL, '1024x1024'],
			'gpt-image-1-mini wide' => ['gpt-image-1-mini', AspectRatioEnum::CINEMASCOPE, ImageSizeEnum::SMALL, '1536x1024'],
			'gpt-image-1.5 tall'    => ['gpt-image-1.5', AspectRatioEnum::SCREEN_PORTRAIT, ImageSizeEnum::LARGE, '1024x1536'],
			'dall-e-2 small'        => ['dall-e-2', AspectRatioEnum::SQUARE, ImageSizeEnum::SMALL, '256x256'],
			'dall-e-2 medium'       => ['dall-e-2', AspectRatioEnum::SQUARE, ImageSizeEnum::MEDIUM, '512x512'],
			'dall-e-2 large'        => ['dall-e-2', AspectRatioEnum::SQUARE, ImageSizeEnum::LARGE, '1024x1024'],
			'dall-e-3 portrait'     => ['dall-e-3', AspectRatioEnum::SCREEN_PORTRAIT, ImageSizeEnum::SMALL, '1024x1792'],
			'dall-e-3 square'       => ['dall-e-3', AspectRatioEnum::SQUARE, ImageSizeEnum::LARGE, '1024x1024'],
		];
	}

	#[DataProvider('aspectRatios')]
	public function testTranslateAspectRatio(string $model, AspectRatioEnum $ratio, ImageSizeEnum $size, string $expected): void
	{
		$this->assertSame($expected, $this->call($this->makeImageService('OpenAI'), 'translateAspectRatio', $model, $ratio, $size));
	}

	public function testEditingPostsMultipartAndCleansUp(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-1']);
		$service->multipartQueue[] = self::reply();

		$this->assertSame(self::IMAGE, $service->imageToImage('Make it blue', [self::pngBytes(), self::pngBytes(8, 8)]));

		$call = $service->multipartCalls[0];
		$this->assertSame('https://api.openai.com/v1/images/edits', $call['url']);
		$this->assertSame('Bearer img-key', $call['headers']['Authorization']);
		$this->assertSame('Make it blue', $call['fields']['prompt']);
		$this->assertSame('high', $call['fields']['input_fidelity']);
		$this->assertArrayNotHasKey('response_format', $call['fields']);
		$this->assertStringStartsWith("\x89PNG", $call['fields']['image[0]']['file']);
		$this->assertArrayHasKey('image[1]', $call['fields']);
		$this->assertSame([], preg_grep('/\.png$/', $this->tempFiles()), 'Temporary reference images were left behind');
	}

	public function testEditingErrorCleansUpAndRethrows(): void
	{
		$service = $this->makeImageService('OpenAI');
		$service->multipartQueue[] = new \RuntimeException('HTTP code 400');

		try
		{
			$service->imageToImage('Make it blue', [self::pngBytes()]);
			$this->fail('The error was swallowed');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('HTTP code 400', $e->getMessage());
		}

		$this->assertSame([], preg_grep('/\.png$/', $this->tempFiles()));
	}

	public function testEditingLeavesNoTemporaryFiles(): void
	{
		$this->newBug('OpenAI image editing leaves an empty atn_* file in the temp folder per reference image (tempnam() file never deleted)');

		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-1']);
		$service->multipartQueue[] = self::reply();

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$this->assertSame([], $this->tempFiles());
	}

	public function testMissingImageInReplyThrows(): void
	{
		$service = $this->makeImageService('OpenAI');
		$service->fake->queue(['data' => []]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}

	public function testHttpErrorPropagates(): void
	{
		$service = $this->makeImageService('OpenAI');
		$service->fake->queue(new \RuntimeException('PLG_SYSTEM_AITINY_LIB_ERR_HTTP:401|Bad key'));

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_HTTP:401|Bad key');

		$service->textToImage('A red dot');
	}

	public function testStyleIsAppendedToPrompt(): void
	{
		$service = $this->makeImageService('OpenAI', ['style' => 'watercolour']);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertStringStartsWith("A red dot\n\n", $service->fake->lastPayload()['prompt']);
		$this->assertGreaterThan(strlen("A red dot\n\n"), strlen($service->fake->lastPayload()['prompt']));
	}
}
