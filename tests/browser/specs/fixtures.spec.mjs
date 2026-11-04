/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The suite's own helpers. sql() returns every row and every column, empty values included: a spec reading an option
 * which may be empty must not see it vanish. No browser and no AI calls here.
 */
import {test, expect, sql} from '../fixtures.mjs';

const queries = [
	['no rows', 'SELECT 1 FROM DUAL WHERE 1 = 0', []],
	['one value', "SELECT 'a'", [['a']]],
	['one empty value', "SELECT ''", [['']]],
	['empty first column', "SELECT '', 'b'", [['', 'b']]],
	['empty last column', "SELECT 'a', ''", [['a', '']]],
	['empty row between others', "SELECT 'a' UNION ALL SELECT '' UNION ALL SELECT 'c'", [['a'], [''], ['c']]],
	['empty row last', "SELECT 'a' UNION ALL SELECT ''", [['a'], ['']]],
];

for (const [name, statement, expected] of queries)
{
	test(`fixtures / sql() / ${name}`, () =>
	{
		expect(sql(statement)).toEqual(expected);
	});
}
