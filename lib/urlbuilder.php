<?php

namespace K4t\Indexnow;

final class UrlBuilder
{
	private function __construct()
	{
	}

	public static function queueElement(int $elementId): void
	{
		$element = \CIBlockElement::GetList(
			[], ['=ID' => $elementId, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'IBLOCK_ID', 'DETAIL_PAGE_URL']
		)->GetNext(false, false);

		if (!$element || !Config::isTrackedIblock((int)$element['IBLOCK_ID'])) {
			return;
		}

		self::queueForIblock((int)$element['IBLOCK_ID'], (string)$element['DETAIL_PAGE_URL']);
	}

	public static function queueSection(int $sectionId): void
	{
		$section = \CIBlockSection::GetList(
			[], ['=ID' => $sectionId, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'IBLOCK_ID', 'SECTION_PAGE_URL']
		)->GetNext(false, false);

		if (!$section || !Config::isTrackedIblock((int)$section['IBLOCK_ID'])) {
			return;
		}

		self::queueForIblock((int)$section['IBLOCK_ID'], (string)$section['SECTION_PAGE_URL']);
	}

	private static function queueForIblock(int $iblockId, string $path): void
	{
		self::queuePathForIblock($iblockId, $path);
	}

	public static function queuePathForIblock(int $iblockId, string $path): int
	{
		if ($path === '') {
			return 0;
		}

		$count = 0;
		$sites = \CIBlock::GetSite($iblockId);
		while ($site = $sites->Fetch()) {
			$siteId = (string)$site['SITE_ID'];
			$url = SiteResolver::makeUrl($siteId, $path);

			if ($url !== null) {
				Queue::enqueue($url, $siteId);
				$count++;
			}
		}

		return $count;
	}
}
