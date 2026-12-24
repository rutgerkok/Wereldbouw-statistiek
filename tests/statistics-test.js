'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
	constructor() {
		this.hidden = true;
		this.textContent = '';
		this.children = [];
	}
	append(...children) { this.children.push(...children); }
	replaceChildren(fragment) { this.children = fragment.children; }
}

function widget(action = 'onzeserver_new_players', chartLabel = 'Nieuwe spelers') {
	const form = new Element();
	form.elements = { start: { value: '2024' }, end: { value: '2024' } };
	form.dataset = { minMonth: '2023-12', maxMonth: '2026-03' };
	form.checkValidity = () => true;
	form.addEventListener = (name, callback) => { form.submit = callback; };
	const status = new Element();
	const error = new Element();
	const chart = new Element();
	chart.querySelector = () => ({});
	const body = new Element();
	body.rows = [{ cells: [{ textContent: '2024-01' }, { textContent: '2' }] }];
	const elements = {
		'.onzeserver-stats__form': form,
		'.onzeserver-stats__status': status,
		'.onzeserver-stats__chart-error': error,
		'.onzeserver-stats__chart': chart,
		'tbody': body
	};
	return { form, status, error, chart, body, dataset: { action, chartLabel }, querySelector: (selector) => elements[selector] };
}

function run(widgets, chart, fetch) {
	const document = {
		querySelectorAll: () => widgets,
		createDocumentFragment: () => new Element(),
		createElement: () => new Element()
	};
	vm.runInNewContext(fs.readFileSync(__dirname + '/../assets/statistics.js', 'utf8'), {
		document, window: { Chart: chart }, fetch, URLSearchParams, console,
		onzeserverStats: {
			ajaxUrl: '/ajax', loading: 'loading', requestError: 'request error',
			invalidRange: 'invalid range', chartUnavailable: 'chart unavailable',
			chartLabel: 'Nieuwe spelers', monthLabel: 'Maand'
		}
	});
}

async function main() {
	const first = widget();
	const second = widget();
	let calls = 0;
	const requests = [];
	const fetch = async (url, options) => {
		calls++;
		requests.push(options.body);
		return { ok: true, json: async () => ({ success: true, data: { months: [
			{ month: '2024-02', count: 0 }, { month: '2024-03', count: 3 }
		] } }) };
	};
	run([first, second], undefined, fetch);
	assert.equal(first.error.textContent, 'chart unavailable');
	assert.equal(first.form.hidden, false);
	first.form.elements.start.value = '2025';
	first.form.elements.end.value = '2024';
	await first.form.submit({ preventDefault() {} });
	assert.equal(first.status.textContent, 'invalid range');
	assert.equal(calls, 0);
	first.form.elements.start.value = '2023';
	first.form.elements.end.value = '2026';
	await first.form.submit({ preventDefault() {} });
	assert.equal(calls, 1);
	assert.equal(requests[0].get('action'), 'onzeserver_new_players');
	assert.equal(requests[0].get('start'), '2023-12');
	assert.equal(requests[0].get('end'), '2026-03');
	assert.equal(first.body.children[0].children[1].textContent, '0');
	assert.equal(first.body.children[1].children[1].textContent, '3');
	assert.equal(second.body.children.length, 0, 'Another shortcode must remain unchanged');
	assert.equal(first.status.textContent, '');

	first.form.elements.start.value = '2024';
	first.form.elements.end.value = '2025';
	await first.form.submit({ preventDefault() {} });
	assert.equal(requests[1].get('start'), '2024-01');
	assert.equal(requests[1].get('end'), '2025-12');

	const third = widget();
	let created;
	class Chart {
		constructor(canvas, options) { created = this; this.data = options.data; this.options = options.options; }
		update() { this.updated = true; }
	}
	run([third], Chart, fetch);
	assert.equal(third.chart.hidden, false);
	assert.equal(created.options.plugins.legend.display, false);
	assert.equal(created.options.scales.x.title.display, true);
	assert.equal(created.options.scales.x.title.text, 'Maand');
	assert.equal(created.options.scales.y.title.display, true);
	assert.equal(created.options.scales.y.title.text, 'Nieuwe spelers');
	for (const axis of ['x', 'y']) {
		assert.equal(created.options.scales[axis].grid.display, true);
		assert.equal(created.options.scales[axis].grid.drawOnChartArea, false);
		assert.equal(created.options.scales[axis].grid.drawTicks, true);
		assert.equal(created.options.scales[axis].grid.tickColor, '#000000');
	}
	assert.equal(created.options.scales.x.border.display, true);
	assert.equal(created.options.scales.x.border.color, '#000000');
	assert.equal(created.options.scales.y.border.display, true);
	assert.equal(created.options.scales.y.border.color, '#000000');
	assert.equal(created.options.scales.x.ticks.color, '#000000');
	assert.equal(created.options.scales.x.title.color, '#000000');
	assert.equal(created.options.scales.y.ticks.color, '#000000');
	assert.equal(created.options.scales.y.title.color, '#000000');
	assert.equal(created.data.datasets[0].pointStyle, 'rect');
	await third.form.submit({ preventDefault() {} });
	assert.equal(created.updated, true);
	assert.equal(created.data.datasets[0].data[1], 3);

	const active = widget('onzeserver_active_players', 'Actieve spelers');
	const hours = widget('onzeserver_playtime_hours', 'Speeltijd (uren)');
	const charts = [];
	class MultiChart {
		constructor(canvas, options) { this.data = options.data; this.options = options.options; charts.push(this); }
		update() {}
	}
	run([active, hours], MultiChart, fetch);
	assert.equal(charts[0].options.scales.y.title.text, 'Actieve spelers');
	assert.equal(charts[1].options.scales.y.title.text, 'Speeltijd (uren)');
	assert.equal(charts[0].data.datasets[0].label, 'Actieve spelers');
	assert.equal(charts[1].data.datasets[0].label, 'Speeltijd (uren)');
	await active.form.submit({ preventDefault() {} });
	assert.equal(requests[requests.length - 1].get('action'), 'onzeserver_active_players');
	assert.equal(hours.body.children.length, 0, 'Another metric must remain unchanged');
	await hours.form.submit({ preventDefault() {} });
	assert.equal(requests[requests.length - 1].get('action'), 'onzeserver_playtime_hours');

	const racing = widget();
	const pending = [];
	run([racing], undefined, () => new Promise((resolve) => pending.push(resolve)));
	const previous = racing.form.submit({ preventDefault() {} });
	const latest = racing.form.submit({ preventDefault() {} });
	pending[1]({ ok: true, json: async () => ({ success: true, data: { months: [{ month: '2024-03', count: 3 }] } }) });
	await latest;
	pending[0]({ ok: true, json: async () => ({ success: true, data: { months: [{ month: '2024-02', count: 2 }] } }) });
	await previous;
	assert.equal(racing.body.children[0].children[0].textContent, '2024-03', 'An older response must not overwrite the latest result');

	const failed = widget();
	run([failed], undefined, async () => { throw new Error('network error'); });
	await failed.form.submit({ preventDefault() {} });
	assert.equal(failed.status.textContent, 'request error');
	assert.equal(failed.body.children.length, 0, 'A failed request must not replace the table');

	console.log('JavaScript statistics tests passed.');
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
