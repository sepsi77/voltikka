{{-- One script starts both charts of the guide, so it is written once for the two sections. --}}
@once
@push('scripts')
    {{ app(\App\Support\PageAssets::class)->load('resources/js/chart-js.js') }}
    <script>
        function initFixedTermArticleCharts() {
            const formatNumber = (value, decimals = 0) => Number(value).toLocaleString('fi-FI', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            });
            // Design tokens (resources/css/tokens.css): the canvas cannot read CSS variables itself.
            const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            const ink = token('--color-ink');
            const tickFont = { family: 'Figtree, system-ui, sans-serif', size: 12, weight: '700' };
            const readPayload = (canvas) => {
                const raw = canvas?.getAttribute('data-chart');
                if (!raw) return null;
                const payload = JSON.parse(raw);
                return payload && typeof payload === 'object' ? payload : null;
            };

            const annualCanvas = document.getElementById('fixedAnnualComparisonChart');
            if (annualCanvas && window.Chart) {
                try {
                    const payload = readPayload(annualCanvas);
                    const valid = payload
                        && Array.isArray(payload.labels)
                        && Array.isArray(payload.medians)
                        && Array.isArray(payload.segment_keys)
                        && payload.labels.length > 0
                        && payload.labels.length === payload.medians.length
                        && payload.labels.length === payload.segment_keys.length
                        && payload.medians.every((value) => Number.isFinite(Number(value)));
                    if (valid) {
                        if (annualCanvas.chartInstance) annualCanvas.chartInstance.destroy();
                        annualCanvas.chartInstance = new Chart(annualCanvas, {
                            type: 'bar',
                            data: {
                                labels: payload.labels,
                                datasets: [{
                                    label: 'Vuosikustannuksen mediaani',
                                    data: payload.medians,
                                    backgroundColor: payload.segment_keys.map((key) => key === payload.benchmark_segment_key ? token('--color-fox') : token('--color-ink-muted')),
                                    borderRadius: { topRight: 2, bottomRight: 2 },
                                    borderSkipped: 'left',
                                }],
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                animation: false,
                                plugins: {
                                    legend: { display: false },
                                    tooltip: { backgroundColor: ink, cornerRadius: 4, callbacks: { label: (context) => ` ${formatNumber(context.parsed.x, 0)} €/vuosi` } },
                                },
                                scales: {
                                    x: {
                                        beginAtZero: true,
                                        title: { display: true, text: 'Arvioitu vuosikustannus', color: token('--color-ink-muted'), font: tickFont },
                                        ticks: { callback: (value) => `${formatNumber(value, 0)} €`, color: token('--color-ink-muted'), font: tickFont },
                                        border: { display: false, dash: [3, 4] },
                                        grid: { color: token('--color-edge') },
                                    },
                                    y: { grid: { display: false }, border: { color: ink, width: 1.8 }, ticks: { color: ink, font: { family: 'Figtree, system-ui, sans-serif', size: 13, weight: '700' } } },
                                },
                            },
                        });
                    }
                } catch (error) {
                    annualCanvas.setAttribute('data-chart-error', 'true');
                }
            }

            const historyCanvas = document.getElementById('fixedPriceHistoryChart');
            if (historyCanvas && window.Chart) {
                try {
                    const payload = readPayload(historyCanvas);
                    const styles = {
                        6: { color: ink, dash: [7, 4], pointStyle: 'triangle' },
                        12: { color: token('--color-fox'), dash: [], pointStyle: 'circle' },
                        24: { color: token('--color-ink-muted'), dash: [2, 4], pointStyle: 'rectRot' },
                    };
                    const valid = payload
                        && Array.isArray(payload.labels)
                        && Array.isArray(payload.datasets)
                        && payload.labels.length > 0
                        && payload.datasets.every((dataset) => Array.isArray(dataset.values)
                            && dataset.values.length === payload.labels.length
                            && dataset.values.every((value) => value === null || Number.isFinite(Number(value))));
                    if (valid) {
                        if (historyCanvas.chartInstance) historyCanvas.chartInstance.destroy();
                        historyCanvas.chartInstance = new Chart(historyCanvas, {
                            type: 'line',
                            data: {
                                labels: payload.labels,
                                datasets: payload.datasets.map((dataset) => {
                                    const style = styles[dataset.duration_months] || styles[24];
                                    return {
                                        label: dataset.label,
                                        data: dataset.values,
                                        borderColor: style.color,
                                        backgroundColor: style.color,
                                        borderDash: style.dash,
                                        borderWidth: dataset.duration_months === 12 ? 3 : 2,
                                        pointStyle: style.pointStyle,
                                        pointRadius: 2,
                                        pointHoverRadius: 5,
                                        tension: 0.25,
                                        spanGaps: false,
                                    };
                                }),
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                animation: false,
                                interaction: { intersect: false, mode: 'index' },
                                plugins: {
                                    legend: { display: false },
                                    tooltip: { backgroundColor: ink, cornerRadius: 4, callbacks: { label: (context) => context.parsed.y === null ? null : ` ${context.dataset.label}: ${formatNumber(context.parsed.y, 2)} c/kWh` } },
                                },
                                scales: {
                                    x: { grid: { display: false }, border: { color: ink, width: 1.8 }, ticks: { autoSkip: true, maxRotation: 0, maxTicksLimit: 7, color: token('--color-ink-muted'), font: tickFont } },
                                    y: {
                                        title: { display: true, text: 'Energiahinta', color: token('--color-ink-muted'), font: tickFont },
                                        ticks: { callback: (value) => `${formatNumber(value, 1)} c`, color: token('--color-ink-muted'), font: tickFont },
                                        border: { display: false, dash: [3, 4] },
                                        grid: { color: token('--color-edge') },
                                    },
                                },
                            },
                        });
                    }
                } catch (error) {
                    historyCanvas.setAttribute('data-chart-error', 'true');
                }
            }
        }

        document.addEventListener('DOMContentLoaded', initFixedTermArticleCharts);
        document.addEventListener('livewire:navigated', initFixedTermArticleCharts);
    </script>
@endpush
@endonce
