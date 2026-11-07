<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Attachment;
use Akeeba\Plugin\System\AITiny\Library\Helper\FileUpload;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\KnownBug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileUploadTest extends TestCase
{
	use KnownBug;

	private const MIB = 1024 * 1024;

	/** @var string[] */
	private array $tempFiles = [];

	protected function tearDown(): void
	{
		foreach ($this->tempFiles as $file)
		{
			@unlink($file);
		}
	}

	private function tempFile(int $bytes): string
	{
		$path = tempnam(sys_get_temp_dir(), 'aitiny_unit_');
		file_put_contents($path, random_bytes(max(1, $bytes)));

		return $this->tempFiles[] = $path;
	}

	private static function upload(string $tmpName, string $name = 'file.png', int $error = UPLOAD_ERR_OK): array
	{
		return ['name' => $name, 'type' => 'image/png', 'tmp_name' => $tmpName, 'error' => $error, 'size' => 0];
	}

	public static function iniValues(): array
	{
		return [
			'plain'    => ['2048', 2048],
			'kilo'     => ['8K', 8 * 1024],
			'mega'     => ['16m', 16 * self::MIB],
			'giga'     => ['1G', 1024 * self::MIB],
			'zero'     => ['0', 0],
			'minus 1'  => ['-1', 0],
			'garbage'  => ['lots', 0],
			'empty'    => ['', 0],
		];
	}

	#[DataProvider('iniValues')]
	public function testParseIniBytes(string $value, int $expected): void
	{
		$this->assertSame($expected, self::privateStatic(FileUpload::class, 'parseIniBytes')($value));
	}

	public function testResolveMaxUploadBytesNeverExceeds32MiB(): void
	{
		$max = FileUpload::resolveMaxUploadBytes();

		$this->assertGreaterThan(0, $max);
		$this->assertLessThanOrEqual(32 * self::MIB, $max);
	}

	public function testNormalizeNestedFilesArray(): void
	{
		$nested = [
			'name'     => ['a.png', 'b.pdf'],
			'type'     => ['image/png', 'application/pdf'],
			'tmp_name' => ['/tmp/a', '/tmp/b'],
			'error'    => [0, 4],
			'size'     => [10, 20],
		];

		$normalized = self::privateStatic(FileUpload::class, 'normalizeFilesArray')($nested);

		$this->assertCount(2, $normalized);
		$this->assertSame('b.pdf', $normalized[1]['name']);
		$this->assertSame(4, $normalized[1]['error']);
	}

	public function testFileToDataUriMatchesOneShotEncoding(): void
	{
		$path = $this->tempFile(3 * self::MIB + 17);

		$this->assertSame(
			'data:image/png;base64,' . base64_encode(file_get_contents($path)),
			self::privateStatic(FileUpload::class, 'fileToDataUri')($path, 'image/png')
		);
	}

	public function testNoSupportedMimeTypesRefuses(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED');

		FileUpload::handleUploadedFiles([self::upload($this->tempFile(10))], []);
	}

	public function testEmptyRowsAreIgnored(): void
	{
		$this->assertSame([], FileUpload::handleUploadedFiles([self::upload('', '', UPLOAD_ERR_NO_FILE)], ['image/png']));
	}

	public function testUploadErrorIsReported(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD:big.png');

		FileUpload::handleUploadedFiles([self::upload('', 'big.png', UPLOAD_ERR_INI_SIZE)], ['image/png']);
	}

	public function testMoreThanTenFilesRefused(): void
	{
		$files = array_map(fn() => self::upload($this->tempFile(10)), range(1, 11));

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_COUNT:10');

		FileUpload::handleUploadedFiles($files, ['image/png']);
	}

	public function testOversizeFileRefused(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE:big.png');

		FileUpload::handleUploadedFiles([self::upload($this->tempFile(2048), 'big.png')], ['image/png'], 1024);
	}

	public function testOversizeTotalRefused(): void
	{
		$files = [self::upload($this->tempFile(700)), self::upload($this->tempFile(700))];

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_TOTAL_SIZE');

		FileUpload::handleUploadedFiles($files, ['image/png'], 1024);
	}

	public function testEmbedAndCleanup(): void
	{
		$path       = $this->tempFile(100);
		$attachment = new Attachment($path, 'photo.png', 'image/png', 100);

		$embedded = FileUpload::embedFilesAsDataUris([$attachment]);

		$this->assertSame('photo.png', $embedded[0]->getOriginalName());
		$this->assertStringStartsWith('data:image/png;base64,', $embedded[0]->getDataUri());

		FileUpload::cleanupTempFiles([$attachment]);

		$this->assertFileDoesNotExist($path);
	}

	public function testResolveMaxEmbedBytesNeverExceeds32MiB(): void
	{
		$max = FileUpload::resolveMaxEmbedBytes();

		$this->assertGreaterThan(0, $max);
		$this->assertLessThanOrEqual(32 * self::MIB, $max);
		$this->assertGreaterThanOrEqual(FileUpload::resolveMaxUploadBytes(), $max);
	}

	private function pngFile(): string
	{
		$path = $this->tempFile(1);
		file_put_contents(
			$path,
			base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=')
		);

		return $path;
	}

	public function testAttachmentFromLocalFileLeavesTheFileInPlace(): void
	{
		$path       = $this->pngFile();
		$attachment = FileUpload::attachmentFromLocalFile($path, ['image/png'], self::MIB, fn() => true);

		$this->assertSame(realpath($path), $attachment->getPath());
		$this->assertSame('image/png', $attachment->getMimeType());
		$this->assertSame(basename($path), $attachment->getOriginalName());

		FileUpload::embedFilesAsDataUris([$attachment]);

		$this->assertFileExists($path);
	}

	public function testAttachmentFromLocalFileChecksTheType(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME');

		FileUpload::attachmentFromLocalFile($this->pngFile(), ['application/pdf'], self::MIB, fn() => true);
	}

	public function testAttachmentFromLocalFileChecksTheSize(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE');

		FileUpload::attachmentFromLocalFile($this->pngFile(), ['image/png'], 10, fn() => true);
	}

	public function testAttachmentFromLocalFileChecksSafety(): void
	{
		$seen = null;

		try
		{
			FileUpload::attachmentFromLocalFile($this->pngFile(), ['image/png'], self::MIB, function (array $file) use (&$seen) {
				$seen = $file;

				return false;
			});

			$this->fail('An unsafe file must be refused');
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringStartsWith('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UNSAFE', $e->getMessage());
		}

		$this->assertSame(['name', 'type', 'tmp_name', 'error', 'size'], array_keys($seen));
	}

	public function testAttachmentFromLocalFileRefusesMissingFiles(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ');

		FileUpload::attachmentFromLocalFile('/nonexistent/file.png', ['image/png'], self::MIB, fn() => true);
	}
}
