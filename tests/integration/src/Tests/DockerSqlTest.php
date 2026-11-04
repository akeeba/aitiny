<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The suite's own SQL helper (Engine/Docker.php) returns every row and every column, empty values included: a test
 * reading an option which may be empty must not see it vanish.
 */
final class DockerSqlTest extends AbstractE2ETestCase
{
	public static function queries(): array
	{
		return [
			'no rows'                   => ['SELECT 1 FROM DUAL WHERE 1 = 0', []],
			'one value'                 => ["SELECT 'a'", [['a']]],
			'one empty value'           => ["SELECT ''", [['']]],
			'empty first column'        => ["SELECT '', 'b'", [['', 'b']]],
			'empty last column'         => ["SELECT 'a', ''", [['a', '']]],
			'empty row between others'  => ["SELECT 'a' UNION ALL SELECT '' UNION ALL SELECT 'c'", [['a'], [''], ['c']]],
			'empty row last'            => ["SELECT 'a' UNION ALL SELECT ''", [['a'], ['']]],
		];
	}

	#[DataProvider('queries')]
	public function testRowsAndEmptyValuesAreKept(string $sql, array $expected): void
	{
		$this->assertSame($expected, self::docker()->sql($sql));
	}
}
