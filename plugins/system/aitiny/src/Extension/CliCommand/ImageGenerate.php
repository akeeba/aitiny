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
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\Console\Command\AbstractCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

defined('_JEXEC') || die;

/**
 * CLI command to generate an image using AI
 *
 * @since  2.0.0
 */
class ImageGenerate extends AbstractCommand
{
	use CliTranslateTrait;

	protected static $defaultName = 'aitiny:image:generate';

	/**
	 * @inheritDoc
	 */
	protected function configure(): void
	{
		$this->addOption(
			'filename', 'f', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_FILENAME'),
			null
		);
		$this->addOption(
			'format', 'm', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_FORMAT'),
			null
		);
		$this->addOption(
			'output', 'o', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_OUTPUT'), null
		);
		$this->addOption(
			'style', 's', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_STYLE'), null
		);
		$this->addOption(
			'size', 'z', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_SIZE'), null
		);
		$this->addOption(
			'aspect', 'a', InputOption::VALUE_OPTIONAL, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_OPT_ASPECT'), null
		);
		$this->addArgument(
			'prompt', InputOption::VALUE_REQUIRED, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_ARG_PROMPT')
		);

		$this->setDescription($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_DESC'));
		$this->setHelp($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_HELP'));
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

		$format          = strtolower($input->getOption('format') ?: 'png');
		$format          = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
		$outputType      = $input->getOption('output') ?: 'mediauri';
		$style           = $input->getOption('style') ?: null;
		$size            = $input->getOption('size') ?: null;
		$aspect          = $input->getOption('aspect') ?: null;
		$prompt          = $input->getArgument('prompt');
		$filename        = $input->getOption('filename') ?: (hash('sha256', $prompt) . '.' . $format);
		$params          = Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
		$factory         = new ImageServiceFactory();
		$serviceConfig   = AIImageConfig::fromPlugin($params)
			->withStyle($style)
			->withSize($size)
			->withAspectRatio($aspect);
		$aiService       = $factory->get($params->get('image_service', 'Imagen'), $serviceConfig);
		$imageData       = $aiService->textToImage($prompt);
		$mediaUri        = ImageOperations::makeMediaURI($filename);
		$actualMediaPath = ImageOperations::saveImage($imageData, $mediaUri);

		switch ($outputType)
		{
			case 'mediauri':
			default:
				$output->writeln($actualMediaPath);
				break;

			case 'url':
				$mph      = new MediaProviderHelper(Factory::getApplication());
				$pathInfo = $mph->splitMediaPath($actualMediaPath);
				$adapter  = $mph->getAdapter($pathInfo['adapter']);
				$output->writeln($adapter->getUrl($pathInfo['path']));
				break;

			case 'imagebase64':
				$output->write(base64_encode($imageData));
				break;

			case 'image':
				$output->write($imageData);
				break;
		}

		return 0;
	}
}