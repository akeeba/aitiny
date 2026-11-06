<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;

/**
 * The AI overlay's Image tab task (sidecarImage) validates its input before it calls the image service, and only
 * saves or discards images it generated for the same user in the same session.
 *
 * No image is generated here: the image service has an invalid key, so the one request which reaches it fails for
 * free. Generating and saving a real image is the browser suite's job (sidecar-image.spec, one live provider).
 */
final class SidecarImageTest extends SidecarTestCase
{
	private const INVALID_REFERENCE = 'The reference image is not a valid image. Only PNG, JPEG, WebP, GIF, and BMP images up to 50 MB are supported.';

	protected function setUp(): void
	{
		parent::setUp();

		self::docker()->mergePluginParams(
			['image_service' => 'OpenAI', 'image_apikey' => 'invalid-key-for-the-control-test', 'image_model' => 'gpt-image-2']
		);
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(['image_service' => 'Gemini', 'image_apikey' => '', 'image_model' => '']);

		parent::tearDown();
	}

	public function testGenerateNeedsAPrompt(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::sidecar(self::adminBrowser(), 'sidecarImage', 'generate', ['prompt' => "  \n "]), self::IMAGE_NO_PROMPT,
				'An image request without a prompt'
			)
		);
	}

	/**
	 * Here the reference image must be a data URI; raw data or anything else is refused before the service is called.
	 */
	public function testGenerateRefusesAReferenceImageWhichIsNotADataUri(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::sidecar(
					self::adminBrowser(), 'sidecarImage', 'generate',
					['prompt' => 'Make it blue', 'reference_image' => 'not an image at all']
				),
				self::INVALID_REFERENCE, 'An image request with a reference image which is not a data URI'
			)
		);
	}

	public function testGenerateRefusesAnUnknownReferenceToken(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::sidecar(
					self::adminBrowser(), 'sidecarImage', 'generate',
					['prompt' => 'Make it blue', 'reference_token' => bin2hex(random_bytes(16))]
				),
				self::IMAGE_NOT_FOUND, 'An image request referencing an image token this session never got'
			)
		);
	}

	/**
	 * Tokens of images this session did not generate are unknown, whether well-formed, malformed or path-like.
	 */
	public function testSaveAndDiscardOnlyKnowThisSessionsImages(): void
	{
		$browser = self::adminBrowser();

		foreach ([bin2hex(random_bytes(16)), 'not-a-token', '../../configuration', ''] as $token)
		{
			$this->assertNoNewImages(
				fn() => self::assertRefused(
					self::sidecar($browser, 'sidecarImage', 'save', ['token' => $token, 'filename' => 'aitiny-e2e-unknown']),
					self::IMAGE_NOT_FOUND, 'Saving an unknown image token'
				)
			);

			self::assertRefused(
				self::sidecar($browser, 'sidecarImage', 'discard', ['token' => $token]), self::IMAGE_NOT_FOUND,
				'Discarding an unknown image token'
			);
		}
	}

	/**
	 * Control: a complete request gets past the checks and is stopped by the image service (invalid key).
	 */
	public function testGenerateReachesTheImageService(): void
	{
		$reply = null;

		$this->assertNoNewImages(
			function () use (&$reply) {
				$reply = self::sidecar(
					self::adminBrowser(), 'sidecarImage', 'generate', ['prompt' => 'A single red dot on a white background']
				);
			}
		);

		$this->assertFalse($reply['success'] ?? null, 'An image was generated with an invalid key');

		foreach ([self::REFUSED_NO_TOKEN, self::REFUSED_NO_ACCESS, self::IMAGE_NO_PROMPT, self::IMAGE_BAD_OP] as $refusal)
		{
			$this->assertNotSame($refusal, $reply['message'] ?? null, 'The control request was refused before the image service');
		}
	}

	private function assertNoNewImages(callable $request): void
	{
		$before = $this->imageFiles();

		$request();

		$this->assertSame($before, $this->imageFiles(), 'An image request which failed wrote files into the media folder');
	}

	private function imageFiles(): array
	{
		$root  = self::config()['site']['root'] . '/images';
		$files = [];

		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file)
		{
			$files[] = substr($file->getPathname(), strlen($root));
		}

		sort($files);

		return $files;
	}
}
