<?php

namespace K4t\Indexnow;

final class Agent
{
	private const NAME = '\\K4t\\Indexnow\\Agent::run();';
	private const INTERVAL = 600;

	private function __construct()
	{
	}

	public static function install(): void
	{
		\CAgent::RemoveAgent(self::NAME, Config::MODULE_ID);
		\CAgent::AddAgent(self::NAME, Config::MODULE_ID, 'N', self::INTERVAL, '', 'Y', '', 100, false, true);
	}

	public static function uninstall(): void
	{
		\CAgent::RemoveAgent(self::NAME, Config::MODULE_ID);
	}

	/** @return array<string, mixed>|null */
	public static function getSchedule(): ?array
	{
		$result = \CAgent::GetList([], [
			'MODULE_ID' => Config::MODULE_ID,
			'NAME' => self::NAME,
		]);
		$row = $result->Fetch();

		return is_array($row) ? $row : null;
	}

	public static function ensureSchedule(): void
	{
		$schedule = self::getSchedule();
		if ($schedule === null || (int)$schedule['AGENT_INTERVAL'] !== self::INTERVAL) {
			self::install();
		}
	}

	public static function run(): string
	{
		// Массовый обход — отдельная задача: он должен сохранять курсор,
		// даже когда отправка IndexNow временно выключена в настройках.
		Backfill::processStep();

		if (!Config::isActive()) {
			return self::NAME;
		}

		$bySite = [];
		foreach (Queue::getBatch(Config::getBatchSize()) as $row) {
			$bySite[$row['SITE_ID']][] = $row;
		}

		$client = new IndexnowClient();
		foreach ($bySite as $siteId => $rows) {
			$urls = array_column($rows, 'URL');
			$ids = array_column($rows, 'ID');
			$result = $client->submit($siteId, $urls);

			if ($result->isSuccess()) {
				$data = $result->getData();
				History::recordAccepted($rows, (int)($data['status'] ?? 200));
				Queue::acknowledge($ids);
				continue;
			}

			$messages = array_map(
				static fn(\Bitrix\Main\Error $error): string => $error->getMessage(),
				$result->getErrors()
			);
			Queue::fail($ids, implode('; ', $messages));
		}

		return self::NAME;
	}
}
