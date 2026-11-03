<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes;

\defined('_JEXEC') || die;

/**
 * Immutable value object describing an uploaded file attachment.
 *
 * @since   3.0.0
 */
class Attachment
{
    /**
     * Constructor method.
     *
     * @param   string  $path          Absolute path to the moved attachment file.
     * @param   string  $originalName  Original filename supplied by the client.
     * @param   string  $mimeType      Content-detected MIME type of the file.
     * @param   int     $size          Size of the file in bytes.
     *
     * @since   3.0.0
     */
    public function __construct(
        private string $path,
        private string $originalName,
        private string $mimeType,
        private int $size
    ) {
        if (empty($this->path))
        {
            throw new \InvalidArgumentException('Attachment path cannot be empty.');
        }

        if (empty($this->mimeType))
        {
            throw new \InvalidArgumentException('Attachment MIME type cannot be empty.');
        }

        if ($this->size < 0)
        {
            throw new \InvalidArgumentException('Attachment size cannot be negative.');
        }
    }

    /**
     * Returns the absolute path to the attachment file.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Returns the original filename supplied by the client.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    /**
     * Returns the content-detected MIME type of the attachment.
     *
     * @return  string
     * @since   3.0.0
     */
    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    /**
     * Returns the size of the attachment in bytes.
     *
     * @return  int
     * @since   3.0.0
     */
    public function getSize(): int
    {
        return $this->size;
    }
}
