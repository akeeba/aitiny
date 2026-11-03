<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes;

\defined('_JEXEC') || die;

/**
 * Immutable value object describing a base64-encoded data-URI attachment.
 *
 * @since   2.2.0
 */
class EmbeddedAttachment
{
    /**
     * Constructor method.
     *
     * @param   string  $originalName  Original filename supplied by the client.
     * @param   string  $mimeType      MIME type of the embedded data.
     * @param   string  $dataUri       Base64-encoded data URI.
     *
     * @since   2.2.0
     */
    public function __construct(
        private string $originalName,
        private string $mimeType,
        private string $dataUri
    ) {
        if (empty($this->originalName))
        {
            throw new \InvalidArgumentException('EmbeddedAttachment original name cannot be empty.');
        }

        if (empty($this->mimeType))
        {
            throw new \InvalidArgumentException('EmbeddedAttachment MIME type cannot be empty.');
        }

        if (empty($this->dataUri))
        {
            throw new \InvalidArgumentException('EmbeddedAttachment data URI cannot be empty.');
        }
    }

    /**
     * Returns the original filename supplied by the client.
     *
     * @return  string
     * @since   2.2.0
     */
    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    /**
     * Returns the MIME type of the embedded data.
     *
     * @return  string
     * @since   2.2.0
     */
    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    /**
     * Returns the base64-encoded data URI.
     *
     * @return  string
     * @since   2.2.0
     */
    public function getDataUri(): string
    {
        return $this->dataUri;
    }
}
