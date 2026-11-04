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
use Symfony\Component\Console\Style\SymfonyStyle;

defined('_JEXEC') || die;

/**
 * CLI command to edit an image using AI
 *
 * @since  2.0.0
 */
class ImageEdit extends AbstractCommand
{
	use CliTranslateTrait;

	protected static $defaultName = 'aitiny:image:edit';

	/**
	 * @inheritDoc
	 */
	protected function configure(): void
	{
		$this->addOption(
			'in-place', 'i', InputOption::VALUE_NONE, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_OPT_INPLACE'), null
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
			'inputFile', InputOption::VALUE_REQUIRED, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_ARG_INPUTFILE')
		);
		$this->addArgument(
			'prompt', InputOption::VALUE_REQUIRED, $this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_GENERATE_ARG_PROMPT')
		);

		$this->setDescription($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_DESC'));
		$this->setHelp($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_HELP'));
	}

	/**
	 * @inheritDoc
	 */
	protected function doExecute(InputInterface $input, OutputInterface $output): int
	{
		$ioStyle = new SymfonyStyle($input, $output);

		Logger::setCliOutput($output);

		if (JDEBUG)
		{
			Logger::setCliEchoLevelFromVerbosity($output->getVerbosity());
		}

		// Read command-line options and arguments.
		$format     = strtolower($input->getOption('format') ?: 'png');
		$format     = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
		$style      = $input->getOption('style') ?: null;
		$size       = $input->getOption('size') ?: null;
		$aspect     = $input->getOption('aspect') ?: null;
		$outputType = $input->getOption('output') ?: 'none';
		$inPlace    = $input->getOption('in-place') ?? false;
		$inputFile  = $input->getArgument('inputFile');
		$prompt     = $input->getArgument('prompt');

		// Were we given a file, a media URI, or a URL?
		$isFile     = false;
		$isMediaUri = false;
		$isURL      = false;

		if (str_contains($inputFile, '://'))
		{
			$isURL = true;
		}
		elseif (str_contains($inputFile, ':') && !str_contains($inputFile, ':\\') && !str_starts_with($inputFile, '/'))
		{
			$isMediaUri = true;
		}
		else
		{
			$isFile = true;
		}

		// Make sure we are not asked to edit an image URL in-place.
		if ($isURL && $inPlace)
		{
			$ioStyle->error($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_ERR_CANNOT_INPLACE'));

			return 127;
		}

		// Make sure we are not asked to edit an image in-place AND return an output type.
		if ($inPlace && $outputType !== 'none')
		{
			$ioStyle->error($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_ERR_CANNOT_INPLACE_AND_OUTPUT'));

			return 128;
		}

		// Load the image data
		if ($isFile || $isURL)
		{
			$imageData = @file_get_contents($inputFile);
		}
		else
		{
			$mpHelper  = new MediaProviderHelper(Factory::getApplication());
			$mediaInfo = $mpHelper->splitMediaPath($inputFile);
			$adapter   = $mpHelper->getAdapter($mediaInfo['adapter']);
			$resource  = $adapter->getResource($mediaInfo['path']);
			$imageData = stream_get_contents($resource);
			@fclose($resource);
		}

		if ($imageData === false)
		{
			$ioStyle->error($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_ERR_CANNOT_READ'));

			return 1;
		}

		// Edit the image
		$filename      = hash('sha256', $prompt) . '.' . $format;
		$params        = Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
		$factory       = new ImageServiceFactory();
		$serviceConfig = AIImageConfig::fromPlugin($params)
			->withStyle($style)
			->withSize($size)
			->withAspectRatio($aspect);
		$aiService     = $factory->get($params->get('image_service', 'Imagen'), $serviceConfig);
		$imageData     = $aiService->imageToImage($prompt, [$imageData]);

		if ($inPlace)
		{
			if ($isFile)
			{
				file_put_contents($inputFile, $imageData);
			}
			else
			{
				ImageOperations::saveImage($imageData, $inputFile);
			}

			$ioStyle->success($this->translate('PLG_SYSTEM_AITINY_CLI_IMAGE_EDIT_MSG_EDITED_IN_PLACE'));

			return 0;
		}
		else
		{
			$mediaUri        = ImageOperations::makeMediaURI($filename);
			$actualMediaPath = ImageOperations::saveImage($imageData, $mediaUri);
		}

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