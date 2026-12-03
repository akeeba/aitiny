<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * A dummy Black Forest Labs (Flux) image API for the E2E tests: it generates and edits images for free, and always
 * returns the same picture. Development only: it lives in the test fixtures and is never part of the package.
 *
 * Flux is AITiny's only image service with a configurable endpoint which can also edit images. AITiny always talks to
 * it as https://<image_flux_endpoint>/v1/<model>, so run.sh serves the site over HTTPS as well, as flux-dummy.test (a
 * network alias of the web container, with a throwaway certificate added to Joomla's CA bundle). Tests copy this file
 * into the site's web root and set image_flux_endpoint to flux-dummy.test/flux-ai.php: AITiny does not check it
 * against the options list, and the path after the host survives.
 *
 * It works like the real API:
 * 1. POST /v1/<model> checks the request and answers {id, polling_url}.
 * 2. GET  <polling_url> answers {status: "Pending"} for the first half second, then {status: "Ready", result: {sample}}.
 * 3. GET  <sample> is the image itself. It is served over plain HTTP, as http://web/…: AITiny downloads it with
 *    file_get_contents(), which trusts the system CA store, not Joomla's bundle (and the real samples come from
 *    another host, too).
 *
 * The request is checked the way BFL does, no stricter: an unknown field, a known one of the wrong type or out of
 * range, or a reference image which is not an image, gets FastAPI's HTTP 422 naming the field, never its value. A
 * request without an API key (x-key) gets HTTP 403.
 *
 * One more mode, chosen by the first PATH_INFO segment: flux-dummy.test/flux-ai.php/fail fails every generation
 * request with HTTP 500, like an AI service having an outage.
 */

$segments = explode('/', trim($_SERVER['PATH_INFO'] ?? '', '/'));
$mode     = in_array($segments[0], ['fail'], true) ? array_shift($segments) : '';
$path     = implode('/', $segments);
$self     = $_SERVER['SCRIPT_NAME'] . ($mode === '' ? '' : '/' . $mode);

/**
 * Sends a FastAPI-style error and stops. Never puts a value in the message.
 */
function fail(int $status, string|array $detail): never
{
	http_response_code($status);
	header('Content-Type: application/json');

	echo json_encode(['detail' => $detail]);

	exit;
}

/**
 * A FastAPI validation error (HTTP 422) for one field of the request body.
 */
function invalid(string $field, string $message, string $type = 'value_error'): never
{
	fail(422, [['loc' => ['body', $field], 'msg' => $message, 'type' => $type]]);
}

/**
 * The image every request gets: the same picture each time, drawn rather than stored, big enough to be a real image.
 */
function picture(string $format): string
{
	$image = imagecreatetruecolor(256, 256);

	for ($y = 0; $y < 256; $y++)
	{
		for ($x = 0; $x < 256; $x++)
		{
			imagesetpixel($image, $x, $y, imagecolorallocate($image, $x, $y, ($x * $y) % 256));
		}
	}

	ob_start();

	$format === 'jpeg' ? imagejpeg($image, null, 90) : imagepng($image);

	return ob_get_clean();
}

// The image itself (step 3). The id carries the format, so the reply matches the output_format asked for.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('#^sample/[0-9a-f]+-\d+-(png|jpeg)$#', $path, $matches))
{
	header('Content-Type: image/' . $matches[1]);

	echo picture($matches[1]);

	exit;
}

if (trim($_SERVER['HTTP_X_KEY'] ?? '') === '')
{
	fail(403, 'Not authenticated');
}

// Polling (step 2). The id carries the time the task was created at.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === 'v1/get_result')
{
	$id = (string) ($_GET['id'] ?? '');

	header('Content-Type: application/json');

	if (!preg_match('#^[0-9a-f]+-(\d+)-(png|jpeg)$#', $id, $matches))
	{
		echo json_encode(['id' => $id, 'status' => 'Task not found']);

		exit;
	}

	if (microtime(true) * 1000 - (int) $matches[1] < 500)
	{
		echo json_encode(['id' => $id, 'status' => 'Pending', 'result' => null, 'progress' => 0.5]);

		exit;
	}

	echo json_encode(
		[
			'id'       => $id,
			'status'   => 'Ready',
			'result'   => ['sample' => 'http://web' . $self . '/sample/' . $id, 'prompt' => '', 'seed' => 1],
			'progress' => 1,
		]
	);

	exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// Generation and editing (step 1)
// ---------------------------------------------------------------------------------------------------------------------

$model = $segments[1] ?? '';
$flux3 = ['flux-3-image', 'flux-3-image-klein'];
$older = [
	'flux-2-max', 'flux-2-pro', 'flux-2-flex', 'flux-2-klein-4b', 'flux-2-klein-9b', 'flux-kontext-max',
	'flux-kontext-pro', 'flux-pro-1.1-ultra', 'flux-pro-1.1', 'flux-dev',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($segments[0] ?? '') !== 'v1' || count($segments) !== 2
	|| !in_array($model, [...$flux3, ...$older], true))
{
	fail(404, 'Not Found');
}

if ($mode === 'fail')
{
	fail(500, 'Flux dummy: simulated outage');
}

if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json'))
{
	fail(422, [['loc' => ['body'], 'msg' => 'Input should be a valid dictionary or object', 'type' => 'model_attributes_type']]);
}

$request = json_decode(file_get_contents('php://input') ?: '', true);

if (!is_array($request) || ($request !== [] && array_is_list($request)))
{
	fail(422, [['loc' => ['body'], 'msg' => 'Input should be a valid dictionary or object', 'type' => 'model_attributes_type']]);
}

$isImage = function ($value): bool {
	$data = is_string($value) ? base64_decode($value, true) : false;

	return $data !== false && $data !== '' && @getimagesizefromstring($data) !== false;
};

$aspect = fn($v) => in_array($v, ['1:1', '3:4', '4:3', '2:3', '3:2', '9:16', '16:9', '21:9', '9:21'], true);
$side   = fn(int $min, int $max, int $multiple) => fn($v) => is_int($v) && $v >= $min && $v <= $max && $v % $multiple === 0;

/**
 * Each model's request fields, with their checks. FLUX 3 rejects any field it does not define; Klein alone takes an
 * output_format, and only the full model a resolution of match_input.
 */
if (in_array($model, $flux3, true))
{
	$klein  = $model === 'flux-3-image-klein';
	$fields = [
		'prompt'           => fn($v) => is_string($v) && trim($v) !== '',
		'aspect_ratio'     => $aspect,
		'resolution'       => fn($v) => in_array($v, $klein ? ['768sq', '1k', '2k'] : ['768sq', '1k', '2k', 'match_input'], true),
		'images'           => fn($v) => is_array($v) && array_is_list($v) && count($v) >= 1 && count($v) <= 4,
		'seed'             => fn($v) => is_int($v),
		'safety_tolerance' => fn($v) => is_int($v) && $v >= 0 && $v <= 2,
		'webhook_url'      => fn($v) => is_string($v),
		'webhook_secret'   => fn($v) => is_string($v),
	];

	if ($klein)
	{
		$fields['output_format'] = fn($v) => in_array($v, ['jpeg', 'png'], true);
	}
}
else
{
	$fields = [
		'prompt'            => fn($v) => is_string($v) && trim($v) !== '',
		'prompt_upsampling' => fn($v) => is_bool($v),
		'safety_tolerance'  => fn($v) => is_int($v) && $v >= 0 && $v <= 6,
		'output_format'     => fn($v) => in_array($v, ['jpeg', 'png'], true),
		'seed'              => fn($v) => is_int($v),
		'webhook_url'       => fn($v) => is_string($v),
		'webhook_secret'    => fn($v) => is_string($v),
	];

	// Image dimensions: the models with a fixed frame take an aspect ratio, the others a width and height.
	if (in_array($model, ['flux-kontext-max', 'flux-kontext-pro', 'flux-pro-1.1-ultra'], true))
	{
		$fields['aspect_ratio'] = $aspect;
	}
	elseif (str_starts_with($model, 'flux-2-'))
	{
		$fields['width']  = $side(64, 2048, 16);
		$fields['height'] = $side(64, 2048, 16);
	}
	else
	{
		$fields['width']  = $side(256, 1440, 32);
		$fields['height'] = $side(256, 1440, 32);
	}

	// Kontext and FLUX.2 edit images; the FLUX.1 models generate only.
	if (!in_array($model, ['flux-pro-1.1-ultra', 'flux-pro-1.1', 'flux-dev'], true))
	{
		$fields['input_image'] = $isImage;
	}
}

foreach ($request as $field => $value)
{
	if (!isset($fields[$field]))
	{
		invalid($field, 'Extra inputs are not permitted', 'extra_forbidden');
	}

	if (!$fields[$field]($value))
	{
		invalid($field, 'Input is not valid for this field');
	}
}

if (!isset($request['prompt']))
{
	invalid('prompt', 'Field required', 'missing');
}

foreach ($request['images'] ?? [] as $i => $image)
{
	if (!$isImage($image))
	{
		fail(422, [['loc' => ['body', 'images', $i], 'msg' => 'Input is not a base64-encoded image', 'type' => 'value_error']]);
	}
}

$id = sprintf('%s-%d-%s', bin2hex(random_bytes(8)), (int) (microtime(true) * 1000), $request['output_format'] ?? 'png');

header('Content-Type: application/json');

echo json_encode(
	[
		'id'          => $id,
		'polling_url' => 'https://' . $_SERVER['HTTP_HOST'] . $self . '/v1/get_result?id=' . $id,
		'cost'        => 0,
	]
);
