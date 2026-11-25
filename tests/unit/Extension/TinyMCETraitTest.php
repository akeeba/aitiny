<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Extension;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\TinyMCETrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where AITiny's button lands in the TinyMCE toolbar.
 *
 * Core builds the toolbar as `'jxtdbuttons ' . implode(' ', $toolbar1)` (plugins/editors/tinymce DisplayTrait). The
 * toolbar sets of a new Joomla 6.2.1 install, and of any site where an administrator applied one of TinyMCE's
 * presets, contain `jxtdbuttons` too (#52).
 */
final class TinyMCETraitTest extends TestCase
{
	/** Set 0 ("Advanced") of Joomla 6.2.1's installation SQL. */
	private const ADVANCED_6_2_1 = [
		'bold', 'italic', 'underline', 'strikethrough', '|', 'alignleft', 'aligncenter', 'alignright',
		'alignjustify', '|', 'readmore', '|', 'lineheight', '|', 'styles', '|', 'blocks', 'fontfamily', 'fontsize',
		'|', 'searchreplace', '|', 'bullist', 'numlist', 'accordion', '|', 'outdent', 'indent', '|', 'undo', 'redo',
		'|', 'link', 'unlink', 'anchor', 'image', '|', 'code', '|', 'forecolor', 'backcolor', '|', 'fullscreen', '|',
		'table', '|', 'subscript', 'superscript', '|', 'charmap', 'emoticons', 'media', 'hr', 'ltr', 'rtl', '|', 'cut',
		'copy', 'paste', 'pastetext', '|', 'visualchars', 'visualblocks', 'nonbreaking', 'blockquote', 'jtemplate',
		'|', 'print', 'preview', 'codesample', 'insertdatetime', 'removeformat', 'jxtdbuttons', 'language', 'abbr',
		'abbr_remove',
	];

	/** Set 2 ("Simple") of Joomla 6.2.1's installation SQL: `jxtdbuttons` is the last button. */
	private const SIMPLE_6_2_1 = [
		'bold', 'underline', 'strikethrough', '|', 'readmore', '|', 'undo', 'redo', '|', 'bullist', 'numlist', '|',
		'pastetext', 'jxtdbuttons',
	];

	/** A toolbar without `jxtdbuttons`, as stored by Joomla 6.2.0 and earlier installs. */
	private const PLAIN = ['bold', 'italic', '|', 'undo', 'redo'];

	private object $plugin;

	protected function setUp(): void
	{
		$this->plugin = new class {
			use TinyMCETrait;

			public function add(?string $toolbar): string
			{
				return $this->addAITinyToToolbar($toolbar, 'aitiny');
			}
		};
	}

	public static function provideCoreToolbars(): array
	{
		return [
			'6.2.0 install (no jxtdbuttons in the set)' => ['jxtdbuttons ' . implode(' ', self::PLAIN)],
			'6.2.1 install, Advanced set'                => ['jxtdbuttons ' . implode(' ', self::ADVANCED_6_2_1)],
			'6.2.1 install, Simple set'                  => ['jxtdbuttons ' . implode(' ', self::SIMPLE_6_2_1)],
		];
	}

	#[DataProvider('provideCoreToolbars')]
	public function testOneAITinyButtonRightAfterTheFirstXtdButtons(string $toolbar): void
	{
		$tokens = preg_split('/\s+/', trim($this->plugin->add($toolbar)));

		$this->assertSame(1, count(array_keys($tokens, 'aitiny', true)), 'AITiny must appear exactly once');
		$this->assertSame(['jxtdbuttons', '|', 'aitiny', '|'], array_slice($tokens, 0, 4));
		$this->assertSame(
			count(array_keys(preg_split('/\s+/', $toolbar), 'jxtdbuttons', true)),
			count(array_keys($tokens, 'jxtdbuttons', true)),
			'The CMS Content buttons must be left as core built them'
		);
	}

	/**
	 * Core sends a NULL toolbar when a set has a menu but no toolbar buttons, and TinyMCE then shows its own default
	 * toolbar. AITiny must keep those buttons and add its own, which TinyMCE knows as `aitiny`.
	 */
	public function testNoToolbarKeepsTinyMCEDefaultsAndAddsAITiny(): void
	{
		$this->assertSame(
			'undo redo | styles | bold italic | alignleft aligncenter alignright alignjustify | outdent indent | aitiny',
			$this->plugin->add(null)
		);
	}

	public function testToolbarWithoutXtdButtonsGetsAITinyAtTheEnd(): void
	{
		$this->assertSame('bold italic | aitiny', $this->plugin->add('bold italic'));
	}
}
