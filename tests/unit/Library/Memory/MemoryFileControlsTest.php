<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Memory;

use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryFileControls;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;

/**
 * The memory file controls of the user's own profile: delete → restore → edit, the 4,000 character cap, and edits
 * judged against the version the profile was opened with.
 */
final class MemoryFileControlsTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private const SEED = "# Memory\n\n- Name: Alice\n";

	private MemoryRepository $memory;

	private MemoryFileControls $controls;

	protected function setUp(): void
	{
		parent::setUp();

		$this->memory   = new MemoryRepository($this->db, $this->clock());
		$this->controls = new MemoryFileControls($this->memory);
	}

	public function testUnchangedContentSavesNothing(): void
	{
		$id = $this->memory->save(self::ALICE, self::SEED, 'seed');

		// Browsers send CRLF line breaks, and the editor may drop the trailing newline.
		$result = $this->controls->apply(self::ALICE, false, 0, "# Memory\r\n\r\n- Name: Alice");

		$this->assertSame($this->outcome(), $result);
		$this->assertSame($id, $this->memory->current(self::ALICE)->id);
	}

	public function testEditedContentIsSavedAsUserVersion(): void
	{
		$this->memory->save(self::ALICE, self::SEED, 'seed');

		$result = $this->controls->apply(self::ALICE, false, 0, "# Memory\r\n\r\n- Name: Alice\r\n- Likes cats\r\n");

		$this->assertSame($this->outcome(saved: true), $result);
		$current = $this->memory->current(self::ALICE);
		$this->assertSame('user', $current->source);
		$this->assertSame("# Memory\n\n- Name: Alice\n- Likes cats", $current->content);
		$this->assertCount(2, $this->memory->history(self::ALICE));
	}

	public function testNewContentCreatesTheFirstVersion(): void
	{
		$result = $this->controls->apply(self::ALICE, false, 0, self::SEED);

		$this->assertSame($this->outcome(saved: true), $result);
		$this->assertSame('user', $this->memory->current(self::ALICE)->source);
	}

	public function testEmptiedEditorIsNotAChange(): void
	{
		$this->memory->save(self::ALICE, self::SEED, 'seed');

		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, 0, " \r\n "));
		$this->assertSame(self::SEED, $this->memory->current(self::ALICE)->content);

		$this->assertSame($this->outcome(), $this->controls->apply(self::BOB, false, 0, ''));
		$this->assertNull($this->memory->current(self::BOB));
	}

	public function testContentIsNotSavedWhenTheUserMayNotUseMemory(): void
	{
		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, 0, self::SEED, false));
		$this->assertNull($this->memory->current(self::ALICE));
	}

	public function testDeleteWinsAndEndsProcessing(): void
	{
		$old = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$this->memory->save(self::ALICE, self::SEED . "- Likes cats\n", 'user');
		$this->memory->save(self::BOB, '# Bob', 'seed');

		// Restoring and edited content are ignored: they would bring the deleted memory file back.
		$result = $this->controls->apply(self::ALICE, true, $old, self::SEED . "- Likes dogs\n");

		$this->assertSame($this->outcome(deleted: true), $result);
		$this->assertSame([], $this->memory->history(self::ALICE));
		$this->assertNotNull($this->memory->current(self::BOB));
	}

	public function testRestoreWithUnchangedEditorKeepsTheRestoredVersion(): void
	{
		$old     = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$current = self::SEED . "- Likes cats\n";
		$this->memory->save(self::ALICE, $current, 'user');

		// The editor still holds the version current when the profile was opened.
		$result = $this->controls->apply(self::ALICE, false, $old, $current);

		$this->assertSame($this->outcome(restored: true), $result);
		$restored = $this->memory->current(self::ALICE);
		$this->assertSame('rollback', $restored->source);
		$this->assertSame(self::SEED, $restored->content);
	}

	public function testRestoreThenEditedContentSavesTheEditOnTop(): void
	{
		$old = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$this->memory->save(self::ALICE, self::SEED . "- Likes cats\n", 'user');

		$result = $this->controls->apply(self::ALICE, false, $old, self::SEED . "- Likes dogs\n");

		$this->assertSame($this->outcome(restored: true, saved: true), $result);
		$this->assertSame(['user', 'rollback', 'user', 'seed'], array_column($this->memory->history(self::ALICE), 'source'));
		$this->assertSame("# Memory\n\n- Name: Alice\n- Likes dogs", $this->memory->current(self::ALICE)->content);
	}

	public function testRestoreThenContentEqualToTheRestoredVersionSavesNothingMore(): void
	{
		$old = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$this->memory->save(self::ALICE, self::SEED . "- Likes cats\n", 'user');

		$result = $this->controls->apply(self::ALICE, false, $old, self::SEED);

		$this->assertSame($this->outcome(restored: true), $result);
		$this->assertCount(3, $this->memory->history(self::ALICE));
	}

	public function testRestoringTheCurrentVersionOrSomeoneElsesDoesNothing(): void
	{
		$current = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$bobs    = $this->memory->save(self::BOB, '# Bob', 'seed');

		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, $current, self::SEED));
		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, $bobs, self::SEED));
		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, 999999, null));
		$this->assertCount(1, $this->memory->history(self::ALICE));
	}

	public function testRestoreWorksWhenTheEditorWasNotSubmitted(): void
	{
		$old = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$this->memory->save(self::ALICE, '# Changed', 'dream');

		$this->assertSame($this->outcome(restored: true), $this->controls->apply(self::ALICE, false, $old, null));
		$this->assertSame(self::SEED, $this->memory->current(self::ALICE)->content);
	}

	public function testContentOverTheCapKeepsThePreviousVersion(): void
	{
		$id = $this->memory->save(self::ALICE, self::SEED, 'seed');

		$result = $this->controls->apply(self::ALICE, false, 0, str_repeat('ä', MemoryFileControls::CAP + 1));

		$this->assertSame($this->outcome(tooLong: true), $result);
		$this->assertSame($id, $this->memory->current(self::ALICE)->id);
	}

	public function testCapCountsCharactersAndLineBreaksOnce(): void
	{
		// Multibyte characters count as one; a CRLF line break counts as one.
		$atCap = str_repeat("ä\r\n", MemoryFileControls::CAP / 2 - 1) . 'äb';

		$this->assertFalse(MemoryFileControls::isTooLong($atCap));
		$this->assertTrue(MemoryFileControls::isTooLong($atCap . 'c'));
		$this->assertSame($this->outcome(saved: true), $this->controls->apply(self::ALICE, false, 0, $atCap));
		$this->assertSame(MemoryFileControls::CAP, mb_strlen($this->memory->current(self::ALICE)->content));
	}

	public function testFormValidationRegexAgreesWithTheCap(): void
	{
		// As Joomla's regex form rule uses it: \x01 delimiters, plus the `u` modifier.
		$regex = chr(1) . MemoryFileControls::formValidationRegex() . chr(1)
		         . MemoryFileControls::FORM_VALIDATION_MODIFIERS . 'u';
		$cap   = MemoryFileControls::CAP;

		$this->assertSame(1, preg_match($regex, ''));
		$this->assertSame(1, preg_match($regex, str_repeat('ä', $cap)));
		$this->assertSame(0, preg_match($regex, str_repeat('ä', $cap + 1)));
		$this->assertSame(1, preg_match($regex, str_repeat("a\r\n", $cap / 2)));
		$this->assertSame(0, preg_match($regex, str_repeat("a\r\n", $cap / 2) . 'b'));
		$this->assertSame(1, preg_match($regex, str_repeat("a\n", $cap / 2)));
		$this->assertSame(0, preg_match($regex, str_repeat('x', 200000)));
		$this->assertSame(PREG_NO_ERROR, preg_last_error());
	}

	public function testAnUneditedProfileSaveKeepsANewerVersion(): void
	{
		$opened = $this->memory->save(self::ALICE, self::SEED, 'seed');
		// Dream saves an update while the profile is open.
		$dream = $this->memory->save(self::ALICE, self::SEED . "- Lives in Athens. (2026-01)\n", 'dream');

		// The user saves the profile for another reason: the editor still holds the version it was opened with.
		$result = $this->controls->apply(self::ALICE, false, 0, self::SEED, true, $opened);

		$this->assertSame($this->outcome(), $result);
		$this->assertSame($dream, $this->memory->current(self::ALICE)->id, 'An unedited profile save undid Dream');
		$this->assertStringContainsString('Athens', $this->memory->current(self::ALICE)->content);
	}

	public function testAnEditOverwritesANewerVersionAndSaysSo(): void
	{
		$opened = $this->memory->save(self::ALICE, self::SEED, 'seed');
		$this->memory->save(self::ALICE, self::SEED . "- Lives in Athens. (2026-01)\n", 'dream');

		$result = $this->controls->apply(self::ALICE, false, 0, self::SEED . "- Likes cats\n", true, $opened);

		$this->assertSame($this->outcome(saved: true, overwroteNewer: true), $result);
		$current = $this->memory->current(self::ALICE);
		$this->assertSame('user', $current->source);
		$this->assertSame(self::SEED . '- Likes cats', $current->content);
		$this->assertCount(3, $this->memory->history(self::ALICE), 'The newer version stays in the history');
	}

	public function testAnEditOfTheCurrentVersionOverwritesNothing(): void
	{
		$opened = $this->memory->save(self::ALICE, self::SEED, 'seed');

		$result = $this->controls->apply(self::ALICE, false, 0, self::SEED . "- Likes cats\n", true, $opened);

		$this->assertSame($this->outcome(saved: true), $result);
	}

	public function testAFileCreatedWhileTheProfileWasOpenIsKeptWhenTheEditorIsUntouched(): void
	{
		// Opened with no memory file (version 0); a seed is created meanwhile (a question in the AI overlay).
		$seed = $this->memory->save(self::ALICE, self::SEED, 'seed');

		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, 0, '', true, 0));
		$this->assertSame($seed, $this->memory->current(self::ALICE)->id);
	}

	public function testAMemoryFileDeletedWhileTheProfileWasOpenDoesNotComeBack(): void
	{
		$opened = $this->memory->save(self::ALICE, self::SEED, 'seed');
		// A privacy removal, or the Memory opt-out in another tab.
		$this->memory->deleteForUser(self::ALICE);

		$this->assertSame($this->outcome(), $this->controls->apply(self::ALICE, false, 0, self::SEED, true, $opened));
		$this->assertFalse($this->memory->hasAny());
	}

	public function testInvalidUserDoesNothing(): void
	{
		$this->assertSame($this->outcome(), $this->controls->apply(0, true, 0, self::SEED));
		$this->assertFalse($this->memory->hasAny());
	}

	private function outcome(
		bool $deleted = false, bool $restored = false, bool $saved = false, bool $tooLong = false,
		bool $overwroteNewer = false
	): array
	{
		return [
			'deleted' => $deleted, 'restored' => $restored, 'saved' => $saved, 'tooLong' => $tooLong,
			'overwroteNewer' => $overwroteNewer,
		];
	}
}
