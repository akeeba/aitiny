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
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Console\Command\AbstractCommand;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

defined('_JEXEC') || die;

class ImageGenerate extends AbstractCommand
{
	protected static $defaultName = 'aitiny:image:generate';

	/**
	 * @inheritDoc
	 */
	protected function configure(): void
	{
		$this->addOption('filename', 'f', InputOption::VALUE_OPTIONAL, 'The filename for the generated image.', null);
		$this->addOption(
			'output', 'o', InputOption::VALUE_OPTIONAL, 'What to output: mediauri (default), url, image, or imagebase64.', null
		);
		$this->addArgument('prompt', InputOption::VALUE_REQUIRED, 'The prompt used to generate image.');

		$this->setDescription('Generates an image using AI.');
		$this->setHelp(
			'<info>%command.name%</info> uses AI to generate an image.\nUsage: <info>php %command.full_name%</info>'
		);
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

		$outputType      = $input->getOption('output') ?: 'mediauri';
		$prompt          = $input->getArgument('prompt');
		$filename        = $input->getOption('filename') ?: (hash('sha256', $prompt) . '.png');
		$params          = Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
		$factory         = new ImageServiceFactory();
		$serviceConfig   = AIImageConfig::fromPlugin($params);
		$aiService       = $factory->get($params->set('image_service', 'Imagen'), $serviceConfig);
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