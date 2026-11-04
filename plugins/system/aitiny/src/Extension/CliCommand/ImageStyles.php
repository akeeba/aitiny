<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\CliCommand;

use Akeeba\Plugin\System\AITiny\Extension\Helper\CliTranslateTrait;
use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\Console\Command\AbstractCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

defined('_JEXEC') || die;

/**
 * CLI command to list AI image generation styles
 *
 * @since  2.0.0
 */
class ImageStyles extends AbstractCommand
{
	use CliTranslateTrait;

	protected static $defaultName = 'aitiny:image:styles';

	/**
	 * @inheritDoc
	 */
	protected function configure(): void
	{
		$this->setDescription($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_DESC'));
		$this->setHelp($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_HELP'));
	}

	/**
	 * @inheritDoc
	 */
	protected function doExecute(InputInterface $input, OutputInterface $output): int
	{
		Logger::setCliOutput($output);

		if (JDEBUG)
		{
			Logger::setCliEchoLevelFromVerbosity($output->getVerbosity());
		}

		$data = [];

		foreach (ImageStyle::getStyleLabels() as $k => $v)
		{
			$data[] = [$k, $v];
		}

		$ioStyle = new SymfonyStyle($input, $output);
		$ioStyle->table(
			[
				$this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_LBL_STYLE'),
				$this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_LBL_DESCRIPTION')
			],
			$data
		);

		return 0;
	}
}