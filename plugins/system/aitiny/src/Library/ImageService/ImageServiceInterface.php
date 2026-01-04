<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService;

defined('_JEXEC') || die;

interface ImageServiceInterface
{
	/**
	 * Capability: Text To Image.
	 *
	 * The service supports generating new images from a prompt.
	 *
	 * @since 2.0.0
	 */
	public const CAP_TXT2IMG = 1000;

	/**
	 * Capability: Reference Image (feature of Text To Image).
	 *
	 * The service supports generating new images from a prompt using the provided image as a reference.
	 *
	 * Note: some services may implement this as part of Image To Image. Some others, like Minimax, implement this as
	 * part of Text To Image.
	 *
	 * @since 2.0.0
	 */
	public const CAP_IMG_REFERENCE = 1010;

	/**
	 * Capability: Image Editing (Image To Image)
	 *
	 * The service supports editing an existing image using a prompt.
	 *
	 * @since 2.0.0
	 */
	public const CAP_IMG2IMG = 2000;

	/**
	 * Capability: Multi-Image Editing (feature of Image Editing)
	 *
	 * The service supports image generation by combining multiple images using a prompt.
	 *
	 * @since 2.0.0
	 */
	public const CAP_MULTI_IMAGE = 2010;

	/**
	 * Returns the capabilities of the AI image service.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public function getCapabilities(): array;

	/**
	 * Checks if the AI image service has the specified capability.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public function hasCapability(int $capability): bool;

	/**
	 * Returns the (hard-coded) list of supported models as an array (modelSlug => humanReadableName).
	 *
	 * @return  string[]
	 * @since   2.0.0
	 */
	public function getModels(): array;

	/**
	 * Converts a given text prompt into an image, optionally using a reference image to influence the output.
	 *
	 * Requires the CAP_TXT2IMG capability. Lack of capability raises a RuntimeException.
	 *
	 * Reference image requires the CAP_IMG_REFERENCE capability. Image is provided as binary data.
	 *
	 * @param   string       $prompt          The textual description to generate the image from.
	 * @param   string|null  $referenceImage  An optional reference image to guide the generation process.
	 *
	 * @return  string  The generated image as binary data.
	 * @since   2.0.0
	 */
	public function textToImage(string $prompt, ?string $referenceImage = null): string;

	/**
	 * Generates a new image based on the provided prompt and reference image(s).
	 *
	 * Requires the CAP_IMG2IMG capability. Lack of capability raises a RuntimeException.
	 *
	 * Array of reference images requires the CAP_MULTI_IMAGE capability. Otherwise, only the first image in the array
	 * will be taken into account. Images are provided as binary data.
	 *
	 * @param   string  $prompt          A textual description of the desired image output.
	 * @param   array   $referenceImage  Reference images used to influence the generated output.
	 *
	 * @return  string  The generated image as binary data.
	 * @since   2.0.0
	 */
	public function imageToImage(string $prompt, array $referenceImages): string;
}