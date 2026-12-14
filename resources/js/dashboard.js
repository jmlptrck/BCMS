import Chart from 'chart.js/auto';

function renderDashboardCharts() {
    const chartDataElement = document.querySelector('#dashboard-chart-data');

    if (chartDataElement) {
        const {
            monthlyLabels,
            monthlyValues,
            categoryLabels,
            categoryValues,
        } = JSON.parse(chartDataElement.textContent);

        const monthlyChart = document.getElementById('monthlyChart');
        const categoryChart = document.getElementById('categoryChart');

        if (monthlyChart && categoryChart) {
            Chart.getChart(monthlyChart)?.destroy();
            Chart.getChart(categoryChart)?.destroy();
            new Chart(monthlyChart, {
                type: 'line',
                data: {
                    labels: monthlyLabels,
                    datasets: [{
                        label: 'Cases',
                        data: monthlyValues,
                        borderColor: '#800000',
                        backgroundColor: 'rgba(128, 0, 0, 0.1)',
                        fill: true,
                        borderWidth: 2,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { precision: 0 } }
                    }
                }
            });

            new Chart(categoryChart, {
                type: 'bar',
                data: {
                    labels: categoryLabels,
                    datasets: [{
                        label: 'Categories',
                        data: categoryValues,
                        backgroundColor: ['#800000', '#600000', '#8B5CF6', '#3B82F6', '#16A34A'],
                        borderRadius: 8
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { precision: 0 } }
                    }
                }
            });
        }
    }

}

renderDashboardCharts();

let activeRequest;
async function refreshDashboard(url, pushHistory = true) {
    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    const current = document.querySelector('[data-dashboard]');
    if (!current) return;
    const scrollY = window.scrollY;
    const focusedFilter = document.activeElement?.id;
    current.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { signal: controller.signal });
        if (response.redirected) {
            window.location.assign(response.url);
            return;
        }
        if (!response.ok) throw new Error('Dashboard request failed.');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const replacement = page.querySelector('[data-dashboard]');
        if (!replacement) throw new Error('Dashboard response is unavailable.');
        current.querySelectorAll('canvas').forEach((canvas) => Chart.getChart(canvas)?.destroy());
        current.replaceWith(replacement);
        if (pushHistory) history.pushState(null, '', url);
        renderDashboardCharts();
        if (focusedFilter) document.getElementById(focusedFilter)?.focus({ preventScroll: true });
        window.scrollTo({ top: scrollY, behavior: 'instant' });
    } catch (error) {
        if (error.name !== 'AbortError') {
            let alert = current.querySelector('[data-dashboard-error]');
            if (!alert) {
                alert = document.createElement('p');
                alert.dataset.dashboardError = '';
                alert.setAttribute('role', 'alert');
                alert.className = 'rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700';
                current.prepend(alert);
            }
            alert.textContent = 'The dashboard could not be refreshed. Please try again.';
        }
    } finally {
        current.removeAttribute('aria-busy');
    }
}

function submitDashboardFilters(form) {
    const url = new URL(form.action);
    url.search = new URLSearchParams(new FormData(form)).toString();
    refreshDashboard(url.href);
}

document.addEventListener('change', (event) => {
    const form = event.target.closest('[data-dashboard-filters]');
    if (form) submitDashboardFilters(form);
});
document.addEventListener('submit', (event) => {
    if (!event.target.matches('[data-dashboard-filters]')) return;
    event.preventDefault();
    submitDashboardFilters(event.target);
});
window.addEventListener('popstate', () => {
    if (document.querySelector('[data-dashboard]')) refreshDashboard(window.location.href, false);
});
