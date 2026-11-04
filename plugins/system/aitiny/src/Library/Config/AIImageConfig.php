<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

defined('_JEXEC') || die;

class AIImageConfig implements AIImageConfigurationInterface
{
	use ImmutableConfigTrait;

	/**
	 * The custom service endpoint. Optional. NULL to use the default.
	 *
	 * @var    string|null
	 * @since  2.0.0
	 */
	private ?string $endpoint;

	/**
	 * The API Key for the service. NULL to ignore it.
	 *
	 * @var   string|null
	 * @since 2.0.0
	 */
	private ?string $apiKey;

	/**
	 * The model to use for image generation.
	 *
	 * @var   string|null
	 * @since 2.0.0
	 */
	private ?string $model;

	/**
	 * The image style slug.
	 *
	 * @var   string
	 * @since 2.0.0
	 */
	private string $style = '';

	/**
	 * The aspect ratio for the generated image.
	 *
	 * Different services support different sets of aspect ratios. The service may choose to use a different aspect
	 * ratio, one that's the closest fit of what's supported compared to what you defined here.
	 *
	 * @var   AspectRatioEnum
	 * @since 2.0.0
	 */
	private AspectRatioEnum $aspectRatio;

	/**
	 * The generated image size (small, medium, large).
	 *
	 * The semantics of image sizes are entirely service-specific. Consult the documentation.
	 *
	 * @var   ImageSizeEnum
	 * @since 2.0.0
	 */
	private ImageSizeEnum $size;

	/**
	 * A1111 sampling method.
	 *
	 * @var   string
	 * @since 2.0.0
	 */
	private string $sampler = 'Euler';

	/**
	 * A1111 number of sampling steps.
	 *
	 * @var   float
	 * @since 2.0.0
	 */
	private int $steps = 20;

	/**
	 * A1111 distilled CFG scale.
	 *
	 * @var   float
	 * @since 2.0.0
	 */
	private float $cfg_scale = 7.0;

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function __construct(array $options = [])
	{
		$this->populateFromArray($options);
	}

	/**
	 * Get the AI image service configuration instance from the plugin configuration.
	 *
	 * @param   Registry|null  $registry  The plugin parameters store. NULL to fetch it automatically.
	 *
	 * @return  self
	 * @throws  \Exception
	 * @since   1.0.0
	 */
	public static function fromPlugin(?Registry $registry = null): self
	{
		/** @var Registry $registry */
		$registry ??= Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
		$isA1111  = $registry->get('image_service') === 'A1111';
		$endpoint = $isA1111 ? $registry->get('image_endpoint', '') : null;

		// Special case: Flux
		if ($registry->get('image_service') === 'Flux')
		{
			$endpoint = 'https://' . $registry->get('image_flux_endpoint', 'api.bfl.ai') . '/v1/';
		}

		return new self(
			[
				'endpoint'    => $endpoint,
				'apiKey'      => $registry->get('image_apikey', ''),
				'model'       => $registry->get('image_model', ''),
				'style'       => $registry->get('image_style', ''),
				'aspectRatio' => $registry->get('image_aspect', ''),
				'size'        => $registry->get('image_size', null),
				'sampler'     => $registry->get('image_sampler', null),
				'steps'       => $registry->get('image_steps', null),
				'cfg_scale'   => $registry->get('image_cfg_scale', null),
			]
		);
	}

	/**
	 * Return a clone of the object with a different `style` applied.
	 *
	 * @param   string|null  $style  The new style.
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public function withStyle(?string $style): self
	{
		if ($style === null || $style === $this->style)
		{
			return $this;
		}

		$tempOptions          = $this->toArray();
		$tempOptions['style'] = $style ?: '';

		return new AIImageConfig($tempOptions);
	}

	/**
	 * Return a clone of the object with a different `aspectRatio` applied.
	 *
	 * @param   string|AspectRatioEnum|null  $aspectRatio  The new aspect ratio.
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public function withAspectRatio(string|AspectRatioEnum|null $aspectRatio): self
	{
		$newRatio = is_string($aspectRatio) ? AspectRatioEnum::tryFrom($aspectRatio) : $aspectRatio;

		if ($newRatio === null || $newRatio === $this->aspectRatio)
		{
			return $this;
		}

		$tempOptions          = $this->toArray();
		$tempOptions['aspectRatio'] = $newRatio->value;

		return new AIImageConfig($tempOptions);
	}

	/**
	 * Return a clone of the object with a different `size` applied.
	 *
	 * @param   string|ImageSizeEnum|null  $size  The new image size preference.
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public function withSize(string|ImageSizeEnum|null $size): self
	{
		$newSize = is_string($size) ? ImageSizeEnum::tryFrom($size) : $size;

		if ($newSize === null || $newSize === $this->size)
		{
			return $this;
		}

		$tempOptions          = $this->toArray();
		$tempOptions['size'] = $newSize->value;

		return new AIImageConfig($tempOptions);
	}

	protected function setEndpoint(?string $value): void
	{
		$this->endpoint = trim($value ?? '') ?: null;
	}

	protected function setApiKey(?string $value): void
	{
		$this->apiKey = trim($value ?? '') ?: null;
	}

	protected function setModel(?string $model): void
	{
		$this->model = trim($model ?? '') ?: null;
	}

	protected function setStyle(?string $style): void
	{
		$this->style = trim($style ?? '') ?: '';
	}

	protected function setAspectRatio(string|AspectRatioEnum|null $aspectRatio): void
	{
		if ($aspectRatio instanceof AspectRatioEnum)
		{
			$this->aspectRatio = $aspectRatio;

			return;
		}

		$normalised        = trim($aspectRatio ?? '') ?: '4:3';
		$this->aspectRatio = AspectRatioEnum::tryFrom($normalised) ?? AspectRatioEnum::SQUARE;
	}

	protected function setSize(string|ImageSizeEnum|null $imageSize): void
	{

		if ($imageSize instanceof ImageSizeEnum)
		{
			$this->size = $imageSize;

			return;
		}

		$normalised = trim($imageSize ?? '') ?: 'small';
		$this->size = ImageSizeEnum::tryFrom($normalised) ?: ImageSizeEnum::MEDIUM;
	}

	/**
	 * The A1111 setters take NULL for a parameter which was never saved, and keep the property's default.
	 */
	protected function setSampler(?string $sampler): void
	{
		$validSamplers = [
			'DPM2',
			'DPM++ 2M',
			'DPM++ SDE',
			'DPM++ 2M SDE',
			'DPM++ 3M SDE',
			'Euler',
		];

		if (!in_array($sampler, $validSamplers))
		{
			$sampler = 'Euler';
		}

		$this->sampler = $sampler;
	}

	protected function setSteps(?int $steps): void
	{
		if ($steps === null)
		{
			return;
		}

		$this->steps = max(1, min($steps, 150));
	}

	protected function setCfgScale(?float $cfgScale): void
	{
		if ($cfgScale === null)
		{
			return;
		}

		if ($cfgScale < 1.0)
		{
			$cfgScale = 1.0;
		}

		if ($cfgScale > 30.0)
		{
			$cfgScale = 30.0;
		}

		$this->cfg_scale = $cfgScale;
	}
}