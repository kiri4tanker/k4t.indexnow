<?php

namespace K4t\Indexnow;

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
			['OnAfterIBlockElementUpdate', 'onAfterIBlockElementUpdate'],
			['OnBeforeIBlockElementDelete', 'onBeforeIBlockElementDelete'],
			['OnAfterIBlockSectionAdd', 'onAfterIBlockSectionAdd'],
			['OnAfterIBlockSectionUpdate', 'onAfterIBlockSectionUpdate'],
			['OnBeforeIBlockSectionDelete', 'onBeforeIBlockSectionDelete'],
		];
	}

	public static function onAfterIBlockElementAdd(&$fields): void
	{
		self::queueEntity((int)($fields['ID'] ?? 0), (bool)($fields['RESULT'] ?? true), true);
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
