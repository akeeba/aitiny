<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Memory;

use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryDocument;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryFileControls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules PHP enforces on memory files, whatever the AI writes.
 */
final class MemoryDocumentTest extends TestCase
{
	private const SEED = "# Memory\n\n- Name: Jane Doe\n- Preferred language: en-GB (English)\n\n## About me\n\n## Preferences\n\n## Decisions";

	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		parent::setUp();

		$this->now = new \DateTimeImmutable('2026-11-15 10:00:00', new \DateTimeZone('UTC'));
	}

	public static function lines(): array
	{
		return [
			'blank'                     => ['', true, null],
			'spaces'                    => ['   ', true, null],
			'heading'                   => ['## Preferences', true, null],
			'heading with a tag'        => ['## Preferences (2026-01)', true, null],
			'untagged list item'        => ['- Name: Jane', false, null],
			'tagged list item'          => ['- Prefers TinyMCE over JCE. (2026-11)', false, 2026 * 12 + 10],
			'tag with trailing space'   => ['- Likes short titles. (2025-01)  ', false, 2025 * 12],
			'paragraph line'            => ['Writes for a cooking blog. (2026-03)', false, 2026 * 12 + 2],
			'no space before the tag'   => ['- Something.(2026-11)', false, null],
			'tag not at the end'        => ['- (2026-11) Something.', false, null],
			'not a month'               => ['- Born (1990-13)', false, null],
			'a day, not a month'        => ['- Since (2026-11-01)', false, null],
		];
	}

	#[DataProvider('lines')]
	public function testLineClassification(string $line, bool $isStructure, ?int $tag): void
	{
		$this->assertSame($isStructure, MemoryDocument::isStructure($line));
		$this->assertSame($tag, MemoryDocument::tagOf($line));
		$this->assertSame(!$isStructure && $tag === null, MemoryDocument::isUntaggedEntry($line));
	}

	public function testMonthTagIsInUtc(): void
	{
		$this->assertSame('2026-11', MemoryDocument::monthTag($this->now));
		$this->assertSame(
			'2026-12',
			MemoryDocument::monthTag(new \DateTimeImmutable('2027-01-01 00:30:00', new \DateTimeZone('+01:00')))
		);
	}

	public function testTheMemoryFileControlsUseTheSameCap(): void
	{
		$this->assertSame(4000, MemoryDocument::CAP);
		$this->assertSame(MemoryDocument::CAP, MemoryFileControls::CAP);
	}

	public function testUntaggedLinesKeptAnywhereArePreserved(): void
	{
		$new = "# Memory\n\n- Name: Jane Doe\n\n## About me\n\n- Preferred language: en-GB (English)\n\n"
			. "## Preferences\n\n- Prefers TinyMCE over JCE. (2026-11)\n\n## Decisions";

		$this->assertTrue(MemoryDocument::untaggedLinesPreserved(self::SEED, self::SEED));
		$this->assertTrue(MemoryDocument::untaggedLinesPreserved(self::SEED, $new));
	}

	public function testWhiteSpaceDoesNotCount(): void
	{
		$new = str_replace('- Name: Jane Doe', "  -  Name:   Jane Doe\t", self::SEED);

		$this->assertTrue(MemoryDocument::untaggedLinesPreserved(self::SEED, $new));
	}

	public static function alteredUserLines(): array
	{
		return [
			'reworded'  => ['- Name: Jane Doe', '- Name: Jane D.'],
			'removed'   => ["- Name: Jane Doe\n", ''],
			'tagged'    => ['- Name: Jane Doe', '- Name: Jane Doe (2026-11)'],
			'new case'  => ['- Name: Jane Doe', '- name: Jane Doe'],
		];
	}

	#[DataProvider('alteredUserLines')]
	public function testAnAlteredUserLineIsNotPreserved(string $search, string $replace): void
	{
		$new = str_replace($search, $replace, self::SEED);

		$this->assertNotSame(self::SEED, $new);
		$this->assertFalse(MemoryDocument::untaggedLinesPreserved(self::SEED, $new));
	}

	public function testADuplicatedUserLineMustStayDuplicated(): void
	{
		$previous = "- Uses Joomla.\n- Uses Joomla.";

		$this->assertTrue(MemoryDocument::untaggedLinesPreserved($previous, "- Uses Joomla.\n- X (2026-11)\n- Uses Joomla."));
		$this->assertFalse(MemoryDocument::untaggedLinesPreserved($previous, '- Uses Joomla.'));
	}

	/**
	 * Replacing a contradicted line is the AI's job; PHP only stops it from touching the user's lines.
	 */
	public function testContradictionsReplaceTaggedLinesOnly(): void
	{
		$previous = self::SEED . "\n\n- Prefers JCE. (2025-06)";

		$this->assertTrue(
			MemoryDocument::untaggedLinesPreserved($previous, self::SEED . "\n\n- Prefers TinyMCE over JCE. (2026-11)")
		);
		$this->assertFalse(
			MemoryDocument::untaggedLinesPreserved(
				$previous, str_replace('- Name: Jane Doe', '- Name: John Doe (2026-11)', $previous)
			)
		);
	}

	public function testLinesDreamLeftUntaggedGetThisMonthsTag(): void
	{
		$previous = "## Preferences\n\n- Likes lists.\n- Likes tables. (2026-01)";
		$new      = "## Preferences\n\n- Likes lists.\n- Likes tables. (2026-01)\n- Prefers British spelling.\n\n## Decisions";

		$this->assertSame(
			"## Preferences\n\n- Likes lists.\n- Likes tables. (2026-01)\n- Prefers British spelling. (2026-11)\n\n## Decisions",
			MemoryDocument::tagNewUntaggedLines($previous, $new, $this->now)
		);
	}

	public function testOnlyAsManyUntaggedCopiesAsBeforeStayUntagged(): void
	{
		$this->assertSame(
			"- Uses Joomla.\n- Uses Joomla. (2026-11)",
			MemoryDocument::tagNewUntaggedLines('- Uses Joomla.', "- Uses Joomla.\n- Uses Joomla.", $this->now)
		);
	}

	public function testFutureTagsBecomeThisMonth(): void
	{
		$this->assertSame(
			"- A. (2026-11)\n- B. (2026-11)\n- C. (2026-10)\n- D.",
			MemoryDocument::clampFutureTags("- A. (2099-01)\n- B. (2026-12)\n- C. (2026-10)\n- D.", $this->now)
		);
	}

	public function testExpiryBoundaryIsExactlyTheNumberOfMonths(): void
	{
		$text = "# Memory\n\n- Name: Jane\n- Old user line.\n\n## Preferences\n\n"
			. "- Exactly twelve months. (2025-11)\n- Thirteen months. (2025-10)\n- Ancient. (2019-01)\n- Fresh. (2026-11)";

		$this->assertSame(
			"# Memory\n\n- Name: Jane\n- Old user line.\n\n## Preferences\n\n- Exactly twelve months. (2025-11)\n- Fresh. (2026-11)",
			MemoryDocument::pruneExpired($text, $this->now, 12)
		);
		$this->assertSame(
			"# Memory\n\n- Name: Jane\n- Old user line.\n\n## Preferences\n\n- Fresh. (2026-11)",
			MemoryDocument::pruneExpired($text, $this->now, 1)
		);
		$this->assertSame(MemoryDocument::normalise($text), MemoryDocument::pruneExpired($text, $this->now, 0));
	}

	public function testCapDropsTheOldestTaggedLinesFirst(): void
	{
		$lines = [
			'# Memory',
			'',
			'- A user line which is never dropped. ' . str_repeat('u', 40),
			'- Second newest. ' . str_repeat('b', 40) . ' (2026-05)',
			'- Oldest, earlier in the file. ' . str_repeat('c', 40) . ' (2025-01)',
			'- Newest. ' . str_repeat('d', 40) . ' (2026-10)',
			'- Oldest, later in the file. ' . str_repeat('e', 40) . ' (2025-01)',
		];
		$text = implode("\n", $lines);
		$len  = fn(array $keep): int => mb_strlen(implode("\n", $keep));

		// Within the cap: unchanged.
		$this->assertSame($text, MemoryDocument::enforceCap($text, mb_strlen($text)));

		// One character over: the earliest of the two oldest lines goes.
		$expected = [$lines[0], $lines[1], $lines[2], $lines[3], $lines[5], $lines[6]];
		$this->assertSame(implode("\n", $expected), MemoryDocument::enforceCap($text, mb_strlen($text) - 1));

		// Then the other oldest one, then the second newest.
		$expected = [$lines[0], $lines[1], $lines[2], $lines[5]];
		$this->assertSame(implode("\n", $expected), MemoryDocument::enforceCap($text, $len($expected)));

		// Untagged lines and headings stay, even when they alone are over the cap.
		$this->assertSame(implode("\n", [$lines[0], $lines[1], $lines[2]]), MemoryDocument::enforceCap($text, 10));
	}

	public function testCapCountsCharactersNotBytes(): void
	{
		$text = "- Ελληνικά. (2026-01)\n- Ναι.";

		$this->assertSame($text, MemoryDocument::enforceCap($text, mb_strlen($text)));
		$this->assertSame('- Ναι.', MemoryDocument::enforceCap($text, mb_strlen($text) - 1));
	}

	public function testARewriteMustNotBeEmptyOrOverTheCap(): void
	{
		$this->assertFalse(MemoryDocument::validateRewrite(self::SEED, ''));
		$this->assertFalse(MemoryDocument::validateRewrite(self::SEED, "  \n\n "));
		$this->assertFalse(MemoryDocument::validateRewrite('', str_repeat('x', MemoryDocument::CAP + 1)));
		$this->assertTrue(MemoryDocument::validateRewrite('', str_repeat('x', MemoryDocument::CAP)));
		$this->assertTrue(MemoryDocument::validateRewrite('', '- Something. (2026-11)'));
	}

	public function testARewriteMustNotBeDrasticallyShorter(): void
	{
		$long = str_repeat('a', 400);

		$this->assertTrue(MemoryDocument::validateRewrite($long, str_repeat('b', 200)), 'Half is still acceptable');
		$this->assertFalse(MemoryDocument::validateRewrite($long, str_repeat('b', 199)));
		$this->assertFalse(MemoryDocument::validateRewrite(str_repeat('a', 2000), str_repeat('b', 999)));

		// A short previous version may shrink as much as it likes.
		$this->assertTrue(MemoryDocument::validateRewrite(str_repeat('a', 399), 'b'));
	}
}
