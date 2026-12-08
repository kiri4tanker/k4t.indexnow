<?php

use Bitrix\Main\Loader;

Loader::registerAutoLoadClasses(
	'k4t.indexnow',
	[
		'\\K4t\\Indexnow\\Agent' => 'lib/agent.php',
		'\\K4t\\Indexnow\\Backfill' => 'lib/backfill.php',
		'\\K4t\\Indexnow\\BackfillTable' => 'lib/backfilltable.php',
		'\\K4t\\Indexnow\\Config' => 'lib/config.php',
		'\\K4t\\Indexnow\\Events' => 'lib/events.php',
		'\\K4t\\Indexnow\\History' => 'lib/history.php',
		'\\K4t\\Indexnow\\HistoryTable' => 'lib/historytable.php',
		'\\K4t\\Indexnow\\IndexnowClient' => 'lib/indexnowclient.php',
		'\\K4t\\Indexnow\\KeyManager' => 'lib/keymanager.php',
		'\\K4t\\Indexnow\\Queue' => 'lib/queue.php',
		'\\K4t\\Indexnow\\QueueTable' => 'lib/queuetable.php',
		'\\K4t\\Indexnow\\SiteResolver' => 'lib/siteresolver.php',
		'\\K4t\\Indexnow\\UrlBuilder' => 'lib/urlbuilder.php',
	]
);
