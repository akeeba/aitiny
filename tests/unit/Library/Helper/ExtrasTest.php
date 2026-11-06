<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\Helper\Extras;
use Akeeba\Plugin\System\AITiny\Library\Helper\ExtrasSigner;
use PHPUnit\Framework\TestCase;

final class ExtrasTest extends TestCase
{
	/** A 1×1 transparent PNG. */
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

	private const MIB = 1048576;

	private string $root;

	private ExtrasSigner $signer;

	protected function setUp(): void
	{
		$this->root = sys_get_temp_dir() . '/aitiny_extras_' . bin2hex(random_bytes(4));
		mkdir($this->root . '/images', 0777, true);
		file_put_contents($this->root . '/images/pixel.png', base64_decode(self::PNG));
		file_put_contents($this->root . '/notes.md', "# Notes\n\nΚαλημέρα, world.\n");
		file_put_contents($this->root . '/latin1.txt', "Caf\xE9 au lait\n");
		file_put_contents($this->root . '/archive.zip', "PK\x03\x04" . str_repeat("\0", 60));
		file_put_contents($this->root . '/config.php', "<?php\nclass JConfig { public \$password = 'hunter2'; }\n");

		$this->root   = realpath($this->root);
		$this->signer = new ExtrasSigner('unit-test-secret', 42);
	}

	protected function tearDown(): void
	{
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $file)
		{
			$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
		}

		rmdir($this->root);
	}

	private function token(string $relativePath): string
	{
		return $this->signer->sign(ExtrasSigner::TYPE_FILE, $this->root . '/' . $relativePath);
	}

	private function build(array $extras, array $mimeTypes = self::IMAGE_TYPES, array $urlMimeTypes = [],
		int $maxBytes = self::MIB, int $maxFiles = 10, ?callable $isSafeFile = null): array
	{
		return Extras::buildPrompt(
			$extras, $this->signer, $mimeTypes, $urlMimeTypes, $maxBytes, $maxFiles, $isSafeFile ?? fn() => true
		);
	}

	// region normalise()

	public function testNormaliseDropsNumericKeys(): void
	{
		$normalised = Extras::normalise([
			0             => ['title' => 'Numeric', 'content' => 'dropped'],
			'com_example' => ['title' => 'Kept', 'content' => 'yes'],
		]);

		$this->assertSame(['com_example'], array_keys($normalised));
	}

	public function testNormaliseCleansTypes(): void
	{
		$normalised = Extras::normalise([
			'a' => ['title' => ['not', 'a', 'string'], 'content' => 123, 'attachments' => 'not-an-array'],
			'b' => 'not-an-array',
			'c' => ['title' => '', 'content' => '  '],
		]);

		$this->assertSame(['a' => ['title' => '', 'content' => '123', 'attachments' => []]], $normalised);
	}

	public function testNormaliseRejectsNonArrays(): void
	{
		$this->assertSame([], Extras::normalise('foo'));
		$this->assertSame([], Extras::normalise(null));
	}

	// endregion

	// region resolveReference()

	public function testResolvesSiteRelativePath(): void
	{
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => $this->root . '/images/pixel.png'],
			Extras::resolveReference('images/pixel.png', $this->root)
		);
	}

	public function testResolvesAbsolutePath(): void
	{
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => $this->root . '/notes.md'],
			Extras::resolveReference($this->root . '/notes.md', '/nonexistent')
		);
	}

	public function testResolvesMediaFieldValue(): void
	{
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => $this->root . '/images/pixel.png'],
			Extras::resolveReference(
				'images/pixel.png#joomlaImage://local-images/pixel.png?width=1&height=1', $this->root
			)
		);
	}

	public function testResolvesMediaUriThroughTheResolver(): void
	{
		$resolver = fn(string $adapter, string $path) => $adapter === 'local-images'
			? $this->root . '/images' . $path
			: 'https://cdn.example.com' . $path;

		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => $this->root . '/images/pixel.png'],
			Extras::resolveReference('local-images:/pixel.png', $this->root, $resolver)
		);
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_URL, 'ref' => 'https://cdn.example.com/foo.jpg'],
			Extras::resolveReference('dropbox-account:/foo.jpg', $this->root, $resolver)
		);
		$this->assertNull(Extras::resolveReference('local-images:/pixel.png', $this->root));
	}

	public function testResolvesHttpUrls(): void
	{
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_URL, 'ref' => 'https://example.com/a.jpg'],
			Extras::resolveReference('https://example.com/a.jpg', $this->root)
		);
	}

	public static function rejectedReferences(): array
	{
		return [
			'empty'        => [''],
			'missing file' => ['images/missing.png'],
			'directory'    => ['images'],
			'file scheme'  => ['file:///etc/hosts'],
			'phar scheme'  => ['phar://images/pixel.png'],
			'null byte'    => ["images/pixel.png\0.txt"],
			'bad url'      => ['https://'],
			'ftp url'      => ['ftp://example.com/a.jpg'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('rejectedReferences')]
	public function testRejectsReference(string $reference): void
	{
		$this->assertNull(Extras::resolveReference($reference, $this->root));
	}

	// endregion

	// region forPage() and fromRequest()

	public function testForPageReplacesAttachmentsWithTokens(): void
	{
		$page = Extras::forPage(
			Extras::normalise([
				'com_example' => [
					'title'       => 'Product',
					'content'     => 'Details',
					'attachments' => ['images/pixel.png', 'images/missing.png', 'https://example.com/a.jpg'],
				],
			]),
			$this->signer,
			$this->root
		);

		$attachments = $page['com_example']['attachments'];

		$this->assertCount(2, $attachments, 'The missing file must be dropped');
		$this->assertSame('pixel.png', $attachments[0]['name']);
		$this->assertSame('a.jpg', $attachments[1]['name']);
		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => $this->root . '/images/pixel.png'],
			$this->signer->verify($attachments[0]['token'])
		);
		$this->assertStringNotContainsString(
			basename($this->root), json_encode($page), 'The page must not reveal server paths'
		);
	}

	public function testFromRequestKeepsOnlyTokens(): void
	{
		$extras = Extras::fromRequest(json_encode([
			'com_example' => [
				'title'       => 'T',
				'content'     => 'C',
				'attachments' => [['name' => '<b>evil</b>', 'token' => 'v1.abc'], 'v1.def', ['name' => 'no token']],
			],
			0             => ['title' => 'numeric key'],
		]));

		$this->assertSame(
			['com_example' => ['title' => 'T', 'content' => 'C', 'attachments' => ['v1.abc', 'v1.def']]],
			$extras
		);
	}

	public function testFromRequestIgnoresInvalidJson(): void
	{
		$this->assertSame([], Extras::fromRequest('{not json'));
		$this->assertSame([], Extras::fromRequest(''));
	}

	// endregion

	// region buildPrompt()

	public function testTitleAndContentBecomeAHeadedTextItem(): void
	{
		$result = $this->build([
			'a' => ['title' => "Product\ndata", 'content' => 'Details', 'attachments' => []],
			'b' => ['title' => '', 'content' => 'Content only', 'attachments' => []],
			'c' => ['title' => 'Title only', 'content' => '', 'attachments' => []],
		]);

		$this->assertSame(["## Product data\n\nDetails", 'Content only', '## Title only'], $result['items']);
		$this->assertSame([], $result['notices']);
	}

	public function testSupportedFileIsEmbeddedAndNotDeleted(): void
	{
		$result = $this->build(['a' => ['title' => 'T', 'content' => '', 'attachments' => [$this->token('images/pixel.png')]]]);

		$this->assertCount(2, $result['items']);
		$this->assertInstanceOf(EmbeddedAttachment::class, $result['items'][1]);
		$this->assertSame('data:image/png;base64,' . self::PNG, $result['items'][1]->getDataUri());
		$this->assertSame('pixel.png', $result['items'][1]->getOriginalName());
		$this->assertFileExists($this->root . '/images/pixel.png', 'Third-party files must never be deleted');
	}

	public static function forgedReferences(): array
	{
		return [
			'absolute path'   => ['{root}/config.php'],
			'relative path'   => ['config.php'],
			'traversal'       => ['images/../config.php'],
			'media URI'       => ['local-images:/../config.php'],
			'url'             => ['https://example.com/a.jpg'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('forgedReferences')]
	public function testRawReferencesFromTheBrowserAreRejected(string $reference): void
	{
		$reference = str_replace('{root}', $this->root, $reference);
		$result    = $this->build(
			['a' => ['title' => '', 'content' => '', 'attachments' => [$reference]]],
			['text/x-php', 'text/plain', ...self::IMAGE_TYPES],
			['image/jpeg']
		);

		$this->assertSame([], $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_INVALID'], $result['notices']);
	}

	public function testTokenIssuedToAnotherUserIsRejected(): void
	{
		$token  = (new ExtrasSigner('unit-test-secret', 7))->sign(ExtrasSigner::TYPE_FILE, $this->root . '/notes.md');
		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$token]]]);

		$this->assertSame([], $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_INVALID'], $result['notices']);
	}

	public function testTextFileIsInlined(): void
	{
		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('notes.md')]]]);

		$this->assertSame(["### notes.md\n\n# Notes\n\nΚαλημέρα, world.\n"], $result['items']);
		$this->assertSame([], $result['notices']);
	}

	public function testTextFileWhichIsNotUtf8IsSkipped(): void
	{
		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('latin1.txt')]]]);

		$this->assertSame([], $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_ENCODING:latin1.txt'], $result['notices']);
	}

	public function testTextFileOverTheInlineLimitIsSkipped(): void
	{
		file_put_contents($this->root . '/big.txt', str_repeat('a', Extras::MAX_INLINE_TEXT_BYTES + 1));

		$result = $this->build(
			['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('big.txt')]]], maxBytes: 10 * self::MIB
		);

		$this->assertSame([], $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_LARGE:big.txt'], $result['notices']);
	}

	public function testUnsupportedBinaryIsSkipped(): void
	{
		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('archive.zip')]]]);

		$this->assertSame([], $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSUPPORTED:archive.zip'], $result['notices']);
	}

	public function testUnsafeFileIsSkipped(): void
	{
		$result = $this->build(
			['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('images/pixel.png'), $this->token('notes.md')]]],
			isSafeFile: fn() => false
		);

		$this->assertSame([], $result['items']);
		$this->assertSame(
			['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSAFE:pixel.png', 'PLG_SYSTEM_AITINY_EXTRAS_NOTICE_UNSAFE:notes.md'],
			$result['notices']
		);
	}

	public function testFileDeletedAfterThePageWasRenderedIsReported(): void
	{
		$token = $this->token('notes.md');
		unlink($this->root . '/notes.md');

		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$token]]]);

		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_MISSING:notes.md'], $result['notices']);
	}

	public function testByteBudgetIsShared(): void
	{
		$size   = filesize($this->root . '/images/pixel.png');
		$result = $this->build(
			['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('images/pixel.png'), $this->token('images/pixel.png')]]],
			maxBytes: $size + 1
		);

		$this->assertCount(1, $result['items']);
		$this->assertSame(['PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_LARGE:pixel.png'], $result['notices']);
	}

	public function testFileBudgetIsShared(): void
	{
		$result = $this->build(
			['a' => ['title' => '', 'content' => '', 'attachments' => [$this->token('images/pixel.png'), 'https-placeholder']]],
			maxFiles: 0
		);

		$this->assertSame([], $result['items']);
		$this->assertContains('PLG_SYSTEM_AITINY_EXTRAS_NOTICE_TOO_MANY:pixel.png|0', $result['notices']);
	}

	public function testSupportedUrlIsPassedThrough(): void
	{
		$token  = $this->signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/path/photo.JPG?size=large');
		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$token]]], urlMimeTypes: ['image/jpeg']);

		$this->assertCount(1, $result['items']);
		$this->assertInstanceOf(RemoteAttachment::class, $result['items'][0]);
		$this->assertSame('https://example.com/path/photo.JPG?size=large', $result['items'][0]->getUrl());
		$this->assertSame('image/jpeg', $result['items'][0]->getMimeType());
		$this->assertSame('photo.JPG', $result['items'][0]->getName());
	}

	public function testUrlIsSkippedWhenTheServiceDoesNotAcceptIt(): void
	{
		$jpg = $this->signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/photo.jpg');
		$zip = $this->signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/archive.zip');

		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => [$jpg, $zip]]], urlMimeTypes: []);

		$this->assertSame([], $result['items']);
		$this->assertSame(
			[
				'PLG_SYSTEM_AITINY_EXTRAS_NOTICE_URL_UNSUPPORTED:photo.jpg',
				'PLG_SYSTEM_AITINY_EXTRAS_NOTICE_URL_UNSUPPORTED:archive.zip',
			],
			$result['notices']
		);
	}

	public function testNoticesAreCapped(): void
	{
		$attachments = array_fill(0, Extras::MAX_NOTICES + 5, null);
		$attachments = array_map(fn() => $this->signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/' . bin2hex(random_bytes(4)) . '.zip'), $attachments);

		$result = $this->build(['a' => ['title' => '', 'content' => '', 'attachments' => $attachments]]);

		$this->assertCount(Extras::MAX_NOTICES, $result['notices']);
	}

	// endregion
}
