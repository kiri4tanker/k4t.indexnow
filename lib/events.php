<?php

namespace K4t\Indexnow;

use Bitrix\Main\EventManager;

final class Events
{
	private function __construct()
	{
	}

	/** @return array<int, array{0:string, 1:string}> */
	public static function bindings(): array
	{
		return [
			['OnAfterIBlockElementAdd', 'onAfterIBlockElementAdd'],
			['OnBeforeIBlockElementUpdate', 'onBeforeIBlockElementUpdate'],
			['OnAfterIBlockElementUpdate', 'onAfterIBlockElementUpdate'],
			['OnBeforeIBlockElementDelete', 'onBeforeIBlockElementDelete'],
			['OnAfterIBlockSectionAdd', 'onAfterIBlockSectionAdd'],
			['OnBeforeIBlockSectionUpdate', 'onBeforeIBlockSectionUpdate'],
			['OnAfterIBlockSectionUpdate', 'onAfterIBlockSectionUpdate'],
			['OnBeforeIBlockSectionDelete', 'onBeforeIBlockSectionDelete'],
		];
	}

	public static function ensureRegistered(): void
	{
		$eventManager = EventManager::getInstance();

		foreach (self::bindings() as [$eventName, $method]) {
			if ($eventManager->findEventHandlers('iblock', $eventName, [Config::MODULE_ID]) !== []) {
				continue;
			}

			$eventManager->registerEventHandlerCompatible(
				'iblock',
				$eventName,
				Config::MODULE_ID,
				'\\K4t\\Indexnow\\Events',
				$method
			);
		}
	}

	public static function onAfterIBlockElementAdd(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), (bool)($fields['RESULT'] ?? true), true);
	}

	// the previous URL and activity are only available before the update
	public static function onBeforeIBlockElementUpdate(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), true, true);
	}

	public static function onAfterIBlockElementUpdate(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), (bool)($fields['RESULT'] ?? true), true);
	}

	public static function onBeforeIBlockElementDelete($elementId): void
	{
		self::queueEntity((int)$elementId, true, true);
	}

	public static function onAfterIBlockSectionAdd(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), (bool)($fields['RESULT'] ?? true), false);
	}

	public static function onBeforeIBlockSectionUpdate(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), true, false);
	}

	public static function onAfterIBlockSectionUpdate(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), (bool)($fields['RESULT'] ?? true), false);
	}

	public static function onBeforeIBlockSectionDelete($sectionId): void
	{
		self::queueEntity((int)$sectionId, true, false);
	}

	private static function queueEntity(int $entityId, bool $result, bool $element): void
	{
		if (!$result || $entityId <= 0 || !Config::isActive()) {
			return;
		}

		if ($element) {
			UrlBuilder::queueElement($entityId);
			return;
		}

		UrlBuilder::queueSection($entityId);
	}
}
