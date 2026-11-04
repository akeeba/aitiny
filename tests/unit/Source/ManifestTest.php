<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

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
	 * Returns a list field's options from the manifest, as value => label language key.
	 *
	 * @param   string  $fieldName  The field's name attribute.
	 *
	 * @return  array<string, string>
	 */
	private function fieldOptions(string $fieldName): array
	{
		$xml    = new SimpleXMLElement(file_get_contents(__DIR__ . '/../../../plugins/system/aitiny/aitiny.xml'));
		$fields = $xml->xpath(sprintf('//config//field[@name="%s"]', $fieldName));

		$this->assertCount(1, $fields, sprintf('Expected exactly one %s field in aitiny.xml', $fieldName));

		$options = [];

		foreach ($fields[0]->option as $option)
		{
			$options[(string) $option['value']] = trim((string) $option);
		}

		return $options;
	}
}
