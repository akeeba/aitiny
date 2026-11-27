/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The suite's own helpers. sql() returns every row and every column, empty values included: a spec reading an option
 * which may be empty must not see it vanish. untilDoneOrFailed() reports a failure which came before it was called: a
 * reply can fail before the click which asked for it returns (gh-57). No AI calls here.
 */
import {test, expect, sql, untilDoneOrFailed} from '../fixtures.mjs';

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

test('fixtures / untilDoneOrFailed() / failure reported before the call', async ({page, problems}) =>
{
	// A missed failure waits for ever: do not take the suite's three minutes to say so.
	test.setTimeout(15_000);

	const delivered = page.waitForEvent('console');
	await page.evaluate(() => console.error('Error executing the AI command. Out of credits'));
	await delivered;

	await expect(untilDoneOrFailed(page, new Promise(() => {}))).rejects.toThrow('Out of credits');

	expect(problems.take()).toHaveLength(1);
});

test('fixtures / alert() / is closed and reported', async ({page, problems}) =>
{
	// An alert() left open blocks the page for ever.
	test.setTimeout(15_000);

	await page.setContent('<button onclick="alert(\'Error executing the AI command. Out of credits\')">Fail</button>');
	await page.locator('button').click({timeout: 5_000});

	await expect(untilDoneOrFailed(page, new Promise(() => {}))).rejects.toThrow('Out of credits');
	expect(await page.evaluate(() => 'responsive')).toBe('responsive');

	expect(problems.takeDialogs()).toEqual(['alert: Error executing the AI command. Out of credits']);
});
