<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every shipped language file must load in Joomla exactly as written.
 *
 * Joomla does not use a plain parse_ini_file(). LanguageHelper::parseIniFile() parses in INI_SCANNER_RAW mode, turns
 * PHP warnings into a failed (empty) file, then replaces every \" with ". With Debug Language on, Language::debugFile()
 * also rejects lines with an odd number of unescaped double quotes, lines not shaped KEY="value", and reserved keys.
 * This test applies those rules, and the project's stricter ones: no unescaped " inside a value (use \" or typographic
 * quotes), no backslash right before the closing quote, the same keys as en-GB, and the same sprintf placeholders as
 * en-GB. See .claude/memory/joomla-language-files.md.
 *
 * @since 2.2.0
 */
class LanguageFilesTest extends TestCase
{
	private const LANGUAGE_DIR = __DIR__ . '/../../../plugins/system/aitiny/language';

	private const RESERVED_KEYS = ['YES', 'NO', 'NULL', 'FALSE', 'ON', 'OFF', 'NONE', 'TRUE'];

	public static function languageFiles(): array
	{
		$files = [];

		foreach (glob(self::LANGUAGE_DIR . '/*/*.ini') as $file)
		{
			$files[basename(dirname($file)) . '/' . basename($file)] = [realpath($file)];
		}

		return $files;
	}

	#[DataProvider('languageFiles')]
	public function testJoomlaParsesTheFile(string $file): void
	{
		$strings = self::joomlaParse($file);

		$this->assertNotEmpty($strings, 'Joomla would load no strings from this file.');
	}

	#[DataProvider('languageFiles')]
	public function testEveryLinePassesJoomlasLanguageDebugCheck(string $file): void
	{
		$errors = [];

		foreach (self::valueLines($file) as $number => $line)
		{
			$withoutEscapes = str_replace('\"', '', $line);

			if (substr_count($withoutEscapes, '"') % 2 !== 0)
			{
				$errors[] = $number . ' (odd number of double quotes)';

				continue;
			}

			if (!preg_match('#^[A-Z][A-Z0-9_:\*\-\.]*\s*=\s*".*"(\s*;.*)?$#', $withoutEscapes))
			{
				$errors[] = $number . ' (not KEY="value")';

				continue;
			}

			$key = strtoupper(trim(substr($line, 0, strpos($line, '='))));

			if (in_array($key, self::RESERVED_KEYS, true))
			{
				$errors[] = $number . ' (reserved key)';
			}
		}

		$this->assertSame([], $errors, 'Lines Joomla’s Debug Language would report: ' . implode(', ', $errors));
	}

	#[DataProvider('languageFiles')]
	public function testValuesUseNoUnescapedDoubleQuotesOrTrailingBackslash(string $file): void
	{
		$errors = [];

		foreach (self::valueLines($file) as $number => $line)
		{
			if (!preg_match('#^[A-Z][A-Z0-9_:\*\-\.]*\s*=\s*"(.*)"\s*$#', $line, $matches))
			{
				continue;
			}

			$value = $matches[1];

			if (preg_match('/(?<!\\\\)"/', $value))
			{
				$errors[] = $number . ' (unescaped " inside the value: write \" or typographic quotes)';
			}

			if (str_ends_with($value, '\\'))
			{
				$errors[] = $number . ' (backslash before the closing quote becomes \" and eats the quote)';
			}

			if (str_contains($value, '"_QQ_"'))
			{
				$errors[] = $number . ' ("_QQ_" is not supported since Joomla 4)';
			}
		}

		$this->assertSame([], $errors, implode(', ', $errors));
	}

	#[DataProvider('languageFiles')]
	public function testKeysAndPlaceholdersMatchEnglish(string $file): void
	{
		$english = self::joomlaParse(self::LANGUAGE_DIR . '/en-GB/' . basename($file));
		$strings = self::joomlaParse($file);

		$this->assertSame([], array_values(array_diff(array_keys($english), array_keys($strings))), 'Missing keys');
		$this->assertSame([], array_values(array_diff(array_keys($strings), array_keys($english))), 'Extra keys');

		$mismatches = [];

		foreach ($english as $key => $value)
		{
			if (self::placeholders($value) !== self::placeholders($strings[$key] ?? ''))
			{
				$mismatches[] = $key;
			}
		}

		$this->assertSame([], $mismatches, 'Placeholders differ from en-GB');
	}

	/**
	 * Parses a language file the way LanguageHelper::parseIniFile() does.
	 */
	private static function joomlaParse(string $file): array
	{
		set_error_handler(static function (int $errno, string $error) {
			throw new \RuntimeException($error);
		}, E_WARNING);

		try
		{
			$strings = parse_ini_file($file, false, INI_SCANNER_RAW);
		}
		catch (\RuntimeException)
		{
			return [];
		}
		finally
		{
			restore_error_handler();
		}

		$strings = str_replace('\"', '"', $strings);

		return is_array($strings) ? $strings : [];
	}

	/**
	 * The lines Language::debugFile() checks, keyed by line number.
	 */
	private static function valueLines(string $file): array
	{
		$lines = [];

		foreach (file($file) as $index => $line)
		{
			if ($index === 0)
			{
				$line = str_replace("\xEF\xBB\xBF", '', $line);
			}

			$line = trim($line);

			if ($line === '' || $line[0] === ';' || preg_match('#^\[[^\]]*\](\s*;.*)?$#', $line))
			{
				continue;
			}

			$lines[$index + 1] = $line;
		}

		return $lines;
	}

	/**
	 * The sprintf placeholders of a string, in order. %% is a literal percent sign, not a placeholder. The space flag
	 * is not recognised, so prose such as “80% of” is not mistaken for a placeholder.
	 */
	private static function placeholders(string $value): array
	{
		preg_match_all('/%(?:%|(?:\d+\$)?[-+0#]*\d*(?:\.\d+)?[bcdeEfFgGosuxX])/', $value, $matches);

		return array_values(array_filter($matches[0], fn(string $p) => $p !== '%%'));
	}
}
