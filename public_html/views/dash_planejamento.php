<?php
require_once __DIR__ . '/../biblioteca.php';
require_once __DIR__ . '/../dados/planejamento.php';
exigirLogin();

// Troque somente esta variável para consultar outra planilha com a mesma estrutura.
$linkPlanilha = 'https://docs.google.com/spreadsheets/d/1oVn0Q6-8LMmMm1AyGH3s8DzMM0bB4-s4O_P34_BiLRQ/edit?usp=sharing';
$titulo = 'Dash Planejamento';
$hoje = new DateTimeImmutable('now');
$erro = '';
$dados = null;
try {
    $dados = DadosPlanejamento::carregar($linkPlanilha, $hoje);
} catch (RuntimeException $excecao) {
    $erro = $excecao->getMessage();
}
$carregarBibliotecaGraficos = $dados !== null;
$formatarPercentual = static fn(?float $valor): string => $valor === null ? '—' : number_format($valor, 2, ',', '.') . '%';
$classesCards = [
    'azul' => 'border-t-[#4285F4] from-[#EFF6FF]',
    'verde' => 'border-t-[#34A853] from-[#F0FDF4]',
    'roxo' => 'border-t-[#7C3AED] from-[#F5F3FF]'
];
require __DIR__ . '/header_planejamento.php';
?>
<section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-[#dce4e9] bg-white p-5">
    <div>
        <h2 class="font-semibold text-[#243746]">Planejamento de <?= escapar($hoje->format('Y')) ?></h2>
        <p class="mt-2 text-xs text-[#607080]">Referência dos indicadores: <?= escapar($dados['referencia'] ?? $hoje->format('m/Y')) ?>.</p>
    </div>
    <a class="rounded-lg bg-violet-600 px-5 py-2.5 text-xs font-semibold text-white hover:bg-violet-500" href="<?= escapar($linkPlanilha) ?>" target="_blank" rel="noopener noreferrer">Abrir planilha ↗</a>
</section>
<?php if ($erro !== ''): ?>
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-800" role="alert"><?= escapar($erro) ?></div>
<?php else: ?>
    <section class="mb-6" aria-label="Indicadores de planejamento">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <?php foreach ($dados['cards'] as $card): ?>
                <?php
                    $percentualGauge = $card['percentual'] === null
                        ? 0
                        : max(0, min(100, (float) $card['percentual']));
                    $quantidadeTracos = 40;
                    $tracosAtivos = (int) round($percentualGauge / 100 * $quantidadeTracos);
                ?>
                <article class="min-w-0 rounded-xl border border-[#dce4e9] border-t-4 bg-gradient-to-b to-white p-5 pt-0 <?= escapar($classesCards[$card['cor']]) ?>">
                    <h3 class="text-xs text-[#64748B]"><?= escapar($card['titulo']) ?></h3>
                    <div class="relative mx-auto mt-2 w-full max-w-[180px] text-center" aria-label="<?= escapar($card['titulo'] . ': ' . ($card['texto'] ?? $formatarPercentual($card['percentual'])) . ', ' . $dados['referencia']) ?>">
                        <svg class="mx-auto block w-full" viewBox="0 0 160 125" aria-hidden="true">
                            <?php for ($indiceTraco = 0; $indiceTraco < $quantidadeTracos; $indiceTraco++): ?>
                                <?php
                                    $anguloTraco = deg2rad(135 + ($indiceTraco / ($quantidadeTracos - 1)) * 270);
                                    $xExterno = 80 + cos($anguloTraco) * 57;
                                    $yExterno = 67 + sin($anguloTraco) * 57;
                                    $xInterno = 80 + cos($anguloTraco) * 47;
                                    $yInterno = 67 + sin($anguloTraco) * 47;
                                    $corTraco = $indiceTraco < $tracosAtivos ? '#36bfae' : '#edf1f6';
                                ?>
                                <line x1="<?= escapar((string) $xExterno) ?>" y1="<?= escapar((string) $yExterno) ?>" x2="<?= escapar((string) $xInterno) ?>" y2="<?= escapar((string) $yInterno) ?>" stroke="<?= $corTraco ?>" stroke-width="3" stroke-linecap="round" />
                            <?php endfor; ?>
                        </svg>
                        <p class="absolute left-1/2 top-[54%] -translate-x-1/2 -translate-y-1/2 whitespace-nowrap text-base font-bold text-[#334155]"><?= escapar($card['texto'] ?? $formatarPercentual($card['percentual'])) ?></p>
                        <p class="-mt-1 text-base font-bold text-[#334155]"><?= escapar($dados['referencia']) ?></p>
                    </div>
                    <?php if ($card['meta'] !== null): ?>
                        <p class="mt-2 text-[11px] text-[#64748B]">Meta: <strong>100%</strong></p>
                    <?php endif; ?>
                    <?php if ($card['aviso'] !== ''): ?>
                        <p class="mt-2 text-[11px] text-[#64748B]"><?= escapar($card['aviso']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php $resumoAnual = $dados['resumo_anual']; ?>
            <article class="min-w-0 rounded-xl border border-[#dce4e9] border-t-4 border-t-[#4285F4] bg-gradient-to-b from-[#EFF6FF] to-white p-5 pt-0">
                <h3 class="text-xs text-[#64748B]">Projetos Previstos e Entregas</h3>
                <p class="mt-2 text-[11px] text-[#64748B]">Acumulado de jan a dez/<?= escapar($hoje->format('Y')) ?> · Projetos e usinas</p>
                <?php foreach ([['chave' => 'previstos', 'titulo' => 'Projetos previstos', 'cor' => '#4285F4'], ['chave' => 'entregues', 'titulo' => 'Todas as entregas', 'cor' => '#34A853']] as $indicador):
                    $total = $resumoAnual[$indicador['chave']];
                    $percentualBarra = $indicador['chave'] === 'previstos'
                        ? ($total !== null && $total > 0 ? 100 : 0)
                        : $resumoAnual['percentual'];
                    $larguraBarra = max(0, min(100, $percentualBarra ?? 0));
                ?>
                    <div class="mt-4">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <span class="text-xs text-[#64748B]"><?= escapar($indicador['titulo']) ?></span>
                            <strong class="text-lg text-[#0F172A]"><?= $total === null ? '—' : escapar(number_format($total, 0, ',', '.')) ?></strong>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-[#dce4e9]" role="progressbar" aria-label="<?= escapar($indicador['titulo']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= escapar((string) $larguraBarra) ?>" aria-valuetext="<?= $total === null ? 'Dados indisponíveis' : escapar(number_format($total, 0, ',', '.') . ($indicador['chave'] === 'previstos' ? ' previstos no ano' : ' entregas no ano')) ?>">
                            <div class="h-full rounded-full" style="width: <?= escapar((string) $larguraBarra) ?>%; background-color: <?= escapar($indicador['cor']) ?>;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p class="mt-3 text-[11px] text-[#64748B]">
                    <?php if ($resumoAnual['percentual'] !== null): ?>
                        <?= escapar($formatarPercentual($resumoAnual['percentual'])) ?> dos projetos previstos entregues.
                    <?php elseif ($resumoAnual['previstos'] === null || $resumoAnual['entregues'] === null): ?>
                        Faltam quantidades em uma das abas para calcular o total consolidado.
                    <?php else: ?>
                        Sem projetos previstos para calcular o progresso.
                    <?php endif; ?>
                </p>
            </article>
            <article class="min-w-0 rounded-xl border border-[#dce4e9] border-t-4 border-t-[#EA580C] bg-gradient-to-b from-[#FFF7ED] to-white p-5 pt-0">
                <h3 class="text-xs text-[#64748B]">Em Andamento/Futuro</h3>
                <p class="mt-2 text-[11px] text-[#64748B]">Jan a dez/<?= escapar($hoje->format('Y')) ?> · Projetos e usinas</p>
                <p class="mt-4 text-2xl font-semibold text-[#0F172A]"><?= escapar(number_format($dados['em_andamento'], 0, ',', '.')) ?></p>
                <p class="mt-2 text-[11px] text-[#64748B]">Projetos com base no Status EM ANDAMENTO</p>
            </article>
        </div>
    </section>
    <div class="mb-6 grid gap-6 xl:grid-cols-2">
    <?php foreach ([2 => 'Entrega de projetos', 4 => 'Entregas por usina'] as $folha => $nome): ?>
        <?php $tituloEstimativa = $folha === 2 ? 'Projetos estimados acumulados' : 'Entregas estimadas acumuladas'; ?>
        <section class="min-w-0 rounded-xl border border-[#dce4e9] bg-white p-5 sm:p-6">
            <h2 class="font-semibold text-[#243746]"><?= escapar($nome) ?> — <?= escapar($hoje->format('Y')) ?></h2>
            <p class="mt-1 text-xs text-[#607080]">Evolução mensal. Meses sem percentual informado aparecem como lacunas.</p>
            <?php if (count(array_filter(array_merge($dados['folhas'][$folha]['serie'], $dados['folhas'][$folha]['projetos_estimados_acumulados'] ?? [], $dados['folhas'][$folha]['projetos_coluna_f_acumulados'] ?? []), static fn($valor) => $valor !== null)) === 0): ?>
                <p class="my-6 rounded-xl border border-dashed border-[#cbd5dd] p-8 text-center text-[#607080]">Não há valores disponíveis para este ano.</p>
            <?php else: ?>
                <div class="relative mt-6 h-[14rem] sm:h-[16.8rem]">
                    <canvas id="planejamento-grafico-<?= $folha ?>" role="img" aria-label="<?= escapar($nome) ?> por mês"></canvas>
                </div>
            <?php endif; ?>
            <details class="mt-4 border-t border-[#dce4e9] pt-4">
                <summary class="cursor-pointer text-xs font-medium text-violet-700">Consultar valores mensais</summary>
                <div class="mt-5 max-h-[400px] overflow-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 bg-[#eaf0f4] text-[#607080]"><tr><th class="px-4 py-3" scope="col">Período</th><th class="px-4 py-3 text-right" scope="col">Percentual</th><th class="px-4 py-3 text-right" scope="col"><?= escapar($tituloEstimativa) ?></th><th class="px-4 py-3 text-right" scope="col"><?= $folha === 2 ? 'Projetos acumulados' : 'Entregas acumuladas' ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($dados['rotulos'] as $indice => $rotulo): ?>
                                <tr class="border-b border-[#dce4e9]"><td class="px-4 py-3 text-[#607080]"><?= escapar($rotulo) ?></td><td class="px-4 py-3 text-right"><?= escapar($formatarPercentual($dados['folhas'][$folha]['serie'][$indice])) ?></td>
                                        <td class="px-4 py-3 text-right"><?= $dados['folhas'][$folha]['projetos_estimados_acumulados'][$indice] === null ? '—' : escapar(number_format($dados['folhas'][$folha]['projetos_estimados_acumulados'][$indice], 0, ',', '.')) ?></td>
                                        <td class="px-4 py-3 text-right"><?= $dados['folhas'][$folha]['projetos_coluna_f_acumulados'][$indice] === null ? '—' : escapar(number_format($dados['folhas'][$folha]['projetos_coluna_f_acumulados'][$indice], 0, ',', '.')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    <?php endforeach; ?>
    </div>
    <p id="planejamento-erro-grafico" class="mb-5 rounded-xl bg-amber-50 p-4 text-amber-800" role="alert" hidden>Não foi possível carregar os gráficos. Consulte os valores mensais nos painéis.</p>
    <script type="application/json" id="planejamento-dados"><?= json_encode($dados, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php endif; ?>
    <footer class="mt-8 flex justify-between gap-4 text-[10px] text-[#607080]"><span>GERENE · Gestão de energia</span><span>Dash Planejamento</span></footer>
<?php require __DIR__ . '/footer.php'; ?>






