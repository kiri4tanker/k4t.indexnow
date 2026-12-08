<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class k4t_indexnow extends CModule
{
	public const MODULE_ID = 'k4t.indexnow';

	public $MODULE_ID = self::MODULE_ID;
	public $MODULE_VERSION;
	public $MODULE_VERSION_DATE;
	public $MODULE_NAME;
	public $MODULE_DESCRIPTION;
	public $PARTNER_NAME = 'СпецТехЗапад';
	public $PARTNER_URI = 'https://spectehzapad.ru/';

	public function __construct()
	{
		$arModuleVersion = [];
		require __DIR__ . '/version.php';

		$this->MODULE_VERSION = $arModuleVersion['VERSION'];
		$this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
		$this->MODULE_NAME = Loc::getMessage('K4T_INDEXNOW_NAME');
		$this->MODULE_DESCRIPTION = Loc::getMessage('K4T_INDEXNOW_DESCRIPTION');
	}

	public function DoInstall(): bool
	{
		global $APPLICATION, $USER;

		if (!$USER->IsAdmin()) {
			$APPLICATION->ThrowException('Недостаточно прав для установки модуля.');
			return false;
		}

		ModuleManager::registerModule(self::MODULE_ID);
		Loader::includeModule(self::MODULE_ID);

		try {
			\K4t\Indexnow\Queue::ensureTable();
			\K4t\Indexnow\Backfill::ensureTable();
			\K4t\Indexnow\History::ensureTable();
			$this->installEvents();
			\K4t\Indexnow\Agent::install();
		} catch (\Throwable $exception) {
			ModuleManager::unRegisterModule(self::MODULE_ID);
			$APPLICATION->ThrowException($exception->getMessage());
			return false;
		}

		return true;
	}

	public function DoUninstall(): bool
	{
		global $APPLICATION, $USER;

		if (!$USER->IsAdmin()) {
			$APPLICATION->ThrowException('Недостаточно прав для удаления модуля.');
			return false;
		}

		Loader::includeModule(self::MODULE_ID);
		\K4t\Indexnow\Agent::uninstall();
		$this->uninstallEvents();
		\K4t\Indexnow\Queue::dropTable();
		\K4t\Indexnow\Backfill::dropTable();
		\K4t\Indexnow\History::dropTable();
		Option::delete(self::MODULE_ID);
		ModuleManager::unRegisterModule(self::MODULE_ID);

		return true;
	}

	public function installEvents(): void
	{
		$eventManager = EventManager::getInstance();

		foreach (\K4t\Indexnow\Events::bindings() as [$eventName, $method]) {
			$eventManager->registerEventHandlerCompatible(
				'iblock',
				$eventName,
				self::MODULE_ID,
				'\\K4t\\Indexnow\\Events',
				$method
			);
		}
	}

	public function uninstallEvents(): void
	{
		$eventManager = EventManager::getInstance();

		foreach (\K4t\Indexnow\Events::bindings() as [$eventName, $method]) {
			$eventManager->unRegisterEventHandler(
				'iblock',
				$eventName,
				self::MODULE_ID,
				'\\K4t\\Indexnow\\Events',
				$method
			);
		}
	}
}
