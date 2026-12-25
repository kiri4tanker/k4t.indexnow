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
		)->Fetch();

		if (!$element || !Config::isTrackedIblock((int)$element['IBLOCK_ID'])) {
			return;
		}

		self::queuePage($element, (string)$element['DETAIL_PAGE_URL'], 'E');
	}

	public static function queueSection(int $sectionId): void
	{
		$section = \CIBlockSection::GetList(
			[], ['=ID' => $sectionId, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'IBLOCK_ID', 'SECTION_PAGE_URL']
		)->Fetch();

		if (!$section || !Config::isTrackedIblock((int)$section['IBLOCK_ID'])) {
			return;
		}

		self::queuePage($section, (string)$section['SECTION_PAGE_URL'], 'S');
	}

	/**
	 * @param array<string, mixed> $row Raw row returned by Fetch()
	 * @param 'E'|'S' $type
	 */
	public static function queuePage(array $row, string $template, string $type): void
	{
		if ($template === '') {
			return;
		}

		$sites = \CIBlock::GetSite((int)$row['IBLOCK_ID']);
		while ($site = $sites->Fetch()) {
			$siteId = (string)$site['SITE_ID'];
			// GetNext() would use the folder of a single site for all of them
			$path = \CIBlock::ReplaceDetailUrl($template, ['LANG_DIR' => $site['DIR']] + $row, false, $type);
			$path = str_replace(['#LANG#', '#SERVER_NAME#'], [(string)$site['DIR'], (string)$site['SERVER_NAME']], $path);
			$url = SiteResolver::makeUrl($siteId, $path);

			if ($url !== null) {
				Queue::enqueue($url, $siteId);
			}
		}
	}
}
