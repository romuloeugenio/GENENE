(function () {
    'use strict';
    const elemento = document.getElementById('planejamento-dados');
    if (!elemento) return;
    const dados = JSON.parse(elemento.textContent);
    (window.glpiChartReady || Promise.resolve(window.Chart)).then(function (ChartBiblioteca) {
        [{folha: 2, cor: '#4285F4', rgb: '66,133,244', titulo: 'Entrega de projetos'},
            {folha: 4, cor: '#34A853', rgb: '52,168,83', titulo: 'Entregas por usina'}].forEach(function (config) {
            const canvas = document.getElementById('planejamento-grafico-' + config.folha);
            if (!canvas) return;
            const tituloEstimativa = config.folha === 2 ? 'Projetos estimados acumulados' : 'Entregas estimadas acumuladas';
            const serieEstimada = [{
                type: 'line',
                label: tituloEstimativa,
                data: dados.folhas[config.folha].projetos_estimados_acumulados,
                yAxisID: 'projetos',
                borderColor: '#7C3AED',
                backgroundColor: '#7C3AED',
                borderWidth: 2,
                pointRadius: 3,
                pointHoverRadius: 5,
                tension: 0,
                fill: false,
                spanGaps: false,
                order: 0
            }];
            serieEstimada.push({
                    type: 'line',
                    label: config.folha === 2 ? 'Projetos acumulados' : 'Entregas acumuladas',
                    data: dados.folhas[config.folha].projetos_coluna_f_acumulados,
                    yAxisID: 'projetos',
                    borderColor: '#EA4335', backgroundColor: '#EA4335',
                    borderWidth: 2, borderDash: [],
                    pointRadius: 3, pointHoverRadius: 5,
                    tension: 0, fill: false, spanGaps: false, order: 0
            });
            new ChartBiblioteca(canvas, {
                type: 'bar',
                data: {
                    labels: dados.rotulos,
                    datasets: [{
                        label: config.titulo,
                        yAxisID: 'y',
                        order: 1,
                        data: dados.folhas[config.folha].serie,
                        borderColor: config.cor,
                        backgroundColor: function (contexto) {
                            const area = contexto.chart.chartArea;
                            if (!area) return 'rgba(' + config.rgb + ',0.2)';
                            const degrade = contexto.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                            degrade.addColorStop(0, 'rgba(' + config.rgb + ',0.45)');
                            degrade.addColorStop(1, 'rgba(' + config.rgb + ',0.02)');
                            return degrade;
                        },
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 48
                    }, ...serieEstimada]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    interaction: {mode: 'index', intersect: false},
                    plugins: {
                        legend: {display: true, position: 'bottom', labels: {usePointStyle: true, color: '#607080', font: {size: 10}}},
                        tooltip: {callbacks: {label: function (contexto) {
                            return contexto.dataset.label + ': ' + Number(contexto.raw).toLocaleString('pt-BR', {maximumFractionDigits: 2})
                                + (contexto.dataset.yAxisID === 'projetos' ? (config.folha === 2 ? ' projetos' : ' entregas') : '%');
                        }}}
                    },
                    scales: {
                        projetos: {
                            position: 'right', beginAtZero: true,
                            grid: {drawOnChartArea: false}, border: {display: false},
                            title: {display: true, text: config.folha === 2 ? 'Quantidade acumulada de projetos' : 'Quantidade acumulada de entregas', color: '#607080', font: {size: 10}},
                            ticks: {precision: 0, color: '#7C3AED', font: {size: 10}, maxTicksLimit: 5}
                        },
                        x: {grid: {display: false}, border: {display: false},
                            ticks: {color: '#7e879f', font: {size: 10}, autoSkip: false, maxRotation: 45}},
                        y: {beginAtZero: true, suggestedMax: 100, border: {display: false}, grid: {color: '#eaf0f4'},
                            title: {display: true, text: 'Percentual', color: '#7e879f', font: {size: 10}},
                            ticks: {color: '#7e879f', font: {size: 10}, maxTicksLimit: 5, callback: function (valor) { return valor + '%'; }}}
                    }
                }
            });
        });
    }).catch(function () {
        document.getElementById('planejamento-erro-grafico').hidden = false;
    });
})();
