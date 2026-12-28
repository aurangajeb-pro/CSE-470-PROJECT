import Chart from 'chart.js/auto';

window.Chart = Chart;
Chart.defaults.font.family = "'Hanken Grotesk', 'Segoe UI', sans-serif";
Chart.defaults.font.size = 13;
Chart.defaults.color = '#48524b';
Chart.defaults.backgroundColor = '#0a7350';
Chart.defaults.borderColor = '#dfe1da';
Chart.defaults.elements.bar.borderRadius = 4;
Chart.defaults.datasets.bar.maxBarThickness = 56;
Chart.defaults.elements.line.borderColor = '#0a7350';

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('canvas[data-chart-config]').forEach((canvas) => {
        try {
            const config = JSON.parse(canvas.dataset.chartConfig);
            new Chart(canvas.getContext('2d'), config);
        } catch (err) {
            console.error('Chart initialization error:', err);
        }
    });

    // Phone menu
    const button = document.getElementById('menu-button');
    const menu = document.getElementById('side-menu');
    menu?.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
    button?.addEventListener('click', () => {
        const open = menu.classList.toggle('hidden') === false;
        button.setAttribute('aria-expanded', String(open));
    });
});
