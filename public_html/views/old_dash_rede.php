<?php

require_once __DIR__ . '/../biblioteca.php';

exigirLogin();

if (!ehAdministrador()) {
    http_response_code(403);
    exit('Apenas administradores podem consultar a disponibilidade dos hosts.');
}

$titulo = 'Dashboard Rede';
$carregarBibliotecaGraficos = true;
$agora = new DateTimeImmutable('now');
$fimPadrao = $agora->setTime(
    (int) $agora->format('H'),
    (int) $agora->format('i'),
    0
);
$inicioPadrao = $fimPadrao->sub(new DateInterval('P3M'));
$inicioSelecionado = $inicioPadrao->format('Y-m-d\TH:i');
$fimSelecionado = $fimPadrao->format('Y-m-d\TH:i');
$agoraIso = $fimPadrao->format('Y-m-d\TH:i');
$menuCompacto = true;
require __DIR__ . '/../views/header.php';

?>
            <div id="dashboard-rede-loading" class="loading-overlay" role="status" aria-live="polite" hidden>
                <div class="loading-overlay-conteudo">
                    <span class="loading-overlay-spinner" aria-hidden="true"></span>
                    <span>Carregando dados do Zabbix e Glpi. Aguarde</span>
                </div>
            </div>

            <section class="painel" aria-label="Seleção do período do dashboard de rede">
                <form id="filtro-dashboard-rede" class="filtro-periodo">
                    <div class="filtro-periodo__campo">
                        <label for="inicio-dashboard-rede">Data e hora inicial</label>
                        <input
                            type="datetime-local"
                            id="inicio-dashboard-rede"
                            value="<?= escapar($inicioSelecionado) ?>"
                            min="1000-01-01T00:00"
                            max="<?= escapar($agoraIso) ?>"
                            required
                        >
                    </div>
                    <div class="filtro-periodo__campo">
                        <label for="fim-dashboard-rede">Data e hora final</label>
                        <input
                            type="datetime-local"
                            id="fim-dashboard-rede"
                            value="<?= escapar($fimSelecionado) ?>"
                            min="1000-01-01T00:00"
                            max="<?= escapar($agoraIso) ?>"
                            required
                        >
                    </div>
                    <button id="consultar-dashboard-rede" type="submit" class="botao">Aplicar período</button>
                    <button type="button" class="botao secundario" data-periodo-rapido="7D">7D</button>
                    <button type="button" class="botao secundario" data-periodo-rapido="30D">30D</button>
                    <button type="button" class="botao secundario" data-periodo-rapido="3M">3M</button>
                    <button type="button" class="botao secundario" data-periodo-rapido="6M">6M</button>
                    <button type="button" class="botao secundario" data-periodo-rapido="1A">1A</button>
                </form>
                <p>O mesmo intervalo será aplicado a todos os indicadores e gráficos do GLPI e do Zabbix.</p>
            </section>

            <iframe
                id="glpi-dashboard-rede"
                class="dashboard-rede__iframe"
                title="Indicadores e gráficos de atendimento e reparos do GLPI"
                src="about:blank"
                height="160"
            ></iframe>

            <iframe
                id="zabbix-dashboard-rede"
                name="zabbix-dashboard-rede"
                class="dashboard-rede__iframe"
                title="Indicadores e gráficos de disponibilidade do Zabbix"
                src="about:blank"
                height="160"
            ></iframe>

            <form
                id="consulta-zabbix-dashboard-rede"
                method="post"
                action="<?= escapar(endereco('views/zabbix_disponibilidade.php?embed=1')) ?>"
                target="zabbix-dashboard-rede"
                hidden
            >
                <input type="hidden" name="token" value="<?= escapar(obterToken()) ?>">
                <input type="hidden" name="embed" value="1">
                <input type="hidden" name="inicio">
                <input type="hidden" name="fim">
            </form>

            <script>
                (function () {
                    const filtro = document.getElementById('filtro-dashboard-rede');
                    const inicio = document.getElementById('inicio-dashboard-rede');
                    const fim = document.getElementById('fim-dashboard-rede');
                    const formularioZabbix = document.getElementById('consulta-zabbix-dashboard-rede');
                    const frameZabbix = document.getElementById('zabbix-dashboard-rede');
                    const frameGlpi = document.getElementById('glpi-dashboard-rede');
                    const carregamento = document.getElementById('dashboard-rede-loading');
                    const campoInicioZabbix = formularioZabbix.elements.namedItem('inicio');
                    const campoFimZabbix = formularioZabbix.elements.namedItem('fim');
                    const botoesFormulario = filtro.querySelectorAll('button');
                    let carregamentosPendentes = 0;
                    const observadores = new WeakMap();

                    function formatarDataHoraLocal(data) {
                        const pad = function (valor) {
                            return String(valor).padStart(2, '0');
                        };
                        return data.getFullYear()
                            + '-' + pad(data.getMonth() + 1)
                            + '-' + pad(data.getDate())
                            + 'T' + pad(data.getHours())
                            + ':' + pad(data.getMinutes());
                    }

                    function ajustarAltura(frame) {
                        const documento = frame.contentDocument;
                        if (!documento || !documento.body || !documento.documentElement) {
                            return;
                        }

                        frame.style.height = Math.max(
                            documento.body.scrollHeight,
                            documento.documentElement.scrollHeight
                        ) + 'px';
                    }

                    function acompanharFrame(frame) {
                        frame.addEventListener('load', function () {
                            ajustarAltura(frame);
                            const janela = frame.contentWindow;
                            const documento = frame.contentDocument;
                            if (janela && documento && 'ResizeObserver' in janela) {
                                const observadorAnterior = observadores.get(frame);
                                if (observadorAnterior) {
                                    observadorAnterior.disconnect();
                                }
                                const observador = new janela.ResizeObserver(function () {
                                    ajustarAltura(frame);
                                });
                                observador.observe(documento.documentElement);
                                observadores.set(frame, observador);
                                janela.addEventListener('resize', function () {
                                    ajustarAltura(frame);
                                });
                            }

                            carregamentosPendentes--;
                            if (carregamentosPendentes <= 0) {
                                carregamento.hidden = true;
                                document.body.removeAttribute('aria-busy');
                                botoesFormulario.forEach(function (botaoFormulario) {
                                    botaoFormulario.disabled = false;
                                });
                            }
                        });
                    }

                    function consultar() {
                        carregamentosPendentes = 2;
                        carregamento.hidden = false;
                        document.body.setAttribute('aria-busy', 'true');
                        botoesFormulario.forEach(function (botaoFormulario) {
                            botaoFormulario.disabled = true;
                        });

                        const enderecoGlpi = new URL(
                            <?= json_encode(endereco('views/glpi_relatorio.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                            window.location.href
                        );
                        enderecoGlpi.searchParams.set('embed', '1');
                        enderecoGlpi.searchParams.set('layout', 'kpis');
                        enderecoGlpi.searchParams.set('inicio', inicio.value);
                        enderecoGlpi.searchParams.set('fim', fim.value);
                        frameGlpi.src = enderecoGlpi.toString();

                        campoInicioZabbix.value = inicio.value;
                        campoFimZabbix.value = fim.value;
                        formularioZabbix.submit();
                    }

                    filtro.querySelectorAll('[data-periodo-rapido]').forEach(function (botaoPeriodo) {
                        botaoPeriodo.addEventListener('click', function () {
                            const periodo = botaoPeriodo.dataset.periodoRapido;
                            const fimPeriodo = new Date();
                            fimPeriodo.setSeconds(0, 0);
                            const inicioPeriodo = new Date(fimPeriodo);

                            if (periodo === '7D') {
                                inicioPeriodo.setDate(inicioPeriodo.getDate() - 7);
                            } else if (periodo === '30D') {
                                inicioPeriodo.setDate(inicioPeriodo.getDate() - 30);
                            } else if (periodo === '3M') {
                                inicioPeriodo.setMonth(inicioPeriodo.getMonth() - 3);
                            } else if (periodo === '6M') {
                                inicioPeriodo.setMonth(inicioPeriodo.getMonth() - 6);
                            } else if (periodo === '1A') {
                                inicioPeriodo.setFullYear(inicioPeriodo.getFullYear() - 1);
                            }

                            inicio.value = formatarDataHoraLocal(inicioPeriodo);
                            fim.value = formatarDataHoraLocal(fimPeriodo);
                            inicio.max = fim.value;
                            fim.max = fim.value;
                            consultar();
                        });
                    });

                    acompanharFrame(frameZabbix);
                    acompanharFrame(frameGlpi);
                    filtro.addEventListener('submit', function (evento) {
                        evento.preventDefault();
                        if (!filtro.reportValidity()) {
                            return;
                        }
                        if (inicio.value > fim.value) {
                            fim.setCustomValidity('A data e hora final não podem ser anteriores ao início.');
                            fim.reportValidity();
                            fim.setCustomValidity('');
                            return;
                        }
                        consultar();
                    });

                    consultar();
                })();
            </script>
<?php require __DIR__ . '/../views/footer.php'; ?>
