<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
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
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-2']);
		$service->fake->queue(self::reply());

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));
		$this->assertCount(1, $service->fake->calls);
	}

	/**
	 * Only the GPT Image models OpenAI has not shut down (gh-46). GPT Image 2 is scheduled for removal on 2027-02-10
	 * and will be dropped from this list then.
	 */
	public function testModels(): void
	{
		$this->assertSame(
			['gpt-image-2.6-sunburst', 'gpt-image-2.6-flare', 'gpt-image-2.5-sunburst', 'gpt-image-2.5-flare', 'gpt-image-2'],
			array_keys($this->makeImageService('OpenAI')->getModels())
		);
	}

	public static function models(): array
	{
		return [
			'GPT Image 2.6 Sunburst' => ['gpt-image-2.6-sunburst'],
			'GPT Image 2.6 Flare'    => ['gpt-image-2.6-flare'],
			'GPT Image 2.5 Sunburst' => ['gpt-image-2.5-sunburst'],
			'GPT Image 2.5 Flare'    => ['gpt-image-2.5-flare'],
			'GPT Image 2'            => ['gpt-image-2'],
		];
	}

	#[DataProvider('models')]
	public function testGenerationPayload(string $model): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => $model, 'aspectRatio' => AspectRatioEnum::WIDESCREEN_LANDSCAPE]);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertSame('https://api.openai.com/v1/', $service->requestsCreated[0]['endpoint']);
		$this->assertSame('Bearer img-key', $service->requestsCreated[0]['headers']['Authorization']);
		$this->assertSame('/images/generations', $service->fake->calls[0]['path']);
		$this->assertSame(
			[
				'prompt'         => 'A red dot',
				'model'          => $model,
				'n'              => 1,
				'partial_images' => 0,
				'size'           => '1536x1024',
				'moderation'     => 'low',
				'output_format'  => 'png',
			],
			$service->fake->lastPayload()
		);
	}

	/**
	 * gpt-image-2 rejects input_fidelity: it always works at high fidelity.
	 */
	#[DataProvider('models')]
	public function testEditingPayload(string $model): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => $model, 'aspectRatio' => AspectRatioEnum::PHOTO_PORTRAIT]);
		$service->multipartQueue[] = self::reply();

		$service->imageToImage('Make it blue', [self::pngBytes()]);

		$fields = $service->multipartCalls[0]['fields'];
		$this->assertSame($model, $fields['model']);
		$this->assertArrayNotHasKey('response_format', $fields);
		$this->assertArrayNotHasKey('input_fidelity', $fields);
		$this->assertSame('png', $fields['output_format']);
		$this->assertSame('1024x1536', $fields['size']);
	}

	/**
	 * Models no longer offered fall back to GPT Image 2.6 Sunburst. Up to 2.1.0 GPT Image 1.5 was saved as
	 * gpt-image-1-5 (gh-41).
	 */
	public static function retiredModels(): array
	{
		return [
			'unknown'                      => ['no-such-model'],
			'Dall-E 2'                     => ['dall-e-2'],
			'Dall-E 3'                     => ['dall-e-3'],
			'GPT Image 1'                  => ['gpt-image-1'],
			'GPT Image 1 Mini'             => ['gpt-image-1-mini'],
			'GPT Image 1.5'                => ['gpt-image-1.5'],
			'GPT Image 1.5, pre-3.0.0 key' => ['gpt-image-1-5'],
		];
	}

	#[DataProvider('retiredModels')]
	public function testRetiredModelFallsBackToSunburst(string $model): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => $model]);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$this->assertSame('gpt-image-2.6-sunburst', $service->fake->lastPayload()['model']);
	}

	public static function aspectRatios(): array
	{
		return [
			'square'           => [AspectRatioEnum::SQUARE, '1024x1024'],
			'screen landscape' => [AspectRatioEnum::SCREEN_LANDSCAPE, '1536x1024'],
			'photo landscape'  => [AspectRatioEnum::PHOTO_LANDSCAPE, '1536x1024'],
			'widescreen'       => [AspectRatioEnum::WIDESCREEN_LANDSCAPE, '1536x1024'],
			'cinemascope'      => [AspectRatioEnum::CINEMASCOPE, '1536x1024'],
			'screen portrait'  => [AspectRatioEnum::SCREEN_PORTRAIT, '1024x1536'],
			'photo portrait'   => [AspectRatioEnum::PHOTO_PORTRAIT, '1024x1536'],
			'tall'             => [AspectRatioEnum::WIDESCREEN_PORTRAIT, '1024x1536'],
		];
	}

	#[DataProvider('aspectRatios')]
	public function testTranslateAspectRatio(AspectRatioEnum $ratio, string $expected): void
	{
		$this->assertSame($expected, $this->call($this->makeImageService('OpenAI'), 'translateAspectRatio', $ratio));
	}

	public function testEditingPostsMultipartAndCleansUp(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-2']);
		$service->multipartQueue[] = self::reply();

		$this->assertSame(self::IMAGE, $service->imageToImage('Make it blue', [self::pngBytes(), self::pngBytes(8, 8)]));

		$call = $service->multipartCalls[0];
		$this->assertSame('https://api.openai.com/v1/images/edits', $call['url']);
		$this->assertSame('Bearer img-key', $call['headers']['Authorization']);
		$this->assertSame('Make it blue', $call['fields']['prompt']);
		$this->assertArrayNotHasKey('response_format', $call['fields']);
		$this->assertStringStartsWith("\x89PNG", $call['fields']['image[0]']['file']);
		$this->assertArrayHasKey('image[1]', $call['fields']);
		$this->assertSame([], preg_grep('/\.png$/', $this->tempFiles()), 'Temporary reference images were left behind');
	}

	/**
	 * An image which cannot be converted is skipped; the usable ones are still sent (gh-45).
	 */
	public function testEditingSkipsUnusableImages(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-2']);
		$service->multipartQueue[] = self::reply();

		$this->assertSame(self::IMAGE, $service->imageToImage('Make it blue', ['not an image', self::pngBytes()]));

		$fields = $service->multipartCalls[0]['fields'];
		$this->assertStringStartsWith("\x89PNG", $fields['image[0]']['file']);
		$this->assertArrayNotHasKey('image[1]', $fields);
	}

	/**
	 * When no image can be converted, the user is told so and nothing is sent (gh-45).
	 */
	public function testEditingWithNoUsableImagesThrows(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-2']);

		try
		{
			$service->imageToImage('Make it blue', ['not an image', 'not one either']);
			$this->fail('Unusable images were accepted');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('PLG_SYSTEM_AITINY_LIB_ERR_NO_USABLE_IMAGES', $e->getMessage());
		}

		$this->assertSame([], $service->multipartCalls);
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

		$this->assertSame([], $this->tempFiles());
	}

	public function testEditingLeavesNoTemporaryFiles(): void
	{
		$service = $this->makeImageService('OpenAI', ['model' => 'gpt-image-2']);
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
