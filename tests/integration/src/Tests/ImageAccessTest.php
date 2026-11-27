<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * The image AJAX task must honour the image feature's "show" and access level settings, like every other AI task.
 * Otherwise any visitor with a session token can spend the site's image credits and write files into its media.
 *
 * None of these tests may reach a real image provider: refused requests never should, and the control test uses an
 * invalid image API key, so a request which gets past the access checks fails at the provider for free.
 */
final class ImageAccessTest extends AbstractE2ETestCase
{
	private const FIELDS = ['prompt' => 'A single red dot on a white background'];

	protected function setUp(): void
	{
		// Image settings that would really generate an image, were the request let through.
		self::docker()->mergePluginParams(
			['image_show' => 1, 'image_accesslevel' => 6] + array_intersect_key(
				self::provider('openai'), array_flip(['image_service', 'image_apikey', 'image_model'])
			)
		);
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(['image_show' => 1, 'image_accesslevel' => 6]);
	}

	public function testRefusedWithoutToken(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::adminBrowser(), 'image', self::FIELDS, true, false), self::REFUSED_NO_TOKEN,
				'An image request without a token'
			)
		);
	}

	public function testRegisteredUserBelowAccessLevelRefused(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::frontendBrowser(), 'image', self::FIELDS, false), self::REFUSED_NO_ACCESS,
				'An image request from a Registered user'
			)
		);
	}

	public function testRegisteredUserRefusedWithEmptyAccessLevel(): void
	{
		self::docker()->mergePluginParams(['image_accesslevel' => '']);

		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::frontendBrowser(), 'image', self::FIELDS, false), self::REFUSED_NO_ACCESS,
				'An image request from a Registered user with an empty access level'
			)
		);
	}

	public function testSuperUserPassesEmptyAccessLevel(): void
	{
		self::docker()->mergePluginParams(['image_accesslevel' => '', 'image_apikey' => 'invalid-key-for-the-control-test']);

		$reply = self::ajax(self::adminBrowser(), 'image', self::FIELDS, true);

		$this->assertFalse($reply['success'] ?? null, 'The control request generated an image with an invalid key');
		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, 'A Super User was refused');
	}

	public function testGuestRefused(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::browser(), 'image', self::FIELDS, false), self::REFUSED_NO_ACCESS,
				'An image request from a guest'
			)
		);
	}

	public function testBackendGuestRefused(): void
	{
		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::browser(), 'image', self::FIELDS, true), self::REFUSED_NO_ACCESS,
				'A backend image request from a guest'
			)
		);
	}

	public function testImageFeatureOffRefusesEvenSuperUser(): void
	{
		self::docker()->mergePluginParams(['image_show' => 0]);

		$this->assertNoNewImages(
			fn() => self::assertRefused(
				self::ajax(self::adminBrowser(), 'image', self::FIELDS, true), self::REFUSED_NO_ACCESS,
				'An image request with the image feature turned off'
			)
		);
	}

	/**
	 * Control: a Super User gets past the access checks. The invalid API key makes the provider refuse it instead,
	 * with a different message, so nothing is generated or paid for.
	 */
	public function testSuperUserPassesAccessCheck(): void
	{
		self::docker()->mergePluginParams(['image_apikey' => 'invalid-key-for-the-control-test']);

		$reply = self::ajax(self::adminBrowser(), 'image', self::FIELDS, true);

		$this->assertFalse($reply['success'] ?? null, 'The control request generated an image with an invalid key');
		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, 'A Super User was refused');
		$this->assertNotSame(self::REFUSED_NO_TOKEN, $reply['message'] ?? null, 'A Super User was refused');
	}

	private function assertNoNewImages(callable $request): void
	{
		$before = $this->imageFiles();

		$request();

		$this->assertSame($before, $this->imageFiles(), 'A refused image request wrote files into the media folder');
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
