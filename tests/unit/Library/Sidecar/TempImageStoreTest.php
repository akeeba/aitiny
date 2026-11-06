<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Sidecar;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\TempImageStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The temporary store of the Image tab's generated images (spec §8).
 */
final class TempImageStoreTest extends TestCase
{
	private string $baseDir;

	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		$this->baseDir = sys_get_temp_dir() . '/aitiny_tempimagestore_' . bin2hex(random_bytes(6));
		$this->now     = new \DateTimeImmutable('2026-11-06 12:00:00', new \DateTimeZone('UTC'));

		mkdir($this->baseDir, 0755, true);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->baseDir);
	}

	public function testPutReturnsA32HexTokenAndWritesTheFileInTheUsersFolder(): void
	{
		$store = $this->store(42);
		$token = $store->put('PNGDATA', 'png');

		$this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);
		$this->assertTrue(TempImageStore::isValidToken($token));

		$expected = $this->baseDir . '/aitiny_sidecar/42/' . $token . '.png';

		$this->assertSame($expected, $store->path($token));
		$this->assertSame('PNGDATA', file_get_contents($expected));
		$this->assertSame('image/png', TempImageStore::mimeType($expected));
	}

	public function testPutCreatesEmptyIndexFiles(): void
	{
		$this->store(42)->put('x', 'jpg');

		foreach (['/aitiny_sidecar/index.html', '/aitiny_sidecar/42/index.html'] as $file)
		{
			$this->assertFileExists($this->baseDir . $file);
			$this->assertSame('', file_get_contents($this->baseDir . $file));
		}
	}

	public function testTokensAreUnique(): void
	{
		$store  = $this->store(42);
		$tokens = array_map(fn() => $store->put('x', 'webp'), range(1, 20));

		$this->assertCount(20, array_unique($tokens));
	}

	public function testPathFindsEverySupportedExtension(): void
	{
		$store = $this->store(42);

		foreach (['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'] as $ext => $mime)
		{
			$path = $store->path($store->put('x', strtoupper($ext)));

			$this->assertStringEndsWith('.' . $ext, $path);
			$this->assertSame($mime, TempImageStore::mimeType($path));
		}
	}

	public function testPutRejectsUnsupportedExtensions(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$this->store(42)->put('x', 'php');
	}

	public function testUnknownTokenHasNoPath(): void
	{
		$this->assertNull($this->store(42)->path(str_repeat('a', 32)));
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badTokens(): array
	{
		return [
			'empty'                => [''],
			'too short'            => [str_repeat('a', 31)],
			'too long'             => [str_repeat('a', 33)],
			'uppercase'            => [str_repeat('A', 32)],
			'not hex'              => [str_repeat('g', 32)],
			'parent directory'     => ['../' . str_repeat('a', 29)],
			'absolute path'        => ['/etc/passwd'],
			'with extension'       => [str_repeat('a', 32) . '.png'],
			'trailing newline'     => [str_repeat('a', 32) . "\n"],
			'another user, nested' => ['../43/' . str_repeat('a', 26)],
		];
	}

	#[DataProvider('badTokens')]
	public function testMalformedTokensAreRejected(string $token): void
	{
		$this->assertFalse(TempImageStore::isValidToken($token));
		$this->assertNull($this->store(42)->path($token));
		$this->assertFalse($this->store(42)->delete($token));
	}

	public function testPathTraversalCannotReachAFileOutsideTheUsersFolder(): void
	{
		// A file which a traversal attempt would hit, if the token were used as a path.
		$victim = $this->baseDir . '/aitiny_sidecar/' . str_repeat('b', 32) . '.png';
		mkdir(\dirname($victim), 0755, true);
		file_put_contents($victim, 'secret');

		$store = $this->store(42);

		$this->assertNull($store->path('../' . str_repeat('b', 32)));
		$this->assertFalse($store->delete('../' . str_repeat('b', 32)));
		$this->assertFileExists($victim);
	}

	public function testUsersCannotSeeEachOthersImages(): void
	{
		$token = $this->store(42)->put('x', 'png');

		$this->assertNull($this->store(43)->path($token));
		$this->assertFalse($this->store(43)->delete($token));
		$this->assertNotNull($this->store(42)->path($token));
	}

	public function testDeleteRemovesTheImage(): void
	{
		$store = $this->store(42);
		$token = $store->put('x', 'png');
		$path  = $store->path($token);

		$this->assertTrue($store->delete($token));
		$this->assertFileDoesNotExist($path);
		$this->assertNull($store->path($token));
		$this->assertFalse($store->delete($token), 'Deleting twice reports nothing deleted');
	}

	public function testGcDeletesOnlyImagesOlderThanTheMaximumAge(): void
	{
		$store = $this->store(42);
		$old   = $store->put('x', 'png');
		$edge  = $store->put('x', 'jpg');
		$fresh = $store->put('x', 'webp');

		touch($store->path($old), $this->now->getTimestamp() - 86401);
		touch($store->path($edge), $this->now->getTimestamp() - 86400);
		touch($store->path($fresh), $this->now->getTimestamp() - 60);

		$this->assertSame(1, $store->gc());
		$this->assertNull($store->path($old));
		$this->assertNotNull($store->path($edge), 'An image exactly at the maximum age is kept');
		$this->assertNotNull($store->path($fresh));
	}

	public function testGcFollowsTheInjectedClock(): void
	{
		$store = $this->store(42);
		$token = $store->put('x', 'png');

		touch($store->path($token), $this->now->getTimestamp());

		$this->assertSame(0, $store->gc(3600));

		$this->now = $this->now->modify('+2 hours');

		$this->assertSame(1, $store->gc(3600));
		$this->assertNull($store->path($token));
	}

	public function testGcLeavesOtherFilesAndOtherUsersAlone(): void
	{
		$mine   = $this->store(42);
		$theirs = $this->store(43);
		$their  = $theirs->put('x', 'png');
		$mine->put('x', 'png');

		$userDir = $this->baseDir . '/aitiny_sidecar/42';
		file_put_contents($userDir . '/notes.txt', 'keep me');

		foreach ([$userDir . '/notes.txt', $userDir . '/index.html', $theirs->path($their)] as $file)
		{
			touch($file, $this->now->getTimestamp() - 10 * 86400);
		}

		foreach (glob($userDir . '/*.png') as $file)
		{
			touch($file, $this->now->getTimestamp() - 10 * 86400);
		}

		$this->assertSame(1, $mine->gc());
		$this->assertFileExists($userDir . '/notes.txt');
		$this->assertFileExists($userDir . '/index.html');
		$this->assertNotNull($theirs->path($their));
	}

	public function testGcWithoutAFolderDoesNothing(): void
	{
		$this->assertSame(0, $this->store(42)->gc());
	}

	public function testPurgeExpiredCleansEveryUserAndRemovesEmptyFolders(): void
	{
		$alice = $this->store(42);
		$bob   = $this->store(43);
		$old   = $alice->put('x', 'png');
		$fresh = $alice->put('x', 'png');
		$gone  = $bob->put('x', 'jpg');

		touch($alice->path($old), $this->now->getTimestamp() - 2 * 86400);
		touch($alice->path($fresh), $this->now->getTimestamp() - 60);
		touch($bob->path($gone), $this->now->getTimestamp() - 2 * 86400);

		$this->assertSame(2, TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now));
		$this->assertNull($alice->path($old));
		$this->assertNotNull($alice->path($fresh));
		$this->assertDirectoryDoesNotExist($this->baseDir . '/aitiny_sidecar/43', 'An empty user folder was kept');
		$this->assertDirectoryExists($this->baseDir . '/aitiny_sidecar/42');
	}

	public function testPurgeExpiredRunsAtMostOncePerInterval(): void
	{
		$store = $this->store(42);
		$first = $store->put('x', 'png');
		touch($store->path($first), $this->now->getTimestamp() - 2 * 86400);

		$this->assertSame(1, TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now));

		$second = $store->put('x', 'png');
		touch($store->path($second), $this->now->getTimestamp() - 2 * 86400);

		$this->now = $this->now->modify('+59 minutes');
		$this->assertNull(TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now), 'Ran too soon');
		$this->assertNotNull($store->path($second));

		$this->now = $this->now->modify('+2 minutes');
		$this->assertSame(1, TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now));
		$this->assertNull($store->path($second));
	}

	public function testPurgeExpiredLeavesOtherFoldersAlone(): void
	{
		$this->store(42)->put('x', 'png');
		mkdir($this->baseDir . '/aitiny_sidecar/not-a-user');
		mkdir($this->baseDir . '/other');

		TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now);

		$this->assertDirectoryExists($this->baseDir . '/aitiny_sidecar/not-a-user');
		$this->assertDirectoryExists($this->baseDir . '/other');
		$this->assertFileExists($this->baseDir . '/aitiny_sidecar/index.html');
	}

	public function testPurgeExpiredWithoutAFolderDoesNothing(): void
	{
		$this->assertNull(TempImageStore::purgeExpired($this->baseDir, 86400, 3600, fn() => $this->now));
		$this->assertDirectoryDoesNotExist($this->baseDir . '/aitiny_sidecar');
	}

	public function testPutRecreatesAFolderPurgedMeanwhile(): void
	{
		$store = $this->store(42);
		$store->put('x', 'png');
		TempImageStore::deleteUserFolder($this->baseDir, 42);

		$token = $store->put('y', 'png');

		$this->assertSame('y', file_get_contents($store->path($token)));
	}

	public function testDeleteUserFolderDeletesAllTheUsersImagesOnly(): void
	{
		$alice = $this->store(42);
		$bob   = $this->store(43);
		$alice->put('x', 'png');
		$alice->put('y', 'webp');
		$theirs = $bob->put('z', 'jpg');

		TempImageStore::deleteUserFolder($this->baseDir, 42);

		$this->assertDirectoryDoesNotExist($this->baseDir . '/aitiny_sidecar/42');
		$this->assertNotNull($bob->path($theirs));

		// Nothing to delete, or an invalid user: no error.
		TempImageStore::deleteUserFolder($this->baseDir, 42);
		TempImageStore::deleteUserFolder($this->baseDir, 0);
		TempImageStore::deleteUserFolder('', 43);
		$this->assertNotNull($bob->path($theirs));
	}

	public function testAGuestCannotHaveAStore(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		new TempImageStore($this->baseDir, 0);
	}

	public function testAnEmptyBaseDirectoryIsRejected(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		new TempImageStore('', 42);
	}

	private function store(int $userId): TempImageStore
	{
		return new TempImageStore($this->baseDir, $userId, fn() => $this->now);
	}

	private function removeDirectory(string $directory): void
	{
		if (!is_dir($directory))
		{
			return;
		}

		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($items as $item)
		{
			$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
		}

		rmdir($directory);
	}
}
