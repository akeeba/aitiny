<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * A stand-in OpenAI-compatible chat completions endpoint for the E2E tests: it replies with the last user message it
 * was sent, verbatim. Lets a test see exactly what AITiny sent to the AI service, for free.
 *
 * Tests copy it into the throwaway site's web root and point the Custom service at http://web/echo-ai.php/ (AITiny
 * appends chat/completions, which arrives as PATH_INFO).
 *
 * Two more modes, chosen by the first PATH_INFO segment:
 * - http://web/echo-ai.php/all/ replies with ALL the user messages, in order, separated by a line of five dashes.
 * - http://web/echo-ai.php/fail/ fails with HTTP 500, like an AI service having an outage.
 */

$mode = explode('/', trim($_SERVER['PATH_INFO'] ?? '', '/'))[0];

if ($mode === 'fail')
{
	http_response_code(500);
	header('Content-Type: application/json');

	echo json_encode(['error' => ['message' => 'Echo stub: simulated outage']]);

	return;
}

$request  = json_decode(file_get_contents('php://input') ?: '', true);
$contents = [];

foreach (array_reverse($request['messages'] ?? []) as $message)
{
	if (($message['role'] ?? '') !== 'user')
	{
		continue;
	}

	// A message's content is a string, or an array of parts (text, images).
	$contents[] = is_array($message['content'])
		? implode("\n", array_column(array_filter($message['content'], fn($part) => ($part['type'] ?? '') === 'text'), 'text'))
		: (string) $message['content'];

	if ($mode !== 'all')
	{
		break;
	}
}

$content = implode("\n-----\n", array_reverse($contents));

header('Content-Type: application/json');

echo json_encode(
	[
		'id'      => 'echo',
		'object'  => 'chat.completion',
		'model'   => $request['model'] ?? 'echo',
		'choices' => [
			[
				'index'         => 0,
				'message'       => ['role' => 'assistant', 'content' => $content],
				'finish_reason' => 'stop',
			],
		],
	]
);
