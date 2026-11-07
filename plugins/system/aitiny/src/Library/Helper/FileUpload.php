<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Attachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Exception\FilesystemException;
use Joomla\Filesystem\File;

\defined('_JEXEC') || die;

/**
 * Helper class that implements the secure attachment upload lifecycle.
 *
 * @since 3.0.0
 */
abstract class FileUpload
{
    /**
     * Hard ceiling applied to every upload limit (32 MiB).
     *
     * @since 3.0.0
     */
    private const ABSOLUTE_MAX_BYTES = 32 * 1024 * 1024;

    /**
     * Maximum number of files accepted in a single upload batch.
     *
     * @since 3.0.0
     */
    public const MAX_FILE_COUNT = 10;

    /**
     * Headroom kept below post_max_size for the prompt, context and multipart overhead (1 MiB).
     *
     * A request larger than post_max_size is discarded by PHP in its entirety, which would make the
     * anti-CSRF check fail instead of reporting an oversized attachment.
     *
     * @since 3.0.0
     */
    private const POST_OVERHEAD_BYTES = 1024 * 1024;

    /**
     * The attachments may use at most this fraction (1/n) of PHP's memory_limit.
     *
     * Measured peak memory is about 4x the raw file size: the base64 data URI (4/3), a per-provider copy of
     * the base64 payload (4/3), and the JSON-encoded request body (4/3 or more). The rest is left for Joomla.
     *
     * @since 3.0.0
     */
    private const MEMORY_LIMIT_DIVISOR = 6;

    /**
     * Chunk size for streaming base64 encoding. Must be a multiple of 3 so chunks encode without padding.
     *
     * @since 3.0.0
     */
    private const ENCODE_CHUNK_BYTES = 3 * 1024 * 1024;

    /**
     * Mapping of supported MIME types to safe file extensions.
     *
     * @since 3.0.0
     */
    private static array $mimeToExtension = [
        'image/png'         => 'png',
        'image/jpeg'        => 'jpg',
        'image/jpg'         => 'jpg',
        'image/gif'         => 'gif',
        'image/webp'        => 'webp',
        'image/heic'        => 'heic',
        'image/heif'        => 'heif',
        'image/bmp'         => 'bmp',
        'application/pdf'   => 'pdf',
        'text/plain'        => 'txt',
        'text/html'         => 'html',
        'application/json'  => 'json',
        'audio/mpeg'        => 'mp3',
        'audio/wav'         => 'wav',
        'audio/ogg'         => 'ogg',
        'video/mp4'         => 'mp4',
    ];

    /**
     * Resolve the effective maximum upload size in bytes.
     *
     * Parses the PHP `post_max_size`, `upload_max_filesize` and `memory_limit` ini settings, treating
     * non-positive values as unlimited. The result is the smallest of:
     * - 32 MiB;
     * - `upload_max_filesize`;
     * - `post_max_size` minus 1 MiB of headroom for the rest of the request;
     * - one sixth of `memory_limit`, since embedding and sending the files needs about 4x their size.
     *
     * @return  int
     * @since   3.0.0
     */
    public static function resolveMaxUploadBytes(): int
    {
        $postMaxSize       = self::parseIniBytes((string) \ini_get('post_max_size'));
        $uploadMaxFilesize = self::parseIniBytes((string) \ini_get('upload_max_filesize'));
        $memoryLimit       = self::parseIniBytes((string) \ini_get('memory_limit'));

        $postMaxSize = $postMaxSize <= 0
            ? PHP_INT_MAX
            : max(0, $postMaxSize - self::POST_OVERHEAD_BYTES);

        if ($uploadMaxFilesize <= 0)
        {
            $uploadMaxFilesize = PHP_INT_MAX;
        }

        $memoryLimit = $memoryLimit <= 0
            ? PHP_INT_MAX
            : intdiv($memoryLimit, self::MEMORY_LIMIT_DIVISOR);

        return (int) min($postMaxSize, $uploadMaxFilesize, $memoryLimit, self::ABSOLUTE_MAX_BYTES);
    }

    /**
     * Resolve the maximum combined size in bytes of the files embedded into a single AI request.
     *
     * Unlike resolveMaxUploadBytes(), this ignores the PHP upload limits: it applies to files already on the server,
     * such as those named by third-party extensions. The memory limit still applies, as does the 32 MiB ceiling.
     *
     * @return  int
     * @since   3.0.0
     */
    public static function resolveMaxEmbedBytes(): int
    {
        $memoryLimit = self::parseIniBytes((string) \ini_get('memory_limit'));

        $memoryLimit = $memoryLimit <= 0
            ? PHP_INT_MAX
            : intdiv($memoryLimit, self::MEMORY_LIMIT_DIVISOR);

        return (int) min($memoryLimit, self::ABSOLUTE_MAX_BYTES);
    }

    /**
     * Detect the MIME type of a local file from its contents.
     *
     * @param   string  $path  Absolute path to the file.
     *
     * @return  string|null  The lower-cased MIME type; NULL if it cannot be detected.
     * @since   3.0.0
     */
    public static function detectFileMimeType(string $path): ?string
    {
        if (!\is_file($path) || !\is_readable($path))
        {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return \is_string($mime) && $mime !== '' ? \strtolower($mime) : null;
    }

    /**
     * Validate a file which is already on the server, and return an Attachment for it.
     *
     * This is the counterpart of handleUploadedFiles() for files nobody uploaded, such as those named by third-party
     * extensions. Nothing is moved or copied: the returned Attachment points to the file itself. NEVER pass it to
     * cleanupTempFiles(), which would delete the file.
     *
     * @param   string         $path                Path to the file.
     * @param   array          $supportedMimeTypes  Non-empty list of allowed MIME types.
     * @param   int            $maxBytes            Maximum file size in bytes.
     * @param   callable|null  $isSafeFile          Safety check for a $_FILES-style entry; defaults to
     *                                              InputFilter::isSafeFile().
     *
     * @return  Attachment
     * @throws  \RuntimeException  When the file is unreadable, unsafe, too big, or of an unsupported type.
     * @since   3.0.0
     */
    public static function attachmentFromLocalFile(
        string $path, array $supportedMimeTypes, int $maxBytes, ?callable $isSafeFile = null
    ): Attachment
    {
        $name     = \basename($path);
        $realPath = \realpath($path);

        if ($realPath === false || !\is_file($realPath) || !\is_readable($realPath))
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $name));
        }

        $size = \filesize($realPath);

        if ($size === false)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $name));
        }

        if ($size > $maxBytes)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE', $name, self::formatBytes(max(0, $maxBytes))));
        }

        $mime = self::detectFileMimeType($realPath);

        if ($mime === null)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $name));
        }

        $supportedMimeTypes = array_map('strtolower', $supportedMimeTypes);

        if (!\in_array($mime, $supportedMimeTypes, true))
        {
            throw new \RuntimeException(Text::sprintf(
                'PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME',
                $name,
                $mime,
                \implode(', ', $supportedMimeTypes)
            ));
        }

        $isSafeFile ??= static fn(array $file): bool => InputFilter::isSafeFile($file);
        $fileEntry  = [
            'name'     => $name,
            'type'     => $mime,
            'tmp_name' => $realPath,
            'error'    => UPLOAD_ERR_OK,
            'size'     => $size,
        ];

        if (!$isSafeFile($fileEntry))
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UNSAFE', $name));
        }

        return new Attachment($realPath, $name, $mime, (int) $size);
    }

    /**
     * Handle a batch of uploaded files and return validated Attachment objects.
     *
     * @param   array    $files               Standard $_FILES-style array or a flat list of file entries.
     * @param   array    $supportedMimeTypes  Non-empty list of allowed MIME types.
     * @param   int|null $maxBytes            Optional size limit; defaults to resolveMaxUploadBytes().
     *
     * @return  Attachment[]
     * @throws  \RuntimeException  When the supported MIME list is empty, or a file is malformed, unsafe, oversized, or of the wrong type.
     * @since   3.0.0
     */
    public static function handleUploadedFiles(array $files, array $supportedMimeTypes, ?int $maxBytes = null): array
    {
        if (empty($supportedMimeTypes))
        {
            throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'));
        }

        $supportedMimeTypes = array_map('strtolower', $supportedMimeTypes);

        if ($maxBytes === null)
        {
            $maxBytes = self::resolveMaxUploadBytes();
        }

        if ($maxBytes < 0)
        {
            $maxBytes = self::ABSOLUTE_MAX_BYTES;
        }

        $normalizedFiles = self::normalizeFilesArray($files);
        $actualFiles     = [];

        foreach ($normalizedFiles as $file)
        {
            $originalName = \is_array($file) && isset($file['name']) && \is_string($file['name'])
                ? $file['name']
                : '';

            if (!\is_array($file) || !isset($file['tmp_name'], $file['name'], $file['error']))
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName));
            }

            if (!\is_string($file['name']) || !\is_string($file['tmp_name']) || !\is_numeric($file['error']))
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName));
            }

            $error = (int) $file['error'];

            if ($error === UPLOAD_ERR_NO_FILE)
            {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName));
            }

            $actualFiles[] = $file;
        }

        if (\count($actualFiles) > self::MAX_FILE_COUNT)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_COUNT', self::MAX_FILE_COUNT));
        }

        $preflightedFiles = [];
        $combinedSize     = 0;

        foreach ($actualFiles as $file)
        {
            $originalName = $file['name'];
            $tmpName      = $file['tmp_name'];

            if ($tmpName === '' || !\is_file($tmpName) || !\is_readable($tmpName))
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $originalName));
            }

            $realPath = \realpath($tmpName);

            if ($realPath === false)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $originalName));
            }

            $actualSize = \filesize($realPath);

            if ($actualSize === false)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $originalName));
            }

            if ($actualSize > $maxBytes)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE', $originalName, self::formatBytes($maxBytes)));
            }

            $combinedSize += $actualSize;

            if ($combinedSize > $maxBytes)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_TOTAL_SIZE', self::formatBytes($maxBytes)));
            }

            $preflightedFiles[] = [
                'file'         => $file,
                'realPath'     => $realPath,
                'actualSize'   => $actualSize,
                'originalName' => $originalName,
            ];
        }

        $attachments = [];
        $movedPaths  = [];

        try
        {
            foreach ($preflightedFiles as $file)
            {
                $attachment   = self::processSingleFile($file, $supportedMimeTypes);
                $movedPaths[]  = $attachment->getPath();
                $attachments[] = $attachment;
            }
        }
        catch (\Throwable $e)
        {
            foreach ($movedPaths as $path)
            {
                if (\is_file($path))
                {
                    @\unlink($path);
                }
            }

            throw $e;
        }

        return $attachments;
    }

    /**
     * Convert Attachment objects into EmbeddedAttachment data-URI objects.
     *
     * @param   Attachment[]  $attachments  Attachment objects to embed.
     *
     * @return  EmbeddedAttachment[]
     * @throws  \InvalidArgumentException When a non-Attachment item is supplied.
     * @throws  \RuntimeException         When a file cannot be read.
     * @since   3.0.0
     */
    public static function embedFilesAsDataUris(array $attachments): array
    {
        $embedded = [];

        foreach ($attachments as $attachment)
        {
            if (!$attachment instanceof Attachment)
            {
                throw new \InvalidArgumentException('All items must be Attachment instances.');
            }

            $path = $attachment->getPath();

            if (!\is_file($path) || !\is_readable($path))
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $attachment->getOriginalName()));
            }

            $dataUri = self::fileToDataUri($path, $attachment->getMimeType());

            if ($dataUri === null)
            {
                throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $attachment->getOriginalName()));
            }

            $embedded[] = new EmbeddedAttachment(
                $attachment->getOriginalName(),
                $attachment->getMimeType(),
                $dataUri
            );

            // Drop our reference; the EmbeddedAttachment now holds the only copy of the data URI.
            unset($dataUri);
        }

        return $embedded;
    }

    /**
     * Remove the temporary files represented by the supplied Attachment objects.
     *
     * The operation is idempotent: missing files are silently ignored.
     *
     * @param   Attachment[]  $attachments  Attachment objects whose files should be removed.
     *
     * @return  void
     * @since   3.0.0
     */
    public static function cleanupTempFiles(array $attachments): void
    {
        foreach ($attachments as $attachment)
        {
            if (!$attachment instanceof Attachment)
            {
                continue;
            }

            $path = $attachment->getPath();

            if (\is_file($path))
            {
                @\unlink($path);
            }
        }
    }

    /**
     * Normalise various file-input shapes into a flat list of file entries.
     *
     * @param   array  $files  Raw file input.
     *
     * @return  array
     * @since   3.0.0
     */
    private static function normalizeFilesArray(array $files): array
    {
        $result = [];

        if (empty($files))
        {
            return $result;
        }

        $entryKeys = ['name', 'type', 'tmp_name', 'error', 'size'];

        if (\array_intersect($entryKeys, \array_keys($files)) !== [])
        {
            // Standard $_FILES nested structure for a single input name.
            if (isset($files['tmp_name']) && \is_array($files['tmp_name']))
            {
                foreach (\array_keys($files['tmp_name']) as $key)
                {
                    $result[] = [
                        'name'     => $files['name'][$key] ?? null,
                        'type'     => $files['type'][$key] ?? '',
                        'tmp_name' => $files['tmp_name'][$key],
                        'error'    => $files['error'][$key] ?? null,
                        'size'     => $files['size'][$key] ?? 0,
                    ];
                }

                return $result;
            }

            // Single file entry, including malformed entries rejected during preflight.
            return [$files];
        }

        // Flat list of file entries, including malformed entries rejected during preflight.
        foreach ($files as $file)
        {
            $result[] = $file;
        }

        return $result;
    }

    /**
     * Validate and move a single preflighted uploaded file.
     *
     * @param   array  $preflighted        Preflighted file, source path, actual size and original name.
     * @param   array  $supportedMimeTypes Lower-cased supported MIME types.
     *
     * @return  Attachment
     * @throws  \RuntimeException  When validation or moving fails.
     * @since   3.0.0
     */
    private static function processSingleFile(array $preflighted, array $supportedMimeTypes): Attachment
    {
        $file         = $preflighted['file'];
        $realPath     = $preflighted['realPath'];
        $actualSize   = $preflighted['actualSize'];
        $originalName = $preflighted['originalName'];

        // Only files PHP itself received in this request are acceptable.
        if (!\is_uploaded_file($realPath))
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UNSAFE', $originalName));
        }

        if (!InputFilter::isSafeFile($file))
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UNSAFE', $originalName));
        }

        $detectedMime = self::detectMimeType($realPath, $originalName);

        if (!\in_array(\strtolower($detectedMime), $supportedMimeTypes, true))
        {
            throw new \RuntimeException(Text::sprintf(
                'PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME',
                $originalName,
                $detectedMime,
                \implode(', ', $supportedMimeTypes)
            ));
        }

        $tmpPath = Factory::getApplication()->get('tmp_path');

        if (!\is_string($tmpPath) || $tmpPath === '' || !\is_dir($tmpPath))
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName));
        }

        $extension   = self::$mimeToExtension[\strtolower($detectedMime)] ?? 'tmp';
        $destination = \rtrim($tmpPath, '/\\') . \DIRECTORY_SEPARATOR . self::randomName($originalName) . '.' . $extension;

        try
        {
            // The framework's File::upload() throws on failure; older versions may still return false.
            $moved = File::upload($realPath, $destination);
        }
        catch (FilesystemException $e)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName), 0, $e);
        }

        if ($moved === false)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName));
        }

        return new Attachment($destination, $originalName, $detectedMime, (int) $actualSize);
    }

    /**
     * Read a file into a base64 data URI without ever holding its raw contents in memory in full.
     *
     * The file is read and encoded in chunks of whole 3-byte groups, so the concatenated chunks are
     * identical to encoding the whole file at once.
     *
     * @param   string  $path      Absolute path to the file.
     * @param   string  $mimeType  MIME type to declare in the data URI.
     *
     * @return  string|null  The data URI; NULL if the file cannot be read.
     * @since   3.0.0
     */
    private static function fileToDataUri(string $path, string $mimeType): ?string
    {
        $fp = @\fopen($path, 'rb');

        if ($fp === false)
        {
            return null;
        }

        $dataUri = 'data:' . $mimeType . ';base64,';
        $carry   = '';

        try
        {
            while (!\feof($fp))
            {
                $chunk = \fread($fp, self::ENCODE_CHUNK_BYTES);

                if ($chunk === false)
                {
                    return null;
                }

                // Only encode whole 3-byte groups; carry any remainder over to the next read.
                $chunk  = $carry . $chunk;
                $usable = \strlen($chunk) - (\strlen($chunk) % 3);
                $carry  = (string) \substr($chunk, $usable);

                $dataUri .= \base64_encode(\substr($chunk, 0, $usable));

                unset($chunk);
            }

            $dataUri .= \base64_encode($carry);
        }
        finally
        {
            \fclose($fp);
        }

        return $dataUri;
    }

    /**
     * Detect the MIME type of a file from its contents.
     *
     * @param   string  $path          Absolute path to the file.
     * @param   string  $originalName  Original filename supplied by the client.
     *
     * @return  string
     * @throws  \RuntimeException  When MIME detection fails.
     * @since   3.0.0
     */
    private static function detectMimeType(string $path, string $originalName): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($path);

        if ($mime === false)
        {
            throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ', $originalName));
        }

        return $mime;
    }

    /**
     * Parse a PHP ini shorthand byte value.
     *
     * @param   string  $value  Ini value such as "8M", "2g", or "0".
     *
     * @return  int
     * @since   3.0.0
     */
    private static function parseIniBytes(string $value): int
    {
        $value = \trim($value);

        if ($value === '')
        {
            return 0;
        }

        if (!\preg_match('/^(-?\d+(?:\.\d+)?)\s*([kmgt]?)\s*$/i', $value, $matches))
        {
            return 0;
        }

        $number = (float) $matches[1];
        $unit   = \strtolower($matches[2]);

        $multipliers = [
            ''  => 1,
            'k' => 1024,
            'm' => 1024 * 1024,
            'g' => 1024 * 1024 * 1024,
            't' => 1024 * 1024 * 1024 * 1024,
        ];

        $bytes = $number * ($multipliers[$unit] ?? 1);

        if ($bytes > PHP_INT_MAX)
        {
            return PHP_INT_MAX;
        }

        if ($bytes <= 0)
        {
            return 0;
        }

        return (int) \round($bytes);
    }

    /**
     * Format a byte count as a human-readable string.
     *
     * @param   int  $bytes  Number of bytes.
     *
     * @return  string
     * @since   3.0.0
     */
    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit  = 0;
        $size  = (float) $bytes;

        while ($size >= 1024 && $unit < count($units) - 1)
        {
            $size /= 1024;
            $unit++;
        }

        if ($unit === 0)
        {
            return sprintf('%d %s', $bytes, $units[$unit]);
        }

        return sprintf('%.1f %s', $size, $units[$unit]);
    }

    /**
     * Generate a cryptographically random filename component.
     *
     * @param   string  $originalName  Original filename supplied by the client.
     *
     * @return  string
     * @throws  \RuntimeException  When secure randomness is unavailable.
     * @since   3.0.0
     */
    private static function randomName(string $originalName): string
    {
        try
        {
            return \bin2hex(\random_bytes(16));
        }
        catch (\Throwable $e)
        {
            throw new \RuntimeException(
                Text::sprintf('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD', $originalName),
                0,
                $e
            );
        }
    }
}
