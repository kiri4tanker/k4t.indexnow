<?php

require dirname(__DIR__) . '/lib/indexnowclient.php';

if (!\K4t\Indexnow\IndexnowClient::isAcceptedStatus(200)
	|| \K4t\Indexnow\IndexnowClient::isAcceptedStatus(202)
	|| \K4t\Indexnow\IndexnowClient::isAcceptedStatus(204)
	|| \K4t\Indexnow\IndexnowClient::isAcceptedStatus(500)) {
	throw new RuntimeException('Unexpected IndexNow success-status contract.');
}

echo "IndexNow status contract OK\n";
