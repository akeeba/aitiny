<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

final class AIImageConfigTest extends TestCase
{
	/**
	 * A complete set of image params.
	 */
	private static function registry(array $params = []): Registry
	{
		return new Registry(
			$params + [
				'image_service'   => 'OpenAI',
				'image_apikey'    => 'k',
				'image_model'     => 'gpt-image-2',
				'image_aspect'    => '1:1',
				'image_size'      => 'small',
				'image_sampler'   => 'Euler',
				'image_steps'     => 20,
				'image_cfg_scale' => 7,
			]
		);
	}

	public function testSamplerWhitelist(): void
	{
		$this->assertSame('DPM++ 2M', AIImageConfig::fromPlugin(self::registry(['image_sampler' => 'DPM++ 2M']))->sampler);
		$this->assertSame('Euler', AIImageConfig::fromPlugin(self::registry(['image_sampler' => 'rm -rf']))->sampler);
	}

	public function testStepsAndCfgScaleAreClamped(): void
	{
		$this->assertSame(1, AIImageConfig::fromPlugin(self::registry(['image_steps' => 0]))->steps);
		$this->assertSame(150, AIImageConfig::fromPlugin(self::registry(['image_steps' => 500]))->steps);
		$this->assertSame(1.0, AIImageConfig::fromPlugin(self::registry(['image_cfg_scale' => 0.2]))->cfg_scale);
		$this->assertSame(30.0, AIImageConfig::fromPlugin(self::registry(['image_cfg_scale' => 99]))->cfg_scale);
	}

	public function testAspectRatioAndSizeDefaults(): void
	{
		$config = AIImageConfig::fromPlugin(self::registry(['image_aspect' => 'bogus', 'image_size' => 'huge']));

		$this->assertSame(AspectRatioEnum::SQUARE, $config->aspectRatio);
		$this->assertSame(ImageSizeEnum::MEDIUM, $config->size);
	}

	public function testFluxEndpoint(): void
	{
		$this->assertSame(
			'https://api.eu.bfl.ai/v1/',
			AIImageConfig::fromPlugin(self::registry(['image_service' => 'Flux', 'image_flux_endpoint' => 'api.eu.bfl.ai']))->endpoint
		);
	}

	public function testWithMethodsReturnCopies(): void
	{
		$config = AIImageConfig::fromPlugin(self::registry());

		$styled = $config->withStyle('watercolor');
		$this->assertNotSame($config, $styled);
		$this->assertSame('', $config->style);
		$this->assertSame('watercolor', $styled->style);

		$wide = $config->withAspectRatio('16:9');
		$this->assertSame(AspectRatioEnum::SQUARE, $config->aspectRatio);
		$this->assertSame(AspectRatioEnum::WIDESCREEN_LANDSCAPE, $wide->aspectRatio);

		$this->assertSame($config, $config->withAspectRatio('nonsense'));

		$large = $config->withSize(ImageSizeEnum::LARGE);
		$this->assertSame(ImageSizeEnum::SMALL, $config->size);
		$this->assertSame(ImageSizeEnum::LARGE, $large->size);
	}

	public function testA1111EndpointIsUsed(): void
	{
		$config = AIImageConfig::fromPlugin(
			self::registry(['image_service' => 'A1111', 'image_endpoint' => 'http://127.0.0.1:7860'])
		);

		$this->assertSame('http://127.0.0.1:7860', $config->endpoint);
	}

	public function testEndpointIgnoredForOtherServices(): void
	{
		$config = AIImageConfig::fromPlugin(
			self::registry(['image_service' => 'OpenAI', 'image_endpoint' => 'http://127.0.0.1:7860'])
		);

		$this->assertNull($config->endpoint);
	}

	public function testWithSizeAcceptsString(): void
	{
		$config = AIImageConfig::fromPlugin(self::registry());

		$this->assertSame(ImageSizeEnum::LARGE, $config->withSize('large')->size);
		$this->assertSame(ImageSizeEnum::MEDIUM, $config->withSize('medium')->size);
		$this->assertSame($config, $config->withSize('small'));
		$this->assertSame($config, $config->withSize('nonsense'));
	}

	public function testDefaultStyleIsRead(): void
	{
		$config = AIImageConfig::fromPlugin(self::registry(['image_style' => 'watercolor']));

		$this->assertSame('watercolor', $config->style);
		// An empty or missing per-request style (CLI option omitted, "Use Default" in the dialog) keeps the default
		$this->assertSame('watercolor', $config->withStyle(null)->style);
		$this->assertSame('hiphop', $config->withStyle('hiphop')->style);
	}

	public function testMissingSamplerStepsCfgUseDefaults(): void
	{
		$config = AIImageConfig::fromPlugin(new Registry(['image_service' => 'OpenAI', 'image_aspect' => '1:1']));

		$this->assertSame('Euler', $config->sampler);
		$this->assertSame(20, $config->steps);
		$this->assertSame(7.0, $config->cfg_scale);
	}

	public function testEmptySamplerStepsCfgUseDefaults(): void
	{
		// Fields the user cleared are saved as empty strings
		$config = AIImageConfig::fromPlugin(
			self::registry(['image_sampler' => '', 'image_steps' => '', 'image_cfg_scale' => ''])
		);

		$this->assertSame('Euler', $config->sampler);
		$this->assertSame(20, $config->steps);
		$this->assertSame(7.0, $config->cfg_scale);
	}
}
