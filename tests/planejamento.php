<?php
// Testes isolados: nenhum acesso à planilha ou ao banco de produção.
if (PHP_SAPI !== 'cli') { exit('Execute pelo terminal.'); }
require_once __DIR__ . '/../public_html/dados/planejamento.php';
$verificacoes = 0;
function conferirPlanejamento(bool $condicao, string $mensagem): void {
    global $verificacoes;
    if (!$condicao) { throw new RuntimeException($mensagem); }
    $verificacoes++;
}
$celula = static fn(string $valor, bool $numero = false): array => ['valor' => $valor, 'numero' => $numero];
foreach (['nov 26', 'novembro/2026', '11/2026', '01/11/2026', '2026-11-01'] as $data) {
    conferirPlanejamento(DadosPlanejamento::periodo($celula($data)) === '2026-11', 'Data: ' . $data);
}
conferirPlanejamento(DadosPlanejamento::periodo($celula('13/2026')) === null, 'Mês inválido');
conferirPlanejamento(DadosPlanejamento::percentual($celula('87.5', true)) === 87.5, 'Percentual numérico');
conferirPlanejamento(DadosPlanejamento::percentual($celula('87,5%')) === 87.5, 'Percentual brasileiro');
conferirPlanejamento(DadosPlanejamento::percentual($celula('0', true)) === 0.0, 'Zero real');
conferirPlanejamento(DadosPlanejamento::percentual($celula('75', true) + ['formato_percentual' => false]) === 75.0, 'Número 75 representa 75%');
conferirPlanejamento(DadosPlanejamento::percentual($celula('100', true) + ['formato_percentual' => false]) === 100.0, 'Número 100 representa 100%');
conferirPlanejamento(DadosPlanejamento::percentual($celula('1', true) + ['formato_percentual' => false]) === 1.0, 'Número 1 não vira 100%');
conferirPlanejamento(DadosPlanejamento::percentual($celula('0.75', true) + ['formato_percentual' => true]) === 0.75, 'Valor numérico não é multiplicado pelo formato');
conferirPlanejamento(DadosPlanejamento::percentual($celula('1.5', true) + ['formato_percentual' => true]) === 1.5, 'Número decimal preservado');
conferirPlanejamento(DadosPlanejamento::percentual($celula('75,5')) === 75.5, 'Número textual com vírgula');
conferirPlanejamento(DadosPlanejamento::percentual($celula('#DIV/0!')) === null, 'Erro não vira zero');
conferirPlanejamento(DadosPlanejamento::percentual($celula("100,0%\n(1 de 1 realizada no prazo)")) === 100.0, 'Percentual com explicação');
conferirPlanejamento(DadosPlanejamento::percentual($celula("Em andamento\n(0 de 4 concluídas)")) === null, 'Andamento não vira percentual');

// Arquivo mínimo para testar shared strings, fórmulas em cache e a ordem real das abas.
$arquivo = sys_get_temp_dir() . '/teste_planejamento_' . bin2hex(random_bytes(6)) . '.zip';
try {
    $zip = new PharData($arquivo);
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $zip['xl/styles.xml'] = '<styleSheet xmlns="' . $ns . '"><cellXfs><xf numFmtId="0"/><xf numFmtId="10"/></cellXfs></styleSheet>'; 
    $zip['xl/workbook.xml'] = '<workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Primeira" sheetId="7" r:id="r1"/><sheet name="Projetos" sheetId="9" r:id="r2"/><sheet name="Terceira" sheetId="1" r:id="r3"/><sheet name="Usinas" sheetId="3" r:id="r4"/></sheets></workbook>';
    $zip['xl/_rels/workbook.xml.rels'] = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r2" Target="worksheets/sheet9.xml"/><Relationship Id="r4" Target="/xl/worksheets/sheet3.xml"/></Relationships>';
    $zip['xl/sharedStrings.xml'] = '<sst xmlns="' . $ns . '"><si><t>nov 26</t></si><si><t> sim </t></si></sst>';
    $serial = (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable('2026-11-01'))->days;
    $zip['xl/worksheets/sheet9.xml'] = '<worksheet xmlns="' . $ns . '"><sheetData><row r="4"><c r="A4" t="s"><v>0</v></c><c r="H4" s="1"><v>99</v></c></row><row r="5"><c r="A5"><v>' . $serial . '</v></c><c r="H5" s="1"><f>7/8*100</f><v>87.5</v></c></row><row r="6"><c r="A6" t="inlineStr"><is><t>jan 26</t></is></c><c r="H6" s="1"><v>0</v></c></row></sheetData></worksheet>';
    $zip['xl/worksheets/sheet3.xml'] = '<worksheet xmlns="' . $ns . '"><sheetData><row r="5"><c r="A5" t="s"><v>0</v></c><c r="G5" t="s"><v>1</v></c><c r="H5" t="inlineStr"><is><t>92,5%</t></is></c></row></sheetData></worksheet>';
    unset($zip);
    $folhas = DadosPlanejamento::lerXlsx(file_get_contents($arquivo));
    $dados = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-23'));
    conferirPlanejamento($dados['folhas'][2]['nome'] === 'Projetos', 'Seleciona segunda aba por ordem');
    conferirPlanejamento($dados['folhas'][4]['nome'] === 'Usinas', 'Seleciona quarta aba por ordem');
    conferirPlanejamento($dados['folhas'][2]['atual']['percentual'] === 87.5, 'Usa H5 e data serial, ignora linha 4');
    conferirPlanejamento($dados['folhas'][4]['atual'] === ['percentual' => 92.5, 'status' => 'SIM'], 'Status e percentual');
    conferirPlanejamento($dados['cards'][1]['meta'] === 100, 'Meta 100% para SIM');
    conferirPlanejamento($dados['cards'][1]['percentual'] === 92.5 && $dados['cards'][1]['texto'] === null, 'Mantém percentual H ao mostrar meta');
    conferirPlanejamento(count($dados['rotulos']) === 12 && $dados['rotulos'][0] === 'jan 26', 'Eixo janeiro a dezembro');
    conferirPlanejamento($dados['folhas'][2]['serie'][0] === 0.0 && $dados['folhas'][2]['serie'][1] === null, 'Lacuna difere de zero');
    $outroAno = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2027-11-23'));
    conferirPlanejamento($outroAno['folhas'][2]['atual'] === null, 'Não mistura anos');
    conferirPlanejamento($outroAno['folhas'][2]['projetos_estimados_acumulados'] === array_fill(0, 12, null), 'Acumulado não inclui valores de outro ano');
    $folhas[4]['linhas'][0]['G'] = $celula(' em   andamento ');
    $dados = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-23'));
    conferirPlanejamento($dados['folhas'][4]['atual']['status'] === 'EM ANDAMENTO', 'Normaliza andamento');
    conferirPlanejamento($dados['cards'][1]['texto'] === null && $dados['cards'][1]['percentual'] === 92.5, 'Percentual H permanece visível durante andamento');
    unset($folhas[4]['linhas'][0]['H']);
    $dados = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-23'));
    conferirPlanejamento($dados['cards'][1]['texto'] === '-', 'Andamento quando H não informa percentual');
    conferirPlanejamento($dados['cards'][1]['meta'] === null, 'Andamento sem meta indevida');
    $folhas[4]['linhas'][] = $folhas[4]['linhas'][0];
    try {
        DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-23'));
        throw new LogicException('Mês duplicado não rejeitado');
    } catch (RuntimeException $erro) {
        conferirPlanejamento(str_contains($erro->getMessage(), 'mais de uma linha'), 'Mês duplicado explícito');
    }
    $zip = new PharData($arquivo);
    $zip['xl/worksheets/sheet9.xml'] = '<worksheet xmlns="' . $ns . '"><sheetData><row r="4"><c r="D4" t="inlineStr"><is><t>Percentual de Atendimento</t></is></c><c r="E4" t="inlineStr"><is><t>Meta Atingida?</t></is></c></row><row r="5"><c r="A5" t="s"><v>0</v></c><c r="D5" t="inlineStr"><is><t>100,0%&#10;(1 de 1 realizada no prazo)</t></is></c><c r="E5" t="inlineStr"><is><t>Sim&#10;(Meta Atingida)</t></is></c></row></sheetData></worksheet>';
    unset($zip);
    $novoFormato = DadosPlanejamento::resumir(DadosPlanejamento::lerXlsx(file_get_contents($arquivo)), new DateTimeImmutable('2026-11-23'));
    conferirPlanejamento($novoFormato['cards'][0]['percentual'] === null, 'Projetos não substitui H ausente por D');
    conferirPlanejamento($novoFormato['folhas'][2]['atual']['status'] === '', 'Status é lido somente em G, sem substituir por E');
    $zip = new PharData($arquivo);
    $zip['xl/worksheets/sheet9.xml'] = '<worksheet xmlns="' . $ns . '"><sheetData><row r="4"><c r="D4" t="inlineStr"><is><t>Percentual de Atendimento</t></is></c></row><row r="5"><c r="A5" t="inlineStr"><is><t>out/2026</t></is></c><c r="D5"><v>0.5</v></c><c r="H5" s="1"><v>100</v></c></row><row r="6"><c r="A6" t="s"><v>0</v></c><c r="D6"><v>1</v></c><c r="F6"><v>4</v></c><c r="H6" s="0"><v>75</v></c></row></sheetData></worksheet>';
    $zip['xl/worksheets/sheet3.xml'] = '<worksheet xmlns="' . $ns . '"><sheetData><row r="4"><c r="D4" t="inlineStr"><is><t>Percentual de Atendimento</t></is></c></row><row r="5"><c r="A5" t="s"><v>0</v></c><c r="D5"><v>1</v></c><c r="H5" s="1"><v>75</v></c></row><row r="6"><c r="A6" t="inlineStr"><is><t>dez 26</t></is></c><c r="D6"><v>1</v></c></row></sheetData></worksheet>';
    unset($zip);
    $usinasH = DadosPlanejamento::resumir(DadosPlanejamento::lerXlsx(file_get_contents($arquivo)), new DateTimeImmutable('2026-11-23'));
    conferirPlanejamento($usinasH['folhas'][2]['serie'][9] === 100.0 && $usinasH['folhas'][2]['serie'][10] === 75.0 && $usinasH['cards'][0]['percentual'] === 75.0, 'Projetos usa H: outubro 100%, novembro 75%, inclusive no card');
    conferirPlanejamento($usinasH['cards'][1]['percentual'] === 75.0 && $usinasH['folhas'][4]['serie'][10] === 75.0, 'Cards e gráfico de usinas usam H mesmo com D preenchida');
    conferirPlanejamento($usinasH['folhas'][4]['serie'][11] === null, 'H ausente não é substituída por D');
    conferirPlanejamento($usinasH['folhas'][2]['projetos_coluna_f_acumulados'][10] === 4.0, 'Leitor XLSX inclui a coluna F');
    conferirPlanejamento($usinasH['folhas'][2]['projetos_estimados_acumulados'] === array_fill(0, 12, null), 'Acumulado não usa H quando E está ausente');
    $folhas[2]['linhas'] = [
        ['A' => $celula('mar/2026'), 'E' => $celula('3', true), 'H' => $celula('75', true)],
        ['A' => $celula('jan/2026'), 'E' => $celula('2', true), 'H' => $celula('100', true)],
        ['A' => $celula('abr/2026'), 'E' => $celula('0', true)],
        ['A' => $celula('dez/2025'), 'E' => $celula('99', true)]
    ];
    $folhas[4]['linhas'] = [];
    $acumulado = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'))['folhas'][2]['projetos_estimados_acumulados'];
    conferirPlanejamento($acumulado === [2.0, null, 5.0, 5.0, null, null, null, null, null, null, null, null], 'Ordem cronológica, zero, lacunas e reinício anual do acumulado');
    $folhas[4]['linhas'] = [
        ['A' => $celula('nov/2026'), 'E' => $celula('4', true), 'H' => $celula('75', true)],
        ['A' => $celula('out/2026'), 'E' => $celula('6', true), 'H' => $celula('100', true)],
        ['A' => $celula('dez/2026'), 'E' => $celula('0', true)],
        ['A' => $celula('jan/2025'), 'E' => $celula('99', true)]
    ];
    $comparativo = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($comparativo['folhas'][4]['projetos_estimados_acumulados'] === [null, null, null, null, null, null, null, null, null, 6.0, 10.0, 10.0], 'Quarta aba acumula E em ordem e somente no ano atual');
    conferirPlanejamento($comparativo['folhas'][4]['serie'][10] === 75.0, 'Barras da quarta aba continuam usando H');
    conferirPlanejamento($comparativo['folhas'][2]['projetos_estimados_acumulados'] === $acumulado, 'Acumulados das duas abas são independentes');
    $folhas[2]['linhas'][0]['F'] = $celula('7', true);
    $folhas[2]['linhas'][1]['F'] = $celula('1', true);
    $folhas[2]['linhas'][2]['F'] = $celula('0', true);
    $folhas[2]['linhas'][3]['F'] = $celula('99', true);
    $serieF = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($serieF['folhas'][2]['projetos_coluna_f_acumulados'] === [1.0, null, 8.0, 8.0, null, null, null, null, null, null, null, null], 'Coluna F acumula por mês do ano atual, preservando zero e lacunas');
    conferirPlanejamento($serieF['folhas'][2]['projetos_estimados_acumulados'] === $acumulado && $serieF['folhas'][2]['serie'][2] === 75.0, 'Nova série não altera colunas E e H');
    conferirPlanejamento($serieF['folhas'][4]['projetos_coluna_f_acumulados'] === array_fill(0, 12, null), 'Coluna F ausente na quarta aba mantém lacunas');
    $folhas[4]['linhas'][0]['F'] = $celula('3', true);
    $folhas[4]['linhas'][1]['F'] = $celula('2', true);
    $folhas[4]['linhas'][2]['F'] = $celula('0', true);
    $folhas[4]['linhas'][3]['F'] = $celula('99', true);
    $serieUsinasF = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($serieUsinasF['folhas'][4]['projetos_coluna_f_acumulados'] === [null, null, null, null, null, null, null, null, null, 2.0, 5.0, 5.0], 'Coluna F da quarta aba acumula somente o ano atual em ordem mensal');
    conferirPlanejamento($serieUsinasF['folhas'][2] === $serieF['folhas'][2], 'Nova linha de usinas não altera projetos');
    conferirPlanejamento($serieUsinasF['folhas'][4]['projetos_estimados_acumulados'] === $comparativo['folhas'][4]['projetos_estimados_acumulados'] && $serieUsinasF['folhas'][4]['serie'][10] === 75.0, 'Séries E e H de usinas preservadas');
    conferirPlanejamento($serieUsinasF['resumo_anual']['previstos'] === 15.0 && $serieUsinasF['resumo_anual']['entregues'] === 13.0, 'Resumo anual soma E e F das duas abas sem somar acumulados repetidos');
    conferirPlanejamento(abs($serieUsinasF['resumo_anual']['percentual'] - 13 / 15 * 100) < 0.00001, 'Progresso usa entregues sobre previstos');
    conferirPlanejamento(count($serieUsinasF['cards']) === 2, 'Terceiro card antigo substituído pelo resumo anual');
    foreach ([2, 4] as $numero) {
        $folhas[$numero]['linhas'] = [['A' => $celula('jan/2026'), 'E' => $celula('0', true), 'F' => $celula('0', true)]];
    }
    $semPrevisao = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($semPrevisao['resumo_anual'] === ['previstos' => 0.0, 'entregues' => 0.0, 'percentual' => null], 'Zero previsto não divide por zero');
    unset($folhas[4]['linhas'][0]['E']);
    $incompleto = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($incompleto['resumo_anual']['previstos'] === null && $incompleto['resumo_anual']['percentual'] === null, 'Ausência em uma aba não aparece como total completo');
    $folhas[2]['linhas'] = [
        ['A' => $celula('jan/2026'), 'G' => $celula(' em   andamento ')],
        ['A' => $celula('dez/2026'), 'G' => $celula("Em andamento\n(Ciclo aberto)")],
        ['A' => $celula('dez/2025'), 'G' => $celula('EM ANDAMENTO')]
    ];
    $folhas[4]['linhas'] = [
        ['A' => $celula('nov/2026'), 'G' => $celula('EM ANDAMENTO')],
        ['A' => $celula('out/2026'), 'G' => $celula('SIM')],
        ['A' => $celula('dez/2026'), 'E' => $celula('EM ANDAMENTO')]
    ];
    $andamento = DadosPlanejamento::resumir($folhas, new DateTimeImmutable('2026-11-24'));
    conferirPlanejamento($andamento['em_andamento'] === 3, 'Conta G nas duas abas, inclui meses futuros do ano e ignora E e outros anos');
    conferirPlanejamento($semPrevisao['em_andamento'] === 0, 'Nenhum status em andamento resulta em zero');
} finally {
    unset($zip);
    if (is_file($arquivo)) { unlink($arquivo); }
}
echo $verificacoes . " verificações concluídas.\n";
