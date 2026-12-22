/**
 * Gráficos operativos del Centro de Atención (Efectividad de cierre y Tiempo de resolución).
 */
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    const configEl = document.getElementById('centro-atencion-chart-data');
    if (!configEl) return;

    let weeklyData = [];
    let monthlyData = [];
    try {
        weeklyData = JSON.parse(configEl.dataset.weekly || '[]');
        monthlyData = JSON.parse(configEl.dataset.monthly || '[]');
    } catch (e) {
        return;
    }

    const ctxEf = document.getElementById('efectividadCierreChart')?.getContext('2d');
    let efChart = null;
    if (ctxEf) {
        efChart = new Chart(ctxEf, {
            data: {
                labels: weeklyData.map((d) => d.label),
                datasets: [
                    {
                        type: 'bar',
                        label: 'Ingresados',
                        data: weeklyData.map((d) => d.ingresados),
                        backgroundColor: 'rgba(148, 163, 184, 0.75)',
                        borderRadius: 4,
                        barPercentage: 0.65,
                        order: 2,
                    },
                    {
                        type: 'line',
                        label: 'Cerrados',
                        data: weeklyData.map((d) => d.cerrados),
                        borderColor: '#10B981',
                        backgroundColor: '#10B981',
                        borderWidth: 2,
                        tension: 0.35,
                        pointRadius: 3.5,
                        pointBackgroundColor: '#10B981',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 1.5,
                        order: 1,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#64748B' } },
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0, font: { size: 11 }, color: '#64748B' },
                        grid: { color: '#F1F5F9' },
                    },
                },
            },
        });
    }

    window.actualizarEfectividadChart = (modo) => {
        if (!efChart) return;
        const src = modo === 'meses' ? monthlyData : weeklyData;
        efChart.data.labels = src.map((d) => d.label);
        efChart.data.datasets[0].data = src.map((d) => d.ingresados);
        efChart.data.datasets[1].data = src.map((d) => d.cerrados);
        efChart.update();
    };

    const ctxRes = document.getElementById('tiempoResolucionChart')?.getContext('2d');
    if (ctxRes) {
        new Chart(ctxRes, {
            type: 'line',
            data: {
                labels: weeklyData.map((d) => d.label),
                datasets: [
                    {
                        label: 'Horas prom.',
                        data: weeklyData.map((d) => d.avg_horas ?? 0),
                        borderColor: '#6482B9',
                        backgroundColor: 'rgba(100, 130, 185, 0.14)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 6, font: { size: 10 }, color: '#94A3B8' } },
                    y: {
                        beginAtZero: true,
                        ticks: { font: { size: 10 }, color: '#94A3B8', callback: (v) => `${v} h` },
                        grid: { color: '#F1F5F9' },
                    },
                },
            },
        });
    }
});
