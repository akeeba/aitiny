<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Runs on the HOST. Prints the AITiny parameters every E2E run starts from, as JSON, for merge-params.php.
 *
 * It mimics a site whose administrator opened the plugin options once and saved them: the prompt fields then hold
 * the default prompts from defaults.json (the form fills them in; the installer stores them empty). Without that,
 * an untouched install hits bug #42 (empty system prompt => TypeError) on every request. No secrets here: the
 * provider settings are applied separately, per provider.
 */

$defaults = json_decode(file_get_contents(__DIR__ . '/../../../../plugins/system/aitiny/src/defaults.json'), true, flags: JSON_THROW_ON_ERROR);

$params = [
	'system_prompt'         => $defaults['system']['prompt'],
	// No token limit: reasoning models spend part of the limit thinking and return nothing if it is too low.
	'max_completion_tokens' => 0,
	'temperature'           => 0.7,
	'top_p'                 => 0.95,
	'stream'                => 0,
	'logging'               => 0,
	// The cheapest image settings: fewer pixels, fewer cents.
	'image_show'            => 1,
	'image_size'            => 'small',
	'image_aspect'          => '1:1',
	'image_style'           => '',
	'image_sampler'         => 'Euler',
	'image_steps'           => 20,
	'image_cfg_scale'       => 7,
	'image_adapter'         => 'local-images',
	'image_subdirectory'    => 'aitiny',
	'image_format'          => 'png',
	// The custom tool under test. Joomla stores a multiple subform as an object keyed by row key.
	'customactions'         => [
		'customactions0' => [
			'title'                 => 'Translate To Greek',
			'show'                  => 1,
			'shortcut'              => '',
			'icon'                  => 'fa-language',
			'model'                 => '',
			'system_prompt'         => 'Translate this text to Greek. Reply with the translation only.',
			'override_system'       => 1,
			'tone'                  => 'none',
			'max_completion_tokens' => 0,
			'temperature'           => 0.3,
			'top_p'                 => 0.95,
			'accesslevel'           => 6,
		],
	],
];

foreach (['gen', 'proofread', 'friendly', 'professional', 'concise', 'metagen'] as $useCase)
{
	$params[$useCase . '_system_prompt'] = $defaults['actions'][$useCase]['prompt'];
	$params[$useCase . '_show']          = 1;
}

$params['alt_show']    = 1;
$params['custom_show'] = 1;

echo json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
