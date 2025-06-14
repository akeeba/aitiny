<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') or die;

/**
 * A trait to validate the format of date and date/time filter strings.
 *
 * @since  1.0.0
 */
trait ModelFilterDateTimeTrait
{
	/**
	 * Validate the date filter string. Returns empty string on failed validation.
	 *
	 * @param   string|null  $date  The date filter string to validate.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	protected function filterDate(?string $date): string
	{
		if (empty(trim($date ?? '')))
		{
			return '';
		}

		$date = trim($date);

		if (!preg_match('/^\d{1,4}-\d{1,2}-\d{2,4}$/', $date))
		{
			return '';
		}

		return $date;
	}

	/**
	 * Filters and validates the given date-time string. Returns an empty string if invalid.
	 *
	 * @param   string|null  $date  The date-time string to filter and validate. Can be null.
	 *
	 * @return  string  The validated and filtered date-time string or an empty string if invalid.
	 * @since   1.0.0
	 */
	protected function filterDateTime(?string $date): string
	{
		if (empty(trim($date ?? '')))
		{
			return '';
		}

		$date = trim($date);

		if (!preg_match('/^\d{1,4}(\/|-)\d{1,2}(\/|-)\d{2,4}([[:space:]]|T){0,}(\d{1,2}:\d{1,2}(:\d{1,2}){0,1}){0,1}(\.\d{1,6}){0,1}((\+|-)\d\d:\d\d)$/', $date))
		{
			return '';
		}

		return $date;
	}

}