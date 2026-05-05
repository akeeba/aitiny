<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\AbstractMessage;

/**
 * A document message to send to the Anthropic AI API.
 *
 * Handles inline document content blocks (e.g. PDFs) using Anthropic's base64 source format.
 *
 * @since 2.1.0
 * @link  https://docs.anthropic.com/en/api/messages-examples
 */
class DocumentMessage extends AbstractMessage
{
	/**
	 * Constructor method.
	 *
	 * @param   string  $dataUri  The data URI of the document (e.g. data:application/pdf;base64,JVBERi0…).
	 *
	 * @return  void
	 * @since   2.1.0
	 */
	private function __construct(private string $dataUri)
	{
		$this->setType('document');
	}

	/**
	 * Create an instance from a data URI string.
	 *
	 * @param   string  $dataUri  The data URI of the document (must start with 'data:' and contain ';base64,').
	 *
	 * @return  static
	 * @throws  \InvalidArgumentException  If the data URI format is invalid.
	 * @since   2.1.0
	 */
	public static function fromDataUri(string $dataUri): static
	{
		if (!str_starts_with($dataUri, 'data:') || !str_contains($dataUri, ';base64,'))
		{
			throw new \InvalidArgumentException('Invalid data URI format for DocumentMessage.');
		}

		return new static($dataUri);
	}

	/**
	 * @inheritDoc
	 * @since   2.1.0
	 */
	protected function getPayloadKey(): string
	{
		return 'source';
	}

	/**
	 * @inheritDoc
	 * @since   2.1.0
	 */
	protected function getPayloadData(): string|array
	{
		// data:application/pdf;base64,JVBERi0… => application/pdf;base64,JVBERi0…
		$data = substr($this->dataUri, 5);
		[$mime, $data] = explode(';', $data, 2);
		[$encoding, $data] = explode(',', $data, 2);

		return [
			'type'       => $encoding,
			'media_type' => $mime,
			'data'       => $data,
		];
	}
}
