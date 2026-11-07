<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes;

\defined('_JEXEC') || die;

/**
 * Immutable value object describing an attachment given by URL, which the AI service fetches itself.
 *
 * @since   3.0.0
 */
class RemoteAttachment
{
    /**
     * Constructor method.
     *
     * @param   string  $url       The http(s) URL of the file.
     * @param   string  $name      A display name for the file.
     * @param   string  $mimeType  The MIME type of the file, as guessed from its URL.
     *
     * @since   3.0.0
     */
    public function __construct(
        private string $url,
        private string $name,
        private string $mimeType
    ) {
        if (!preg_match('#^https?://#i', $this->url))
        {
            throw new \InvalidArgumentException('RemoteAttachment URL must be an http or https URL.');
        }

        if (empty($this->mimeType))
        {
            throw new \InvalidArgumentException('RemoteAttachment MIME type cannot be empty.');
        }
    }

    /**
     * Get the URL of the file.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * Get the display name of the file.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the MIME type of the file.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getMimeType(): string
    {
        return $this->mimeType;
    }
}
