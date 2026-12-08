<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use K4t\Indexnow\Agent;
use K4t\Indexnow\Backfill;
use K4t\Indexnow\Config;
use K4t\Indexnow\History;
use K4t\Indexnow\KeyManager;
use K4t\Indexnow\Queue;

/** @global CMain $APPLICATION */
/** @global CUser $USER */

$moduleId = 'k4t.indexnow';
Loader::includeModule($moduleId);
Loader::includeModule('iblock');

if (!$USER->IsAdmin()) {
	$APPLICATION->AuthForm('Доступ запрещён.');
}

$request = Context::getCurrent()->getRequest();
$saved = false;
$backfillStarted = null;

if ($request->isPost() && check_bitrix_sessid() && ($request->getPost('save') || $request->getPost('apply') || $request->getPost('START_BACKFILL'))) {
	$iblockIds = $request->getPostList()->get('IBLOCK_IDS');
	$iblockIds = is_array($iblockIds) ? $iblockIds : [];
	$iblockIds = array_values(array_unique(array_filter(array_map('intval', $iblockIds))));

	Option::set(Config::MODULE_ID, 'ACTIVE', $request->getPost('ACTIVE') === 'Y' ? 'Y' : 'N');
	Option::set(Config::MODULE_ID, 'IBLOCK_IDS', implode(',', $iblockIds));
	Option::set(Config::MODULE_ID, 'BATCH_SIZE', (string)min(10000, max(1, (int)$request->getPost('BATCH_SIZE'))));
	Option::set(Config::MODULE_ID, 'SCHEME', $request->getPost('SCHEME') === 'http' ? 'http' : 'https');
	$saved = true;

	if ($request->getPost('START_BACKFILL')) {
		$backfillStarted = \K4t\Indexnow\Backfill::start($iblockIds);
		// Не пересоздаём агент: иначе стираются LAST_EXEC и текущее время запуска.
		// Если его нет или задан другой интервал, ensureSchedule() создаст корректную запись.
		\K4t\Indexnow\Agent::ensureSchedule();
	}
}

$selectedIds = Config::getIblockIds();
$iblocks = [];
$iblockResult = CIBlock::GetList(['IBLOCK_TYPE' => 'ASC', 'NAME' => 'ASC'], ['ACTIVE' => 'Y']);
while ($iblock = $iblockResult->Fetch()) {
	$iblocks[] = $iblock;
}

$keyFile = KeyManager::getFileName();
Agent::ensureSchedule();
$queueStatus = Queue::getStatus();
$recentErrors = Queue::getRecentErrors();
$recentAccepted = History::getRecentAccepted();
$backfillTasks = Backfill::getTasks();
$agentSchedule = Agent::getSchedule();
$tabControl = new CAdminTabControl('tabControl', [
	[
		'DIV' => 'edit1',
		'TAB' => 'Настройки',
		'TITLE' => 'Настройки IndexNow',
	],
	[
		'DIV' => 'status',
		'TAB' => 'Статус',
		'TITLE' => 'Очередь, массовый обход и расписание агента',
	],
]);
?>
<?php if ($saved): ?>
	<?php CAdminMessage::ShowNote('Настройки сохранены.'); ?>
<?php endif; ?>
<?php if ($backfillStarted !== null): ?>
	<?php CAdminMessage::ShowNote('Добавлено заданий обхода: ' . $backfillStarted . '. Агент будет обрабатывать по 1000 страниц каждые 10 минут.'); ?>
<?php endif; ?>
<?php $tabControl->Begin(); ?>
<form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?mid=<?= htmlspecialcharsbx(Config::MODULE_ID) ?>&lang=<?= LANGUAGE_ID ?>">
	<?= bitrix_sessid_post() ?>
	<?php $tabControl->BeginNextTab(); ?>
	<tr class="heading"><td colspan="2">IndexNow</td></tr>
	<tr>
		<td width="40%">Включить отправку</td>
		<td><input type="checkbox" name="ACTIVE" value="Y"<?= Config::isActive() ? ' checked' : '' ?>></td>
	</tr>
	<tr>
		<td>Инфоблоки для отслеживания</td>
		<td>
			<select name="IBLOCK_IDS[]" multiple size="12" style="min-width: 420px">
				<?php foreach ($iblocks as $iblock): ?>
					<option value="<?= (int)$iblock['ID'] ?>"<?= in_array((int)$iblock['ID'], $selectedIds, true) ? ' selected' : '' ?>>
						[<?= (int)$iblock['ID'] ?>] <?= htmlspecialcharsbx($iblock['NAME']) ?>
					</option>
				<?php endforeach; ?>
			</select>
		</td>
	</tr>
	<tr>
		<td>Размер пакета (1–10 000 URL)</td>
		<td><input type="number" name="BATCH_SIZE" min="1" max="10000" value="<?= Config::getBatchSize() ?>"></td>
	</tr>
	<tr>
		<td>Протокол сайта</td>
		<td>
			<select name="SCHEME">
				<option value="https"<?= Config::getScheme() === 'https' ? ' selected' : '' ?>>https</option>
				<option value="http"<?= Config::getScheme() === 'http' ? ' selected' : '' ?>>http</option>
			</select>
		</td>
	</tr>
	<tr>
		<td>Ключ IndexNow</td>
		<td><?= $keyFile === '' ? 'Создастся при первой отправке.' : htmlspecialcharsbx('/' . $keyFile) ?></td>
	</tr>
	<tr class="heading"><td colspan="2">Агент обрабатывает очередь каждые 10 минут. Укажите SERVER_NAME у каждого отслеживаемого сайта.</td></tr>
	<tr>
		<td>Уже созданные страницы</td>
		<td><button type="submit" name="START_BACKFILL" value="Y">Заполнить очередь существующими страницами</button></td>
	</tr>
	<?php $tabControl->BeginNextTab(); ?>
	<tr class="heading"><td colspan="2">Очередь отправки</td></tr>
	<tr>
		<td width="40%">Ожидает отправки</td>
		<td><?= $queueStatus['TOTAL'] ?></td>
	</tr>
	<tr>
		<td>Записей с ошибкой</td>
		<td><?= $queueStatus['ERRORS'] ?></td>
	</tr>
	<tr>
		<td>Максимум попыток одной записи</td>
		<td><?= $queueStatus['MAX_ATTEMPTS'] ?></td>
	</tr>
	<tr>
		<td>Самая старая запись</td>
		<td><?= $queueStatus['OLDEST'] === '' ? '—' : htmlspecialcharsbx($queueStatus['OLDEST']) ?></td>
	</tr>
	<tr class="heading"><td colspan="2">Агент</td></tr>
	<tr>
		<td>Отправка IndexNow</td>
		<td><?= Config::isActive() ? 'Включена' : 'Выключена: обход продолжится, но URL не отправляются' ?></td>
	</tr>
	<tr>
		<td>Состояние</td>
		<td><?= $agentSchedule === null ? 'Не зарегистрирован' : ($agentSchedule['ACTIVE'] === 'Y' ? 'Активен' : 'Отключён') ?></td>
	</tr>
	<?php if ($agentSchedule !== null): ?>
		<tr>
			<td>Следующий запуск</td>
			<td><?= htmlspecialcharsbx((string)$agentSchedule['NEXT_EXEC']) ?></td>
		</tr>
		<tr>
			<td>Последний запуск</td>
			<td><?= htmlspecialcharsbx((string)$agentSchedule['LAST_EXEC']) ?></td>
		</tr>
		<tr>
			<td>Интервал</td>
			<td><?= (int)$agentSchedule['AGENT_INTERVAL'] ?> сек.</td>
		</tr>
	<?php endif; ?>
	<tr class="heading"><td colspan="2">Массовый обход существующих страниц</td></tr>
	<?php if ($backfillTasks === []): ?>
		<tr><td colspan="2">Активных заданий нет.</td></tr>
	<?php else: ?>
		<?php foreach ($backfillTasks as $task): ?>
			<?php $iblock = CIBlock::GetArrayByID($task['IBLOCK_ID']); ?>
			<tr>
				<td>[<?= $task['IBLOCK_ID'] ?>] <?= htmlspecialcharsbx((string)($iblock['NAME'] ?? 'Инфоблок удалён')) ?></td>
				<td>
					Элементы: <?= $task['ELEMENTS_DONE'] === 'Y' ? 'готово' : 'последний ID ' . $task['ELEMENT_CURSOR'] ?>;<br>
					Разделы: <?= $task['SECTIONS_DONE'] === 'Y' ? 'готово' : 'последний ID ' . $task['SECTION_CURSOR'] ?>;<br>
					Обновлено: <?= htmlspecialcharsbx($task['UPDATED_AT']) ?>
				</td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	<tr class="heading"><td colspan="2">Последние принятые URL (до 100)</td></tr>
	<tr><td colspan="2"><small>HTTP 200 означает, что IndexNow принял уведомление. Протокол не подтверждает индексацию страницы в поиске.</small></td></tr>
	<?php if ($recentAccepted === []): ?>
		<tr><td colspan="2">Принятых URL пока нет. История сохраняется после обновления модуля.</td></tr>
	<?php else: ?>
		<tr><td>URL</td><td>Сайт / ответ / время</td></tr>
		<?php foreach ($recentAccepted as $accepted): ?>
			<tr>
				<td><a href="<?= htmlspecialcharsbx($accepted['URL']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialcharsbx($accepted['URL']) ?></a></td>
				<td><?= htmlspecialcharsbx($accepted['SITE_ID']) ?> / HTTP <?= $accepted['HTTP_STATUS'] ?> / <?= htmlspecialcharsbx($accepted['SENT_AT']) ?></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	<tr class="heading"><td colspan="2">Последние ошибки отправки</td></tr>
	<?php if ($recentErrors === []): ?>
		<tr><td colspan="2">Ошибок в очереди нет.</td></tr>
	<?php else: ?>
		<?php foreach ($recentErrors as $error): ?>
			<tr>
				<td><?= htmlspecialcharsbx($error['URL']) ?><br><small>Попыток: <?= $error['ATTEMPTS'] ?>; <?= htmlspecialcharsbx($error['UPDATED_AT']) ?></small></td>
				<td><?= nl2br(htmlspecialcharsbx($error['LAST_ERROR'])) ?></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php $tabControl->Buttons(['btnCancel' => false]); ?>
</form>
<?php $tabControl->End(); ?>
