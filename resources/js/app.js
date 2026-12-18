import Chart from 'chart.js/auto';

window.Chart = Chart;

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('canvas[data-chart-config]').forEach((canvas) => {
        try {
            const config = JSON.parse(canvas.dataset.chartConfig);
            new Chart(canvas.getContext('2d'), config);
        } catch (err) {
            console.error('Chart initialization error:', err);
        }
    });
});
