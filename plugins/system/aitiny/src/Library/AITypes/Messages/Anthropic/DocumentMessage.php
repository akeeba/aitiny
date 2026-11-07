<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\AbstractMessage;

\defined('_JEXEC') || die;

/**
 * A PDF document message to send to the Anthropic AI API.
 *
 * @since  2.2.0
 * @link   https://docs.anthropic.com/en/api/messages-examples
 */
class DocumentMessage extends AbstractMessage
{
	/**
	 * Constructor method.
	 *
	 * @param   string  $dataUri  The base64-encoded PDF data URI.
	 *
	 * @since   2.2.0
	 */
	public function __construct(protected string $dataUri)
	{
		$this->setType('document');
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function getPayloadKey(): string
	{
		return 'source';
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function getPayloadData(): string|array
	{
		// A PDF given by URL, which Anthropic fetches itself.
		if (preg_match('#^https?://#i', $this->dataUri))
		{
			return [
				'type' => 'url',
				'url'  => $this->dataUri,
			];
		}

		// data:application/pdf;base64,PAYLOAD. Only the payload is copied, once: it can be tens of MiB.
		$commaPos = strpos($this->dataUri, ',');

		if ($commaPos === false || !str_starts_with($this->dataUri, 'data:'))
		{
			throw new \InvalidArgumentException('Invalid PDF data URI.');
		}

		$header   = substr($this->dataUri, 5, $commaPos - 5);
		$encoding = explode(';', $header, 2)[1] ?? 'base64';

		return [
			'type'       => $encoding,
			'media_type' => 'application/pdf',
			'data'       => substr($this->dataUri, $commaPos + 1),
		];
	}
}
