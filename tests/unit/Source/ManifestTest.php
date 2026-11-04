<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Checks on the plugin options declared in the plugin manifest, aitiny.xml.
 */
final class ManifestTest extends TestCase
{
	public static function fluxEndpoints(): array
	{
		return [
			'EU multi-cluster'  => ['api.eu.bfl.ai', 'PLG_SYSTEM_AITINY_IMAGE_FLUX_ENDPOINT_OPT_EU'],
			'EU single cluster' => ['api.eu1.bfl.ai', 'PLG_SYSTEM_AITINY_IMAGE_FLUX_ENDPOINT_OPT_EU1'],
			'US multi-cluster'  => ['api.us.bfl.ai', 'PLG_SYSTEM_AITINY_IMAGE_FLUX_ENDPOINT_OPT_US'],
			'US single cluster' => ['api.us1.bfl.ai', 'PLG_SYSTEM_AITINY_IMAGE_FLUX_ENDPOINT_OPT_US1'],
		];
	}

	/**
	 * Each regional BFL endpoint is labelled with its own region, so a site choosing an EU endpoint for data residency
	 * does not get a US one.
	 */
	#[DataProvider('fluxEndpoints')]
	public function testFluxEndpointHasItsOwnRegionLabel(string $host, string $labelKey): void
	{
		$this->assertSame($labelKey, $this->fieldOptions('image_flux_endpoint')[$host] ?? null);
	}

	/**
	 * The hidden marker telling the installer that the saved Flux endpoint was chosen under the correct labels. It must
	 * default to 0: only the installer sets it to 1 (gh-46).
	 */
	public function testFluxEndpointMarkerIsHiddenAndDefaultsToZero(): void
	{
		$field = $this->field('image_flux_endpoint_fixed');

		$this->assertSame('hidden', (string) $field['type']);
		$this->assertSame('0', (string) $field['default']);
	}

	public static function imageServices(): array
	{
		return [
			'Flux'    => ['Flux'],
			'Gemini'  => ['Gemini'],
			'Minimax' => ['Minimax'],
			'OpenAI'  => ['OpenAI'],
		];
	}

	/**
	 * The Image Model options offered for a service are the models the service uses, in the same order: the first one is
	 * the model a saved model the service no longer knows falls back to.
	 */
	#[DataProvider('imageServices')]
	public function testImageModelOptionsMatchTheService(string $serviceName): void
	{
		$service = (new ImageServiceFactory())->get($serviceName, new AIImageConfig([]));

		$this->assertSame(array_keys($service->getModels()), array_keys($this->imageModelOptions($serviceName)));
	}

	/**
	 * Google shut down every Imagen model (gh-46); its replacement, Gemini, is the default image service.
	 */
	public function testImagenIsNoLongerOffered(): void
	{
		$this->assertArrayNotHasKey('Imagen', $this->fieldOptions('image_service'));
		$this->assertSame([], $this->imageModelOptions('Imagen'));
		$this->assertSame('Gemini', (string) $this->field('image_service')['default']);
	}

	/**
	 * Returns the Image Model options shown for an image service, as value => label language key.
	 *
	 * @param   string  $serviceName  The image service, as saved in image_service.
	 *
	 * @return  array<string, string>
	 */
	private function imageModelOptions(string $serviceName): array
	{
		$options = [];

		foreach ($this->field('image_model')->option as $option)
		{
			if ((string) $option['showon'] === 'image_service:' . $serviceName)
			{
				$options[(string) $option['value']] = trim((string) $option);
			}
		}

		return $options;
	}

	/**
	 * Returns a list field's options from the manifest, as value => label language key.
	 *
	 * @param   string  $fieldName  The field's name attribute.
	 *
	 * @return  array<string, string>
	 */
	private function fieldOptions(string $fieldName): array
	{
		$options = [];

		foreach ($this->field($fieldName)->option as $option)
		{
			$options[(string) $option['value']] = trim((string) $option);
		}

		return $options;
	}

	/**
	 * Returns the one plugin option field with this name from the manifest.
	 *
	 * @param   string  $fieldName  The field's name attribute.
	 *
	 * @return  SimpleXMLElement
	 */
	private function field(string $fieldName): SimpleXMLElement
	{
		$xml    = new SimpleXMLElement(file_get_contents(__DIR__ . '/../../../plugins/system/aitiny/aitiny.xml'));
		$fields = $xml->xpath(sprintf('//config//field[@name="%s"]', $fieldName));

		$this->assertCount(1, $fields, sprintf('Expected exactly one %s field in aitiny.xml', $fieldName));

		return $fields[0];
	}
}
