<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\Component\Media\Administrator\Adapter;

/**
 * Unit-test stand-in for com_media's filesystem adapter interface: only the methods the Library code calls.
 */
interface AdapterInterface
{
	public function getFile(string $path = '/'): \stdClass;

	public function getResource(string $path);

	public function getUrl(string $path): string;

	public function getAdapterName(): string;
}
