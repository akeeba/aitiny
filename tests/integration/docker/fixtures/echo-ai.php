<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * A dummy OpenAI-compatible Chat Completions endpoint for the E2E tests: it replies with the last user message it was
 * sent, verbatim. Lets a test see exactly what AITiny sent to the AI service, and exercise the interface, for free.
 * Development only: it lives in the test fixtures and is never part of the package.
 *
 * Tests copy it into the throwaway site's web root and point the Custom service at http://web/echo-ai.php/ (AITiny
 * appends chat/completions, which arrives as PATH_INFO).
 *
 * It checks the request the way OpenAI does, no stricter: an unknown field, or a known one of the wrong type, gets
 * OpenAI's HTTP 400 error naming the field, never its value (a value may hold an API key). So does a request without
 * an API key (HTTP 401).
 *
 * Replies:
 * - A request with "stream": true gets the reply as Server-Sent Events: chat.completion.chunk deltas, then [DONE].
 * - A request with a json_schema response_format ({name, schema}, as OpenAI requires) gets a JSON object with every
 *   property of the schema: strings are the echoed text, other types an empty value of that type.
 *
 * More modes, chosen by the first PATH_INFO segment:
 * - http://web/echo-ai.php/all/ replies with ALL the user messages, in order, separated by a line of five dashes.
 * - http://web/echo-ai.php/tag/ puts "[echo] " before the reply: it still carries the text sent, but differs from it, so
 *   a test can see the reply replace that text (actions such as Generate and Proofread send the article text alone).
 * - http://web/echo-ai.php/fail/ fails with HTTP 500, like an AI service having an outage.
 */

$segments = explode('/', trim($_SERVER['PATH_INFO'] ?? '', '/'));
$mode     = in_array($segments[0], ['all', 'fail', 'tag'], true) ? array_shift($segments) : '';
$path     = implode('/', $segments);

/**
 * Sends an OpenAI-style error and stops. The message names fields, never values.
 */
function fail(int $status, string $message, ?string $param = null, string $type = 'invalid_request_error'): never
{
	http_response_code($status);
	header('Content-Type: application/json');

	echo json_encode(['error' => ['message' => $message, 'type' => $type, 'param' => $param, 'code' => null]]);

	exit;
}

if ($mode === 'fail')
{
	fail(500, 'Echo stub: simulated outage', null, 'server_error');
}

if (!preg_match('/^Bearer\s+\S/', $_SERVER['HTTP_AUTHORIZATION'] ?? ''))
{
	fail(401, 'You didn\'t provide an API key. You need to provide your API key in an Authorization header using Bearer auth.');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === 'models')
{
	header('Content-Type: application/json');

	echo json_encode(['object' => 'list', 'data' => [['id' => 'echo', 'object' => 'model', 'owned_by' => 'echo']]]);

	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $path !== 'chat/completions')
{
	fail(404, sprintf('Unknown request URL: %s /%s.', $_SERVER['REQUEST_METHOD'], $path));
}

try
{
	$request = json_decode(file_get_contents('php://input') ?: '', true, flags: JSON_THROW_ON_ERROR);
}
catch (JsonException)
{
	fail(400, 'We could not parse the JSON body of your request.');
}

if (!is_array($request) || array_is_list($request))
{
	fail(400, 'The request body must be a JSON object.');
}

// ---------------------------------------------------------------------------------------------------------------------
// Request shape
// ---------------------------------------------------------------------------------------------------------------------

$isNumber = fn($v) => is_int($v) || is_float($v);
$isObject = fn($v) => is_array($v) && ($v === [] || !array_is_list($v));
$isList   = fn($v) => is_array($v) && array_is_list($v);

/**
 * The Chat Completions request fields, each with its check. Fields AITiny never sends are accepted with no check.
 */
$fields = [
	'model'                 => fn($v) => is_string($v) && $v !== '',
	'messages'              => fn($v) => $isList($v) && $v !== [],
	'n'                     => fn($v) => is_int($v) && $v >= 1 && $v <= 128,
	'stream'                => fn($v) => is_bool($v) || $v === null,
	'temperature'           => fn($v) => $isNumber($v) && $v >= 0 && $v <= 2,
	'top_p'                 => fn($v) => $isNumber($v) && $v >= 0 && $v <= 1,
	'max_completion_tokens' => fn($v) => is_int($v) && $v >= 1,
	'max_tokens'            => fn($v) => is_int($v) && $v >= 1,
	'response_format'       => fn($v) => $isObject($v),
	'audio'                 => null, 'frequency_penalty' => null, 'logit_bias' => null, 'logprobs' => null,
	'metadata'              => null, 'modalities' => null, 'parallel_tool_calls' => null, 'prediction' => null,
	'presence_penalty'      => null, 'prompt_cache_key' => null, 'reasoning_effort' => null, 'safety_identifier' => null,
	'seed'                  => null, 'service_tier' => null, 'stop' => null, 'store' => null, 'stream_options' => null,
	'tool_choice'           => null, 'tools' => null, 'top_logprobs' => null, 'user' => null, 'verbosity' => null,
	'web_search_options'    => null,
];

foreach ($request as $field => $value)
{
	if (!array_key_exists($field, $fields))
	{
		fail(400, sprintf('Unrecognized request argument supplied: %s', $field), $field);
	}

	if ($fields[$field] !== null && !$fields[$field]($value))
	{
		fail(400, sprintf('Invalid value for \'%s\'.', $field), $field);
	}
}

foreach (['model', 'messages'] as $field)
{
	if (!isset($request[$field]))
	{
		fail(400, sprintf('Missing required parameter: \'%s\'.', $field), $field);
	}
}

/**
 * Content part types, each with its check.
 */
$parts = [
	'text'        => fn($p) => is_string($p['text'] ?? null),
	'image_url'   => fn($p) => $isObject($p['image_url'] ?? null) && is_string($p['image_url']['url'] ?? null)
		&& preg_match('#^(https?://|data:image/[a-z+.-]+;base64,)#', $p['image_url']['url']),
	'input_audio' => fn($p) => $isObject($p['input_audio'] ?? null) && is_string($p['input_audio']['data'] ?? null)
		&& is_string($p['input_audio']['format'] ?? null),
	'file'        => fn($p) => $isObject($p['file'] ?? null),
];

foreach ($request['messages'] as $i => $message)
{
	$where = sprintf('messages[%d]', $i);

	if (!$isObject($message))
	{
		fail(400, sprintf('Invalid type for \'%s\': expected an object.', $where), $where);
	}

	if (!in_array($message['role'] ?? null, ['developer', 'system', 'user', 'assistant', 'tool'], true))
	{
		fail(400, sprintf('Invalid value for \'%s.role\'.', $where), $where . '.role');
	}

	$content = $message['content'] ?? null;

	if (is_string($content))
	{
		continue;
	}

	if (!$isList($content) || $content === [])
	{
		fail(400, sprintf('Invalid type for \'%s.content\': expected a string or an array of content parts.', $where), $where . '.content');
	}

	foreach ($content as $j => $part)
	{
		$partWhere = sprintf('%s.content[%d]', $where, $j);
		$type      = is_array($part) ? ($part['type'] ?? null) : null;

		if (!is_string($type) || !isset($parts[$type]))
		{
			fail(400, sprintf('Invalid value for \'%s.type\'.', $partWhere), $partWhere . '.type');
		}

		if (!$parts[$type]($part))
		{
			fail(400, sprintf('Invalid content part \'%s\' of type %s.', $partWhere, $type), $partWhere);
		}
	}
}

$format = $request['response_format'] ?? null;

if ($format !== null)
{
	if (!in_array($format['type'] ?? null, ['text', 'json_object', 'json_schema'], true))
	{
		fail(400, 'Invalid value for \'response_format.type\'.', 'response_format.type');
	}

	if ($format['type'] === 'json_schema')
	{
		// OpenAI's shape: {name, description?, schema?, strict?}, where name is required.
		$jsonSchema = $format['json_schema'] ?? null;

		if (!$isObject($jsonSchema))
		{
			fail(400, 'Missing required parameter: \'response_format.json_schema\'.', 'response_format.json_schema');
		}

		foreach (array_keys($jsonSchema) as $field)
		{
			if (!in_array($field, ['name', 'description', 'schema', 'strict'], true))
			{
				fail(400, sprintf('Unrecognized request argument supplied: response_format.json_schema.%s', $field), 'response_format.json_schema.' . $field);
			}
		}

		if (!isset($jsonSchema['name']))
		{
			fail(400, 'Missing required parameter: \'response_format.json_schema.name\'.', 'response_format.json_schema.name');
		}

		$checks = [
			'name'        => fn($v) => is_string($v) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $v),
			'description' => fn($v) => is_string($v),
			'schema'      => fn($v) => $isObject($v),
			'strict'      => fn($v) => is_bool($v) || $v === null,
		];

		foreach ($checks as $field => $check)
		{
			if (array_key_exists($field, $jsonSchema) && !$check($jsonSchema[$field]))
			{
				fail(400, sprintf('Invalid value for \'response_format.json_schema.%s\'.', $field), 'response_format.json_schema.' . $field);
			}
		}
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// Reply
// ---------------------------------------------------------------------------------------------------------------------

$contents = [];

foreach (array_reverse($request['messages']) as $message)
{
	if ($message['role'] !== 'user')
	{
		continue;
	}

	// A message's content is a string, or an array of parts (text, images).
	$contents[] = is_array($message['content'])
		? implode("\n", array_column(array_filter($message['content'], fn($part) => $part['type'] === 'text'), 'text'))
		: $message['content'];

	if ($mode !== 'all')
	{
		break;
	}
}

$content = implode("\n-----\n", array_reverse($contents));

if ($mode === 'tag')
{
	$content = '[echo] ' . $content;
}

// A structured reply: every property of the schema.
if (($format['type'] ?? '') === 'json_schema')
{
	$schema = $format['json_schema']['schema'] ?? [];
	$object = [];

	foreach ($schema['properties'] ?? [] as $property => $definition)
	{
		$object[$property] = match ($definition['type'] ?? 'string')
		{
			'string' => $content,
			'number', 'integer' => 0,
			'boolean' => false,
			'array' => [],
			default => new stdClass(),
		};
	}

	$content = json_encode((object) $object);
}
elseif (($format['type'] ?? '') === 'json_object')
{
	$content = json_encode(['reply' => $content]);
}

$model = $request['model'];

if (($request['stream'] ?? false) !== true)
{
	header('Content-Type: application/json');

	echo json_encode(
		[
			'id'      => 'echo',
			'object'  => 'chat.completion',
			'created' => time(),
			'model'   => $model,
			'choices' => [
				[
					'index'         => 0,
					'message'       => ['role' => 'assistant', 'content' => $content],
					'finish_reason' => 'stop',
				],
			],
		]
	);

	exit;
}

// Streaming: a role chunk, the text in word-sized deltas, a finish chunk, then [DONE]; as OpenAI sends them.
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache');

$chunk = fn(array $delta, ?string $finish = null) => 'data: ' . json_encode(
		[
			'id'      => 'echo',
			'object'  => 'chat.completion.chunk',
			'created' => time(),
			'model'   => $model,
			'choices' => [['index' => 0, 'delta' => (object) $delta, 'finish_reason' => $finish]],
		]
	) . "\n\n";

echo $chunk(['role' => 'assistant', 'content' => '']);

foreach (preg_split('/(?<=\s)/u', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $piece)
{
	echo $chunk(['content' => $piece]);

	flush();
}

echo $chunk([], 'stop');
echo "data: [DONE]\n\n";
