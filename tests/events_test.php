<?php

namespace Bitrix\Main {
	final class EventManager
	{
		public array $handlers = [];
		private static ?self $instance = null;

		public static function getInstance(): self
		{
			return self::$instance ??= new self();
		}

		public function findEventHandlers(string $module, string $event, array $filter): array
		{
			return $this->handlers[$event] ?? [];
		}

		public function registerEventHandlerCompatible(string $module, string $event, string $toModule, string $class, string $method): void
		{
			$this->handlers[$event][] = [$class, $method];
		}
	}
}

namespace {
	class CIBlockElement
	{
		public static array $row = [];

		public static function GetList(array $order, array $filter): object
		{
			$row = static::$row;
			$found = $row['ID'] === $filter['=ID'] && $row['ACTIVE'] === ($filter['ACTIVE'] ?? $row['ACTIVE']);

			return new class($found ? $row : false) {
				public function __construct(private array|false $row) {}

				public function Fetch(): array|false
				{
					return $this->row;
				}
			};
		}
	}

	final class CIBlockSection extends CIBlockElement
	{
		public static array $row = [];
	}

	final class CIBlock
	{
		public static array $sites = [['SITE_ID' => 's1', 'DIR' => '/', 'SERVER_NAME' => 'example.test']];

		public static function ReplaceDetailUrl(string $url, array $row, bool $serverName, string $type): string
		{
			return str_replace('#SITE_DIR#', $row['LANG_DIR'], $url);
		}

		public static function GetSite(int $iblockId): object
		{
			return new class(self::$sites) {
				public function __construct(private array $sites) {}

				public function Fetch(): array|false
				{
					return array_shift($this->sites) ?? false;
				}
			};
		}
	}
}

namespace K4t\Indexnow {
	final class Config
	{
		public const MODULE_ID = 'k4t.indexnow';

		public static function isActive(): bool
		{
			return true;
		}

		public static function isTrackedIblock(int $iblockId): bool
		{
			return true;
		}
	}

	final class SiteResolver
	{
		public static function makeUrl(string $siteId, string $path): string
		{
			return $path;
		}
	}

	final class Queue
	{
		public static array $urls = [];

		public static function enqueue(string $url, string $siteId): void
		{
			self::$urls[$url] = true;
		}
	}

	require dirname(__DIR__) . '/lib/events.php';
	require dirname(__DIR__) . '/lib/urlbuilder.php';

	$eventManager = \Bitrix\Main\EventManager::getInstance();
	$eventManager->handlers['OnAfterIBlockElementUpdate'] = [['existing', 'handler']];
	Events::ensureRegistered();
	Events::ensureRegistered();
	foreach (Events::bindings() as [$event, $method]) {
		if (count($eventManager->handlers[$event] ?? []) !== 1 || !is_callable([Events::class, $method])) {
			throw new \RuntimeException("Handler for $event must be callable and registered once.");
		}
	}

	$fire = static function (string $event): void {
		$fields = ['ID' => 1, 'RESULT' => true];
		Events::$event($fields);
	};
	// [active before, code before, active after, code after, expected URLs]
	$updates = [
		'editing a draft' => ['N', 'old', 'N', 'new', []],
		'publishing' => ['N', 'old', 'Y', 'old', ['/old/']],
		'hiding' => ['Y', 'old', 'N', 'old', ['/old/']],
		'changing the address' => ['Y', 'old', 'Y', 'new', ['/old/', '/new/']],
		'editing without an address change' => ['Y', 'old', 'Y', 'old', ['/old/']],
	];
	foreach (['Element' => \CIBlockElement::class, 'Section' => \CIBlockSection::class] as $type => $class) {
		$set = static function (string $active, string $code) use ($class): void {
			$class::$row = [
				'ID' => 1,
				'IBLOCK_ID' => 1,
				'ACTIVE' => $active,
				'LANG_DIR' => '/',
				'DETAIL_PAGE_URL' => "#SITE_DIR#$code/",
				'SECTION_PAGE_URL' => "#SITE_DIR#$code/",
			];
		};
		$check = static function (string $case, array $expected) use ($type): void {
			if (array_keys(Queue::$urls) !== $expected) {
				throw new \RuntimeException("$type, $case: " . implode(', ', array_keys(Queue::$urls)));
			}
			Queue::$urls = [];
		};

		foreach ($updates as $case => [$activeBefore, $codeBefore, $activeAfter, $codeAfter, $expected]) {
			$set($activeBefore, $codeBefore);
			$fire("onBeforeIBlock{$type}Update");
			$set($activeAfter, $codeAfter);
			$fire("onAfterIBlock{$type}Update");
			$check($case, $expected);
		}

		foreach (['N' => [], 'Y' => ['/old/']] as $active => $expected) {
			$set($active, 'old');
			$fire("onAfterIBlock{$type}Add");
			$check("adding with ACTIVE=$active", $expected);
			Events::{"onBeforeIBlock{$type}Delete"}(1);
			$check("deleting with ACTIVE=$active", $expected);
		}

		$sites = \CIBlock::$sites;
		\CIBlock::$sites[] = ['SITE_ID' => 's2', 'DIR' => '/en/', 'SERVER_NAME' => 'example.test'];
		$fire("onAfterIBlock{$type}Add");
		$check('adding on two sites', ['/old/', '/en/old/']);
		\CIBlock::$sites = $sites;
	}

	echo "IndexNow events OK\n";
}
