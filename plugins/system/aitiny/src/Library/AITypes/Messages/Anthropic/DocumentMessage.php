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
 * @since  3.0.0
 * @link   https://docs.anthropic.com/en/api/messages-examples
 */
class DocumentMessage extends AbstractMessage
{
	/**
	 * Constructor method.
	 *
	 * @param   string  $dataUri  The base64-encoded PDF data URI.
	 *
	 * @since   3.0.0
	 */
	public function __construct(protected string $dataUri)
	{
		$this->setType('document');
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function getPayloadKey(): string
	{
		return 'source';
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function getPayloadData(): string|array
	{
		// data:application/pdf;base64,PAYLOAD => application/pdf;base64,PAYLOAD
		$headerAndData = substr($this->dataUri, 5);

		[$mime, $remainder] = explode(';', $headerAndData, 2);
		[$encoding, $data] = explode(',', $remainder, 2);

		return [
			'type'       => $encoding,
			'media_type' => 'application/pdf',
			'data'       => $data,
		];
	}
}
