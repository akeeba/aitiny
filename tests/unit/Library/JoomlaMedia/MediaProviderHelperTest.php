<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\JoomlaMedia;

use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Media URI paths must always have a slash after the adapter name: Joomla's local adapter builds URLs by plain
 * concatenation, so `local-images:aitiny/a.png` becomes `…/imagesaitiny/a.png`.
 */
final class MediaProviderHelperTest extends TestCase
{
	/**
	 * Builds a helper without booting Joomla, with the default adapter pre-set so that no provider manager is needed.
	 */
	private function makeHelper(string $defaultAdapter = 'local-images'): MediaProviderHelper
	{
		$reflection = new \ReflectionClass(MediaProviderHelper::class);
		$helper     = $reflection->newInstanceWithoutConstructor();
		$property   = $reflection->getProperty('defaultAdapterName');
		$property->setValue($helper, $defaultAdapter);

		return $helper;
	}

	public static function fieldUris(): array
	{
		return [
			'image fragment'          => [
				'images/a/b.png#joomlaImage://local-images/a/b.png?width=1&height=1',
				'local-images:/a/b.png',
			],
			'other adapter'           => [
				'files/x.pdf#joomlaImage://local-files/x.pdf',
				'local-files:/x.pdf',
			],
			'fragment, no query'      => [
				'images/a.png#joomlaImage://local-images/a.png',
				'local-images:/a.png',
			],
			'relative, images prefix' => ['images/aitiny-e2e/sample.png', 'local-images:/aitiny-e2e/sample.png'],
			'absolute URL untouched'  => ['https://example.com/images/a.png?x=1', 'https://example.com/images/a.png?x=1'],
			'media URI untouched'     => ['local-images:/a/b.png', 'local-images:/a/b.png'],
			'media URI gets a slash'  => ['local-files:x/y.pdf', 'local-files:/x/y.pdf'],
			'media URI, adapter root' => ['local-images:', 'local-images:/'],
		];
	}

	#[DataProvider('fieldUris')]
	public function testMediaFieldUriToMediaUri(string $fieldUri, string $expected): void
	{
		$actual = $this->makeHelper()->mediaFieldUriToMediaUri($fieldUri);

		// The relative fallback returns a bare path; the adapter is added by splitMediaPath().
		if ($fieldUri === 'images/aitiny-e2e/sample.png')
		{
			$this->assertSame('/aitiny-e2e/sample.png', $actual);

			return;
		}

		$this->assertSame($expected, $actual);
	}

	public static function mediaPaths(): array
	{
		return [
			'bare path'          => ['aitiny-e2e/sample.png', 'local-images', '/aitiny-e2e/sample.png'],
			'slash path'         => ['/aitiny-e2e/sample.png', 'local-images', '/aitiny-e2e/sample.png'],
			'adapter, no slash'  => ['local-files:x/y.pdf', 'local-files', '/x/y.pdf'],
			'adapter, slash'     => ['local-files:/x/y.pdf', 'local-files', '/x/y.pdf'],
			'adapter, root only' => ['local-images:', 'local-images', '/'],
		];
	}

	#[DataProvider('mediaPaths')]
	public function testSplitMediaPath(string $input, string $adapter, string $path): void
	{
		$this->assertSame(['adapter' => $adapter, 'path' => $path], $this->makeHelper()->splitMediaPath($input));
	}

	public function testFieldUriRoundTripsThroughSplit(): void
	{
		$helper = $this->makeHelper();
		$info   = $helper->splitMediaPath(
			$helper->mediaFieldUriToMediaUri('images/aitiny-e2e/sample.png#joomlaImage://local-images/aitiny-e2e/sample.png')
		);

		$this->assertSame(['adapter' => 'local-images', 'path' => '/aitiny-e2e/sample.png'], $info);
	}

	public function testMediaUriRoundTripsThroughSplit(): void
	{
		$helper = $this->makeHelper();
		$info   = $helper->splitMediaPath($helper->mediaFieldUriToMediaUri('local-files:/aitiny-e2e/sample.png'));

		$this->assertSame(['adapter' => 'local-files', 'path' => '/aitiny-e2e/sample.png'], $info);
	}
}
