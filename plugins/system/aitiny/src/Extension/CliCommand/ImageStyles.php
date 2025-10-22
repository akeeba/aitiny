<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\CliCommand;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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
	protected static $defaultName = 'aitiny:image:styles';

	/**
	 * @inheritDoc
	 */
	protected function configure(): void
	{
		$this->setDescription(Text::_('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_DESC'));
		$this->setHelp(Text::_('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_HELP'));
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
				Text::_('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_LBL_STYLE'),
				Text::_('PLG_SYSTEM_AITINY_CLI_IMAGE_STYLES_LBL_DESCRIPTION')
			],
			$data
		);

		return 0;
	}
}