<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use K4t\Indexnow\Agent;
use K4t\Indexnow\Backfill;
use K4t\Indexnow\Config;
use K4t\Indexnow\Events;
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
$active = Config::isActive();
$iblocks = [];
$iblockResult = CIBlock::GetList(['IBLOCK_TYPE' => 'ASC', 'NAME' => 'ASC'], ['ACTIVE' => 'Y']);
while ($iblock = $iblockResult->Fetch()) {
	$iblocks[] = $iblock;
}

$selectedCount = count(array_intersect($selectedIds, array_column($iblocks, 'ID')));
$keyFile = KeyManager::getFileName();
Agent::ensureSchedule();
Events::ensureRegistered();
$queueStatus = Queue::getStatus();
$recentErrors = Queue::getRecentErrors();
$recentAccepted = History::getRecentAccepted();
$backfillTasks = Backfill::getTasks();
$agentSchedule = Agent::getSchedule();
$agentActive = ($agentSchedule['ACTIVE'] ?? '') === 'Y';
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
<style><?php require __DIR__ . '/assets/options.css'; ?></style>
<?php if ($backfillStarted !== null): ?>
	<?php CAdminMessage::ShowNote($backfillStarted > 0
		? 'Обход запланирован. Инфоблоков в задании: ' . $backfillStarted . '.'
		: 'Настройки сохранены. Задания обхода отменены.'); ?>
<?php elseif ($saved): ?>
	<?php CAdminMessage::ShowNote('Настройки сохранены.'); ?>
<?php endif; ?>

<form method="post" id="k4t-indexnow-settings" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>?mid=<?= htmlspecialcharsbx(Config::MODULE_ID) ?>&amp;lang=<?= htmlspecialcharsbx(LANGUAGE_ID) ?>">
	<?= bitrix_sessid_post() ?>
	<?php $tabControl->Begin(); ?>
	<?php $tabControl->BeginNextTab(['showTitle' => false, 'className' => 'k4t-indexnow-tab']); ?>
	<tr><td class="k4t-indexnow-cell">
		<div class="k4t-indexnow">
			<header class="indexnow-header">
				<div>
					<h2>Настройки IndexNow</h2>
					<p>Уведомления Яндексу об изменениях страниц инфоблоков.</p>
				</div>
				<label class="indexnow-toggle">
					<input class="ui-ctl-element" type="checkbox" name="ACTIVE" value="Y"<?= $active ? ' checked' : '' ?>>
					<span>Отправлять уведомления</span>
				</label>
			</header>

			<div class="indexnow-columns">
				<section aria-labelledby="indexnow-iblocks-title">
					<h3 id="indexnow-iblocks-title">Инфоблоки</h3>
					<p class="indexnow-help">Выберите инфоблоки, изменения которых нужно отслеживать.</p>
					<?php if ($iblocks === []): ?>
						<p class="indexnow-empty">Активных инфоблоков пока нет.</p>
					<?php else: ?>
						<div class="indexnow-picker">
							<div class="indexnow-picker-bar">
								<input class="indexnow-input" type="search" id="indexnow-iblock-search" aria-label="Поиск по названию или ID" placeholder="Поиск по названию или ID" autocomplete="off" hidden>
								<span class="indexnow-selection" id="indexnow-selection" role="status">Выбрано <?= $selectedCount ?> из <?= count($iblocks) ?></span>
							</div>
							<ul class="indexnow-picker-list" id="indexnow-iblocks" aria-labelledby="indexnow-iblocks-title">
								<?php foreach ($iblocks as $iblock): ?>
									<?php $iblockId = (int)$iblock['ID']; ?>
									<li>
										<label class="indexnow-choice">
											<input class="ui-ctl-element" type="checkbox" name="IBLOCK_IDS[]" value="<?= $iblockId ?>"<?= in_array($iblockId, $selectedIds, true) ? ' checked' : '' ?>>
											<span class="indexnow-choice-name"><?= htmlspecialcharsbx($iblock['NAME']) ?></span>
											<span class="indexnow-id">#<?= $iblockId ?></span>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>
							<p class="indexnow-empty" id="indexnow-no-results" role="status" hidden>Инфоблоки не найдены.</p>
						</div>
					<?php endif; ?>
				</section>

				<div class="indexnow-side">
					<section aria-labelledby="indexnow-send-title">
						<h3 id="indexnow-send-title">Параметры отправки</h3>
						<div class="indexnow-fields">
							<div>
								<label for="indexnow-batch">URL за запуск</label>
								<input class="indexnow-input" id="indexnow-batch" type="number" name="BATCH_SIZE" min="1" max="10000" value="<?= Config::getBatchSize() ?>" aria-describedby="indexnow-batch-hint">
								<small id="indexnow-batch-hint">От 1 до 10 000</small>
							</div>
							<div>
								<label for="indexnow-scheme">Протокол сайта</label>
								<select class="indexnow-input" id="indexnow-scheme" name="SCHEME">
									<option value="https"<?= Config::getScheme() === 'https' ? ' selected' : '' ?>>HTTPS</option>
									<option value="http"<?= Config::getScheme() === 'http' ? ' selected' : '' ?>>HTTP</option>
								</select>
							</div>
						</div>
						<dl class="indexnow-key">
							<dt>Файл ключа</dt>
							<dd><?= $keyFile === '' ? 'Появится при первой отправке' : '<code>/' . htmlspecialcharsbx($keyFile) . '</code>' ?></dd>
						</dl>
						<p class="indexnow-help">Домен берётся из <code>SERVER_NAME</code> в настройках сайта.</p>
					</section>
					<section class="indexnow-backfill" aria-labelledby="indexnow-backfill-title">
						<h3 id="indexnow-backfill-title">Массовый обход</h3>
						<p class="indexnow-help">Добавляет существующие страницы выбранных инфоблоков в очередь. При запуске сохраняются текущие настройки.</p>
						<button class="indexnow-action" type="submit" name="START_BACKFILL" value="Y">Запустить обход</button>
						<p class="indexnow-help" id="indexnow-empty-backfill"<?= $backfillTasks !== [] ? ' data-has-backfill' : '' ?><?= $selectedCount !== 0 || $backfillTasks === [] ? ' hidden' : '' ?>>Без выбранных инфоблоков текущие задания будут отменены.</p>
					</section>
				</div>
			</div>
		</div>
	</td></tr>

	<?php $tabControl->BeginNextTab(['showTitle' => false, 'className' => 'k4t-indexnow-tab']); ?>
	<tr><td class="k4t-indexnow-cell">
		<div class="k4t-indexnow">
			<header class="indexnow-header">
				<div>
					<h2>Статус отправки</h2>
					<?php if (!$active): ?>
						<p>Массовый обход доступен при выключенной отправке.</p>
					<?php endif; ?>
				</div>
				<span class="indexnow-state<?= $active ? ' is-active' : '' ?>"><?= $active ? 'Отправка включена' : 'Отправка выключена' ?></span>
			</header>

			<div class="indexnow-columns">
				<section aria-labelledby="indexnow-queue-title">
					<h3 id="indexnow-queue-title">Очередь</h3>
					<dl class="indexnow-metrics">
						<div><dt>Ожидают отправки</dt><dd><?= $queueStatus['TOTAL'] ?></dd></div>
						<div><dt>С ошибками</dt><dd<?= $queueStatus['ERRORS'] > 0 ? ' class="indexnow-warning"' : '' ?>><?= $queueStatus['ERRORS'] ?></dd></div>
						<div><dt>Приостановлены <small>HTTP 422</small></dt><dd<?= $queueStatus['REJECTED'] > 0 ? ' class="indexnow-warning"' : '' ?>><?= $queueStatus['REJECTED'] ?></dd></div>
					</dl>
					<dl class="indexnow-facts">
						<div><dt>Самая старая запись</dt><dd><?= $queueStatus['OLDEST'] === '' ? '—' : htmlspecialcharsbx($queueStatus['OLDEST']) ?></dd></div>
						<div><dt>Максимум попыток</dt><dd><?= $queueStatus['MAX_ATTEMPTS'] ?></dd></div>
					</dl>
				</section>
				<section class="indexnow-side" aria-labelledby="indexnow-agent-title">
					<div class="indexnow-section-heading">
						<h3 id="indexnow-agent-title">Агент</h3>
						<span class="indexnow-state<?= $agentActive ? ' is-active' : '' ?>"><?= $agentSchedule === null ? 'Не зарегистрирован' : ($agentActive ? 'Активен' : 'Отключён') ?></span>
					</div>
					<?php if ($agentSchedule !== null): ?>
						<dl class="indexnow-facts">
							<div><dt>Следующий запуск</dt><dd><?= htmlspecialcharsbx((string)$agentSchedule['NEXT_EXEC']) ?: '—' ?></dd></div>
							<div><dt>Последний запуск</dt><dd><?= htmlspecialcharsbx((string)$agentSchedule['LAST_EXEC']) ?: '—' ?></dd></div>
							<div><dt>Интервал</dt><dd><?= (int)$agentSchedule['AGENT_INTERVAL'] ?> сек.</dd></div>
						</dl>
					<?php endif; ?>
				</section>
			</div>

			<div class="indexnow-journal">
				<section aria-labelledby="indexnow-errors-title">
					<h3 id="indexnow-errors-title">Последние ошибки</h3>
					<?php if ($recentErrors === []): ?>
						<p class="indexnow-empty">Ошибок в очереди нет.</p>
					<?php else: ?>
						<ul class="indexnow-records" aria-labelledby="indexnow-errors-title">
							<?php foreach ($recentErrors as $error): ?>
								<li>
									<span class="indexnow-record-title"><?= htmlspecialcharsbx($error['URL']) ?></span>
									<p class="indexnow-error"><?= nl2br(htmlspecialcharsbx($error['LAST_ERROR'])) ?></p>
									<small>Попыток: <?= $error['ATTEMPTS'] ?> · <?= htmlspecialcharsbx($error['UPDATED_AT']) ?></small>
									<small><?= $error['NEXT_ATTEMPT_AT'] === null
										? 'Повтор после изменения страницы или массового обхода'
										: 'Следующая попытка не ранее ' . htmlspecialcharsbx($error['NEXT_ATTEMPT_AT']) ?></small>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
				<section aria-labelledby="indexnow-progress-title">
					<h3 id="indexnow-progress-title">Массовый обход</h3>
					<?php if ($backfillTasks === []): ?>
						<p class="indexnow-empty">Заданий обхода пока нет.</p>
					<?php else: ?>
						<ul class="indexnow-records" aria-labelledby="indexnow-progress-title">
							<?php foreach ($backfillTasks as $task): ?>
								<?php $iblock = CIBlock::GetArrayByID($task['IBLOCK_ID']); ?>
								<li>
									<span class="indexnow-record-title"><?= htmlspecialcharsbx((string)($iblock['NAME'] ?? 'Инфоблок удалён')) ?> <span class="indexnow-id">#<?= $task['IBLOCK_ID'] ?></span></span>
									<dl class="indexnow-facts">
										<div><dt>Элементы</dt><dd><?= $task['ELEMENTS_DONE'] === 'Y' ? 'Готово' : 'Последний ID ' . $task['ELEMENT_CURSOR'] ?></dd></div>
										<div><dt>Разделы</dt><dd><?= $task['SECTIONS_DONE'] === 'Y' ? 'Готово' : 'Последний ID ' . $task['SECTION_CURSOR'] ?></dd></div>
										<div><dt>Обновлено</dt><dd><?= htmlspecialcharsbx($task['UPDATED_AT']) ?></dd></div>
									</dl>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
				<section aria-labelledby="indexnow-history-title">
					<h3 id="indexnow-history-title">Принятые URL</h3>
					<?php if ($recentAccepted === []): ?>
						<p class="indexnow-empty">Здесь появятся URL после первого ответа HTTP 200.</p>
					<?php else: ?>
						<p class="indexnow-help">HTTP 200 подтверждает приём уведомления. Результат индексации можно проверить в Яндекс Вебмастере.</p>
						<details class="indexnow-history">
							<summary>Показать последние URL <span><?= count($recentAccepted) ?></span></summary>
							<ul class="indexnow-records" aria-labelledby="indexnow-history-title">
								<?php foreach ($recentAccepted as $accepted): ?>
									<li>
										<a class="indexnow-record-title" href="<?= htmlspecialcharsbx($accepted['URL']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialcharsbx($accepted['URL']) ?></a>
										<small>Сайт <?= htmlspecialcharsbx($accepted['SITE_ID']) ?> · HTTP <?= $accepted['HTTP_STATUS'] ?> · <?= htmlspecialcharsbx($accepted['SENT_AT']) ?></small>
									</li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endif; ?>
				</section>
			</div>
		</div>
	</td></tr>
	<?php $tabControl->Buttons(['btnCancel' => false]); ?>
	<?php $tabControl->End(); ?>
</form>
<script><?php require __DIR__ . '/assets/options.js'; ?></script>
