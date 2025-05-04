<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService\Custom;

use Akeeba\Plugin\System\AITiny\AIService\AbstractOpenAICompatService;

class Service extends AbstractOpenAICompatService
{
	/** @inheritDoc */
	protected function filterModels(array $model): bool
	{
		if (!isset($model['status']) || ($model['status'] ?? '') === 'downloaded')
		{
			return true;
		}

		return false;
	}
}