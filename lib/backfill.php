<?php

namespace K4t\Indexnow;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;

final class Backfill
{
	private const CHUNK_SIZE = 1000;

	private function __construct()
	{
	}

	public static function ensureTable(): void
	{
		$connection = Application::getConnection();
		if ($connection->isTableExists(BackfillTable::getTableName())) {
			return;
		}

		$connection->queryExecute(
			'CREATE TABLE IF NOT EXISTS b_k4t_indexnow_backfill ('
			. 'IBLOCK_ID INT UNSIGNED NOT NULL,'
			. 'ELEMENT_CURSOR INT UNSIGNED NOT NULL DEFAULT 0,'
			. 'SECTION_CURSOR INT UNSIGNED NOT NULL DEFAULT 0,'
			. "ELEMENTS_DONE CHAR(1) NOT NULL DEFAULT 'N',"
			. "SECTIONS_DONE CHAR(1) NOT NULL DEFAULT 'N',"
			. 'UPDATED_AT DATETIME NOT NULL,'
			. 'PRIMARY KEY (IBLOCK_ID)'
			. ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
	}

	public static function dropTable(): void
	{
		Application::getConnection()->queryExecute('DROP TABLE IF EXISTS b_k4t_indexnow_backfill');
	}

	/** @param int[] $iblockIds */
	public static function start(array $iblockIds): int
	{
		self::ensureTable();
		$iblockIds = array_unique(array_filter(array_map('intval', $iblockIds), static fn(int $id): bool => $id > 0));
		$connection = Application::getConnection();
		$connection->startTransaction();
		try {
			$connection->queryExecute('DELETE FROM b_k4t_indexnow_backfill');
			if ($iblockIds !== []) {
				$rows = array_map(static fn(int $id): array => ['IBLOCK_ID' => $id], $iblockIds);
				$result = BackfillTable::addMulti(array_values($rows), true);
				if (!$result->isSuccess()) {
					throw new \RuntimeException(implode('; ', $result->getErrorMessages()));
				}
			}
			$connection->commitTransaction();
		} catch (\Throwable $exception) {
			$connection->rollbackTransaction();
			throw $exception;
		}

		return count($iblockIds);
	}

	/** @return array<int, array{IBLOCK_ID:int, ELEMENT_CURSOR:int, SECTION_CURSOR:int, ELEMENTS_DONE:string, SECTIONS_DONE:string, UPDATED_AT:string}> */
	public static function getTasks(): array
	{
		self::ensureTable();
		$rows = BackfillTable::query()
			->setSelect(['IBLOCK_ID', 'ELEMENT_CURSOR', 'SECTION_CURSOR', 'ELEMENTS_DONE', 'SECTIONS_DONE', 'UPDATED_AT'])
			->setOrder(['UPDATED_AT' => 'ASC'])
			->fetchAll();

		return array_map(
			static fn(array $row): array => [
				'IBLOCK_ID' => (int)$row['IBLOCK_ID'],
				'ELEMENT_CURSOR' => (int)$row['ELEMENT_CURSOR'],
				'SECTION_CURSOR' => (int)$row['SECTION_CURSOR'],
				'ELEMENTS_DONE' => (string)$row['ELEMENTS_DONE'],
				'SECTIONS_DONE' => (string)$row['SECTIONS_DONE'],
				'UPDATED_AT' => (string)$row['UPDATED_AT'],
			],
			$rows
		);
	}

	public static function processStep(): void
	{
		self::ensureTable();
		$connection = Application::getConnection();
		$pool = Application::getInstance()->getConnectionPool();
		$connection->startTransaction();
		$pool->useMasterOnly(true);
		try {
			// A restart waits for this chunk to commit before resetting the cursors.
			$task = $connection->query(
				"SELECT * FROM b_k4t_indexnow_backfill WHERE ELEMENTS_DONE = 'N' OR SECTIONS_DONE = 'N' "
				. 'ORDER BY UPDATED_AT, IBLOCK_ID LIMIT 1 FOR UPDATE'
			)->fetch();
			if ($task) {
				$iblockId = (int)$task['IBLOCK_ID'];
				if ($task['ELEMENTS_DONE'] === 'N') {
					self::processElements($iblockId, (int)$task['ELEMENT_CURSOR']);
				} else {
					self::processSections($iblockId, (int)$task['SECTION_CURSOR']);
				}
			}
			$connection->commitTransaction();
		} catch (\Throwable $exception) {
			$connection->rollbackTransaction();
			throw $exception;
		} finally {
			$pool->useMasterOnly(false);
		}
	}

	private static function processElements(int $iblockId, int $cursor): void
	{
		$result = \CIBlockElement::GetList(
			['ID' => 'ASC'],
			['IBLOCK_ID' => $iblockId, '>ID' => $cursor, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'],
			false,
			['nTopCount' => self::CHUNK_SIZE],
			['ID', 'DETAIL_PAGE_URL']
		);
		$lastId = $cursor;
		$count = 0;
		while ($row = $result->GetNext(false, false)) {
			UrlBuilder::queuePathForIblock($iblockId, (string)$row['DETAIL_PAGE_URL']);
			$lastId = (int)$row['ID'];
			$count++;
		}

		self::saveProgress($iblockId, [
			'ELEMENT_CURSOR' => $lastId,
			'ELEMENTS_DONE' => $count < self::CHUNK_SIZE ? 'Y' : 'N',
		]);
	}

	private static function processSections(int $iblockId, int $cursor): void
	{
		$result = \CIBlockSection::GetList(
			['ID' => 'ASC'],
			['IBLOCK_ID' => $iblockId, '>ID' => $cursor, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'],
			false,
			['ID', 'SECTION_PAGE_URL'],
			['nTopCount' => self::CHUNK_SIZE]
		);
		$lastId = $cursor;
		$count = 0;
		while ($row = $result->GetNext(false, false)) {
			UrlBuilder::queuePathForIblock($iblockId, (string)$row['SECTION_PAGE_URL']);
			$lastId = (int)$row['ID'];
			$count++;
		}

		self::saveProgress($iblockId, [
			'SECTION_CURSOR' => $lastId,
			'SECTIONS_DONE' => $count < self::CHUNK_SIZE ? 'Y' : 'N',
		]);
	}

	private static function saveProgress(int $iblockId, array $fields): void
	{
		$result = BackfillTable::update($iblockId, $fields + ['UPDATED_AT' => new DateTime()]);
		if (!$result->isSuccess()) {
			throw new \RuntimeException(implode('; ', $result->getErrorMessages()));
		}
	}
}
