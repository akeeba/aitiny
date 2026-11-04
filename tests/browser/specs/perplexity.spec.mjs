/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Perplexity's Agent API streams typed events instead of Chat Completions chunks (gh-46). The suite has no Perplexity
 * key, so the streaming reply is played back from the shape Perplexity documents: this checks AITiny's parsing of it
 * in a real browser, at no cost. The backend request itself is covered by tests/unit (PerplexityServiceTest).
 *
 * @link https://docs.perplexity.ai/api-reference/agent-post
 */
import {test, expect, useProvider, setParams, openArticle, setEditorContent, runAction, waitForReply, untilDoneOrFailed} from '../fixtures.mjs';

/**
 * An Agent API event stream, as AITiny's proxy task passes it through.
 */
const eventStream = events => events
	.map((event, i) => `event: ${event.type}\ndata: ${JSON.stringify({...event, sequence_number: i})}\n\n`)
	.join('');

const playBack = (page, events) => page.route(
	url => url.href.includes('aktask=proxy'),
	route => route.fulfill({status: 200, contentType: 'text/event-stream; charset=utf-8', body: eventStream(events)})
);

test.describe.serial('perplexity / tinymce / streaming', () =>
{
	test.beforeAll(() => setParams({service: 'Perplexity', apikey: 'not-used', model: 'fast', stream: 1}));

	// Back to the suite's baseline provider, not streaming.
	test.afterAll(() =>
	{
		useProvider('minimax');
		setParams({stream: 0});
	});

	test('perplexity / tinymce / streaming gen joins the text deltas', async ({page}) =>
	{
		await playBack(page, [
			{type: 'response.created', response: {status: 'in_progress'}},
			{type: 'response.reasoning.search_queries', queries: ['lighthouses']},
			{type: 'response.output_item.added', item: {type: 'message'}},
			{type: 'response.output_text.delta', delta: 'The lighthouse keeper '},
			{type: 'response.output_text.delta', delta: 'lit the lamp.'},
			{type: 'response.output_text.done', text: 'The lighthouse keeper lit the lamp.'},
			{type: 'response.completed', response: {status: 'completed'}},
		]);

		await openArticle(page, 'tinymce');
		await setEditorContent(page, '<p>Write one short sentence about lighthouses.</p>');
		await runAction(page, 'tinymce', 'AI Generate');

		expect(await waitForReply(page)).toBe('The lighthouse keeper lit the lamp.');
	});

	test('perplexity / tinymce / streaming gen reports a failed response', async ({page, problems}) =>
	{
		await playBack(page, [
			{type: 'response.created', response: {status: 'in_progress'}},
			{type: 'response.failed', response: {status: 'failed', error: {code: 'quota', message: 'Out of credits', type: 'billing'}}},
		]);

		await openArticle(page, 'tinymce');
		await setEditorContent(page, '<p>Write one short sentence about lighthouses.</p>');
		await runAction(page, 'tinymce', 'AI Generate');

		await expect(untilDoneOrFailed(page, new Promise(() => {}))).rejects.toThrow('Out of credits');

		// The failure is reported as a console error; it is the expected outcome here.
		expect(problems.take().join('\n')).toContain('Out of credits');
	});
});
