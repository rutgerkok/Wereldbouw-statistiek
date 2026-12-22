(function () {
	'use strict';

	function initialize(section) {
		const form = section.querySelector('.onzeserver-stats__form');
		const status = section.querySelector('.onzeserver-stats__status');
		const chartError = section.querySelector('.onzeserver-stats__chart-error');
		const chartContainer = section.querySelector('.onzeserver-stats__chart');
		const body = section.querySelector('tbody');
		let chart = null;
		let requestNumber = 0;

		function showChart(months) {
			if (typeof window.Chart !== 'function') {
				chartError.textContent = onzeserverStats.chartUnavailable;
				chartError.hidden = false;
				return;
			}
			try {
				chartContainer.hidden = false;
				if (chart) {
					chart.data.labels = months.map((item) => item.month);
					chart.data.datasets[0].data = months.map((item) => item.count);
					chart.update();
					return;
				}
				chart = new window.Chart(chartContainer.querySelector('canvas'), {
					type: 'line',
					data: {
						labels: months.map((item) => item.month),
						datasets: [{
							label: onzeserverStats.chartLabel,
							data: months.map((item) => item.count),
							borderColor: '#2271b1',
							backgroundColor: '#2271b1',
							tension: 0.1
						}]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
					}
				});
			} catch (error) {
				console.error('OnzeServer chart error:', error);
				chartContainer.hidden = true;
				chartError.textContent = onzeserverStats.chartUnavailable;
				chartError.hidden = false;
			}
		}

		function updateTable(months) {
			const rows = document.createDocumentFragment();
			months.forEach((item) => {
				const row = document.createElement('tr');
				const month = document.createElement('td');
				const count = document.createElement('td');
				month.textContent = item.month;
				count.textContent = String(item.count);
				row.append(month, count);
				rows.append(row);
			});
			body.replaceChildren(rows);
		}

		const initialMonths = Array.from(body.rows, (row) => ({
			month: row.cells[0].textContent,
			count: Number(row.cells[1].textContent)
		}));
		showChart(initialMonths);
		form.hidden = false;
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			const startYear = form.elements.start.value;
			const endYear = form.elements.end.value;
			const currentRequest = ++requestNumber;
			if (!form.checkValidity() || !/^\d{4}$/.test(startYear) || !/^\d{4}$/.test(endYear) || startYear > endYear) {
				status.textContent = onzeserverStats.invalidRange;
				return;
			}
			const start = startYear + '-01' < form.dataset.minMonth ? form.dataset.minMonth : startYear + '-01';
			const end = endYear + '-12' > form.dataset.maxMonth ? form.dataset.maxMonth : endYear + '-12';
			status.textContent = onzeserverStats.loading;
			try {
				const response = await fetch(onzeserverStats.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
					body: new URLSearchParams({ action: 'onzeserver_new_players', start: start, end: end })
				});
				const result = await response.json();
				if (currentRequest !== requestNumber) {
					return;
				}
				if (!response.ok || !result.success || !result.data || !Array.isArray(result.data.months)) {
					status.textContent = (result.data && result.data.message) || onzeserverStats.requestError;
					return;
				}
				updateTable(result.data.months);
				showChart(result.data.months);
				status.textContent = '';
			} catch (error) {
				if (currentRequest === requestNumber) {
					status.textContent = onzeserverStats.requestError;
				}
			}
		});
	}

	document.querySelectorAll('.onzeserver-stats').forEach(initialize);
}());
