(() => {
	const batch = document.getElementById('indexnow-batch');
	batch.addEventListener('keydown', (event) => {
		if (event.key === 'Enter' && !event.isComposing) {
			event.preventDefault();
			batch.form.querySelector('[name="save"]')?.click();
		}
	});

	const search = document.getElementById('indexnow-iblock-search');
	if (!search) {
		return;
	}

	const list = document.getElementById('indexnow-iblocks');
	const count = document.getElementById('indexnow-selection');
	const empty = document.getElementById('indexnow-no-results');
	const backfillHint = document.getElementById('indexnow-empty-backfill');
	const hasBackfill = backfillHint.hasAttribute('data-has-backfill');
	const rows = Array.from(list.children, (row) => ({
		element: row,
		name: row.querySelector('.indexnow-choice-name').textContent.toLocaleLowerCase(),
		checkbox: row.querySelector('input'),
	}));

	search.hidden = false;
	search.addEventListener('input', () => {
		const query = search.value.trim().toLocaleLowerCase();
		const id = query.replace(/^#/, '');
		let matches = 0;

		for (const row of rows) {
			const visible = row.name.includes(query) || (id !== '' && row.checkbox.value === id);
			row.element.hidden = !visible;
			matches += Number(visible);
		}

		list.hidden = matches === 0;
		empty.hidden = matches !== 0;
	});

	search.addEventListener('keydown', (event) => {
		if (event.key === 'Enter' && !event.isComposing) {
			event.preventDefault();
		}
	});

	list.addEventListener('change', () => {
		const selected = rows.filter((row) => row.checkbox.checked).length;
		count.textContent = `Выбрано ${selected} из ${rows.length}`;
		backfillHint.hidden = !hasBackfill || selected > 0;
	});
})();
