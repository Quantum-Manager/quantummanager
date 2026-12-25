<?php

namespace Joomla\Component\QuantumManager\Administrator\Field;

/**
 * @package    quantummanager
 * @author     Dmitry Tsymbal <cymbal@delo-design.ru>
 * @copyright  Copyright © 2019 Delo Design & NorrNext. All rights reserved.
 * @license    GNU General Public License version 3 or later; see license.txt
 * @link       https://www.norrnext.com
 */

defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\FileLayout;
use Joomla\Component\QuantumManager\Administrator\Helper\QuantummanagerHelper;
use Joomla\Component\QuantumManager\Administrator\Helper\QuantummanagerLibsHelper;

class QuantumviewfilesField extends QuantumbaseField
{

	protected $type = 'Quantumviewfiles';

	protected $layout = 'quantumviewfiles';

	protected string $metafile = '1';

	protected string $watermark = '0';

	protected string $folderdblclick = '0';

	protected string $help = '1';

	protected string $previewsfolder = '1';

	protected string $previewsfolderopen = '1';

	protected array $previewslist = [];

	protected string $directory = '';

	protected string $onlyfiles = '0';

	protected function getLayoutPaths(): array
	{
		return array_merge(parent::getLayoutPaths(), [
			JPATH_ROOT . '/administrator/components/com_quantummanager/layouts/fields',
		]);
	}

	protected function getLayoutData(): array
	{

		return array_merge(parent::getLayoutData(),
			[
				'directory'          => $this->directory,
				'onlyfiles'          => $this->onlyfiles,
				'metafile'           => $this->metafile,
				'watermark'          => $this->watermark,
				'help'               => $this->help,
				'folderdblclick'     => $this->folderdblclick,
				'previewsfolder'     => $this->previewsfolder,
				'previewsfolderopen' => $this->previewsfolderopen,
				'previewslist'       => $this->previewslist,
				'hash'               => md5(QuantummanagerHelper::preparePath($this->directory)),
				'cssClass'           => $this->cssClass,
				'quantumVersion'     => QuantummanagerHelper::getVersion(),
			]
		);
	}

	public function getInput(): string
	{
		try
		{

			$this->__set('standalone', $this->getAttribute('standalone', true));
			$this->__set('cssClass', $this->getAttribute('cssClass', ''));
			$this->__set('metafile', $this->getAttribute('metafile', '1'));
			$this->__set('watermark', $this->getAttribute('watermark', '0'));
			$this->__set('folderdblclick', $this->getAttribute('folderdblclick', QuantummanagerHelper::getParamsComponentValue('folderdblclick', '0')));
			$this->__set('help', $this->getAttribute('help', '1'));
			$this->__set('previewsfolder', $this->getAttribute('previewsfolderopen', QuantummanagerHelper::getParamsComponentValue('previewsfolder', '1')));
			$this->__set('previewsfolderopen', $this->getAttribute('previewsfolderopen', QuantummanagerHelper::getParamsComponentValue('previewsfolderopen', '1')));
			$this->__set('previewslist', (array)$this->getAttribute('previewslist', QuantummanagerHelper::getParamsComponentValue('previewslist', [])));
			$this->directory = $this->getAttribute('directory', 'images');
			$this->onlyfiles = $this->getAttribute('onlyfiles', '0');

			QuantummanagerLibsHelper::includeScriptHead();
			QuantummanagerLibsHelper::includes([
				'core',
				'utils',
				'alert',
				'contextmenu',
				'clipboard',
				'notify',
				'lazyload',
				'dragSelect',
			]);

			HTMLHelper::_('stylesheet', 'com_quantummanager/quantumviewfiles.css', [
				'version'  => filemtime(__FILE__),
				'relative' => true
			]);

			HTMLHelper::_('script', 'com_quantummanager/quantumviewfiles.js', [
				'version'  => filemtime(JPATH_ROOT . '/media/com_quantummanager/js/quantumviewfiles.js'),
				'relative' => true
			]);


			$field = parent::getInput();

			if ($this->standalone)
			{
				$filemanager = new FileLayout('fieldstandalone', JPATH_ROOT . '/administrator/components/com_quantummanager/layouts');

				return $filemanager->render(['field' => $field]);
			}

			return $field;
		}
		catch (Exception $e)
		{
			echo $e->getMessage();
		}
	}

}