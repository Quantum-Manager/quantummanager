<?php

namespace Joomla\Component\QuantumManager\Administrator\Controller;

/**
 * @package    quantummanager
 * @author     Dmitry Tsymbal <cymbal@delo-design.ru>
 * @copyright  Copyright © 2019 Delo Design & NorrNext. All rights reserved.
 * @license    GNU General Public License version 3 or later; see license.txt
 * @link       https://www.norrnext.com
 */

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Component\QuantumManager\Administrator\Filesystem\LocalFilesystem;
use Joomla\Component\QuantumManager\Administrator\Helper\QuantummanagerHelper;

class QuantumviewfilesController extends BaseController
{

	public function execute($task)
	{
		try
		{
			return parent::execute($task);
		}
		catch (\Exception $exception)
		{
			$status = $exception->getCode();
			$status = $status >= 400 && $status <= 599 ? $status : 500;
			$this->app->setHeader('status', (string) $status, true);
			$this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
			QuantummanagerHelper::setHeadersNoCache();
			echo json_encode(['error' => true, 'message' => $exception->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
			$this->app->close();
		}
	}

	public function createDirectory(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.create');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['name'], $data['scope']))
		{
			$this->app->close();
		}

		echo LocalFilesystem::createDirectory($data['path'], $data['scope'], $data['name']);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function getFiles(): void
	{
		$data = $this->app->input->getArray();

		if (!isset($data['path'], $data['scope']))
		{
			$this->app->close();
		}

		echo LocalFilesystem::getFiles($data['path'], $data['scope']);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function getMetaFile(): void
	{
		$data = $this->app->input->getArray();

		if (!isset($data['path'], $data['scope']))
		{
			$this->app->close();
		}

		$name = '';

		if (isset($data['name']))
		{
			$name = $data['name'];
		}

		echo LocalFilesystem::getMetaFile($data['path'], $data['scope'], $name);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function watermark(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['scope']))
		{
			$this->app->close();
		}

		$list = '';

		if (isset($data['list']))
		{
			$list = json_decode($data['list']);
		}

		LocalFilesystem::setWatermark($data['path'], $data['scope'], $list);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function duplicate(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset(
			$data['path'],
			$data['scope'],
			$data['list'])
		)
		{
			$this->app->close();
		}

		$path  = $data['path'];
		$scope = $data['scope'];
		$list  = json_decode($data['list'], JSON_OBJECT_AS_ARRAY);

		if (count($list) === 0)
		{
			$this->app->close();
		}

		echo LocalFilesystem::duplicate($path, $scope, $list);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function paste(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset(
			$data['pathFrom'],
			$data['scopeFrom'],
			$data['pathTo'],
			$data['scopeTo'],
			$data['cut'],
			$data['list'])
		)
		{
			$this->app->close();
		}

		$pathFrom  = $data['pathFrom'];
		$scopeFrom = $data['scopeFrom'];
		$pathTo    = $data['pathTo'];
		$scopeTo   = $data['scopeTo'];
		$cut       = (int) $data['cut'];
		$list      = json_decode($data['list'], JSON_OBJECT_AS_ARRAY);

		if (count($list) === 0)
		{
			$this->app->close();
		}

		echo LocalFilesystem::paste($pathFrom, $scopeFrom, $pathTo, $scopeTo, $cut, $list);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function delete(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.delete');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['list'], $data['scope']))
		{
			$this->app->close();
		}

		$path  = $data['path'];
		$scope = $data['scope'];
		$list  = json_decode($data['list']);

		echo LocalFilesystem::delete($scope, $path, $list);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();

	}

	public function getParsePath(): void
	{
		$data = $this->app->input->getArray();

		if (!isset($data['path'], $data['scope']))
		{
			$this->app->close();
		}

		$path  = $data['path'];
		$scope = $data['scope'];
		$host  = '';

		if (isset($data['host']))
		{
			$host = $data['host'];
		}

		echo json_encode([
			'path' => QuantummanagerHelper::preparePath($path, $host, $scope, true, false)
		]);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function renameFile(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['scope'], $data['file'], $data['name']))
		{
			$this->app->close();
		}

		if (empty($data['path']) || empty($data['scope']) || empty($data['file']) || empty($data['name']))
		{
			$this->app->close();
		}

		$path  = $data['path'];
		$scope = $data['scope'];
		$file  = $data['file'];
		$name  = $data['name'];

		echo LocalFilesystem::renameFile($path, $scope, $file, $name);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function renameDirectory(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['scope'], $data['oldName'], $data['name']))
		{
			$this->app->close();
		}

		if (empty($data['path']) || empty($data['scope']) || empty($data['oldName']) || empty($data['name']))
		{
			$this->app->close();
		}

		$path    = $data['path'];
		$scope   = $data['scope'];
		$oldName = $data['oldName'];
		$name    = $data['name'];

		echo LocalFilesystem::renameDirectory($path, $scope, $oldName, $name);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function generatePreviewImage(): void
	{
		$data = $this->app->input->getArray();
		$file = '';

		if (!isset($data['path'], $data['scope']))
		{
			$this->app->close();
		}

		$path  = $data['path'];
		$scope = $data['scope'];

		if (isset($data['file']))
		{
			$file = $data['file'];
		}

		LocalFilesystem::generatePreviewImage($path, $scope, $file);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

	public function createPreview(): void
	{
		QuantummanagerHelper::requireWriteAccess('core.edit');

		$data = $this->app->getInput()->post->getArray();

		if (!isset($data['path'], $data['scope'], $data['list'], $data['preview']))
		{
			$this->app->close();
		}

		$path    = $data['path'];
		$scope   = $data['scope'];
		$list    = json_decode($data['list'], true);
		$preview = $data['preview'];

		echo LocalFilesystem::createPreview($path, $scope, $list, $preview);

		QuantummanagerHelper::setHeadersNoCache();
		$this->app->close();
	}

}
