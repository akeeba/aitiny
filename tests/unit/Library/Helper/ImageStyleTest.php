<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageStyleTest extends TestCase
{
	public static function slugs(): iterable
	{
		$styles = json_decode(file_get_contents(__DIR__ . '/../../../../plugins/system/aitiny/src/styles.json'), true);

		foreach ($styles as $style)
		{
			yield $style['slug'] => [$style['slug']];
		}
	}

	#[DataProvider('slugs')]
	public function testEveryStyleHasAPromptAndLabel(string $slug): void
	{
		$this->assertNotEmpty(ImageStyle::getPrompt($slug));
		$this->assertArrayHasKey($slug, ImageStyle::getStyleLabels());
	}

	public function testUnknownStyleHasNoPrompt(): void
	{
		$this->assertNull(ImageStyle::getPrompt('no-such-style'));
		$this->assertNull(ImageStyle::getPrompt(''));
	}
}
