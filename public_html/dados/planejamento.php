<?php

/** Leitura do Google Sheets e regras dos indicadores, sem HTML. */
final class DadosPlanejamento
{
    public static function carregar(string $link, DateTimeImmutable $hoje): array
    {
        if (!preg_match('~^https://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)(?:/|$)~', $link, $partes)) {
            throw new RuntimeException('Informe um link válido do Google Sheets.');
        }
        if (!in_array('https', stream_get_wrappers(), true) || !filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Habilite OpenSSL e allow_url_fopen no PHP do servidor para consultar o Google Sheets por HTTPS.');
        }
        $url = 'https://docs.google.com/spreadsheets/d/' . $partes[1] . '/export?format=xlsx&consulta=' . time();
        $contexto = stream_context_create(['http' => [
            'timeout' => 25, 'ignore_errors' => true, 'follow_location' => 1,
            'max_redirects' => 5, 'header' => "Accept: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\nCache-Control: no-cache\r\n"
        ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $conteudo = @file_get_contents($url, false, $contexto, 0, 15 * 1024 * 1024 + 1);
        $status = 0;
        foreach ($http_response_header ?? [] as $cabecalho) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $cabecalho, $codigo)) {
                $status = (int) $codigo[1];
            }
        }
        if (in_array($status, [401, 403], true)) {
            throw new RuntimeException('A planilha não permite leitura pelo link. No Google Sheets, selecione Compartilhar → Acesso geral → Qualquer pessoa com o link → Leitor.');
        }
        if ($conteudo === false || $status !== 200) {
            throw new RuntimeException('Não foi possível consultar a planilha. Confira o link e tente novamente.');
        }
        if (strlen($conteudo) > 15 * 1024 * 1024 || substr($conteudo, 0, 2) !== 'PK') {
            throw new RuntimeException('A resposta não é uma planilha válida ou excede o limite de 15 MB. Confira a permissão de leitura e download.');
        }
        return self::resumir(self::lerXlsx($conteudo), $hoje);
    }

    /** Resolve a segunda e quarta abas pela ordem do workbook, não pelo gid do link. */
    public static function lerXlsx(string $conteudo): array
    {
        if (!class_exists('PharData') || !function_exists('simplexml_load_string')) {
            throw new RuntimeException('Ative as extensões Phar e SimpleXML do PHP para ler a planilha.');
        }
        $temporario = tempnam(sys_get_temp_dir(), 'planejamento_');
        if ($temporario === false) {
            throw new RuntimeException('Não foi possível preparar a leitura da planilha.');
        }
        $arquivo = $temporario . '.zip';
        try {
            if (!rename($temporario, $arquivo) || file_put_contents($arquivo, $conteudo) === false) {
                throw new RuntimeException('Não foi possível ler o arquivo temporário.');
            }
            $zip = new PharData($arquivo);
            $xml = static function (string $caminho) use ($zip): SimpleXMLElement {
                if (!isset($zip[$caminho]) || $zip[$caminho]->getSize() > 30 * 1024 * 1024) {
                    throw new RuntimeException('Estrutura da planilha ausente ou grande demais.');
                }
                $texto = $zip[$caminho]->getContent();
                if (stripos($texto, '<!DOCTYPE') !== false) {
                    throw new RuntimeException('Formato XML não permitido na planilha.');
                }
                $anterior = libxml_use_internal_errors(true);
                try {
                    $resultado = simplexml_load_string($texto, SimpleXMLElement::class, LIBXML_NONET);
                    if ($resultado === false) {
                        throw new RuntimeException('Não foi possível interpretar a estrutura da planilha.');
                    }
                    return $resultado;
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($anterior);
                }
            };
            $workbook = $xml('xl/workbook.xml');
            $abas = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]');
            if (count($abas) < 4) {
                throw new RuntimeException('A planilha precisa conter pelo menos quatro abas.');
            }
            $relacoes = [];
            foreach ($xml('xl/_rels/workbook.xml.rels')->children() as $relacao) {
                if ((string) $relacao['TargetMode'] !== 'External') {
                    $relacoes[(string) $relacao['Id']] = (string) $relacao['Target'];
                }
            }
            $strings = [];
            if (isset($zip['xl/sharedStrings.xml'])) {
                foreach ($xml('xl/sharedStrings.xml')->children() as $item) {
                    $strings[] = implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]')));
                }
            }
            $propriedades = $workbook->xpath('//*[local-name()="workbookPr"]');
            $usa1904 = isset($propriedades[0]) && in_array((string) $propriedades[0]['date1904'], ['1', 'true'], true);
            $folhas = [];
            foreach ([2, 4] as $numero) {
                $aba = $abas[$numero - 1];
                $id = (string) $aba->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $alvo = $relacoes[$id] ?? '';
                $caminho = str_starts_with($alvo, '/') ? ltrim($alvo, '/') : 'xl/' . $alvo;
                if ($alvo === '' || str_contains($caminho, '..') || !str_starts_with($caminho, 'xl/')) {
                    throw new RuntimeException('Referência de aba inválida.');
                }
                $linhas = [];
                foreach ($xml($caminho)->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $linha) {
                    if ((int) $linha['r'] < 4) {
                        continue;
                    }
                    $valores = [];
                    foreach ($linha->children() as $celula) {
                        $coluna = preg_replace('/\d+/', '', (string) $celula['r']);
                        if (!in_array($coluna, ['A', 'D', 'E', 'F', 'G', 'H'], true)) {
                            continue;
                        }
                        $tipo = (string) $celula['t'];
                        $valor = (string) $celula->v;
                        if ($tipo === 's') {
                            $valor = $strings[(int) $valor] ?? '';
                        } elseif ($tipo === 'inlineStr') {
                            $valor = implode('', array_map('strval', $celula->xpath('.//*[local-name()="t"]')));
                        }
                        $valores[$coluna] = ['valor' => $valor, 'numero' => ($tipo === '' || $tipo === 'n') && is_numeric($valor)];
                    }
                    if ((int) $linha['r'] === 4) {
                        continue;
                    }
                    if (trim($valores['A']['valor'] ?? '') !== '') {
                        $linhas[] = $valores;
                    }
                }
                $folhas[$numero] = ['nome' => (string) $aba['name'], 'linhas' => $linhas, 'data1904' => $usa1904];
            }
            return $folhas;
        } catch (UnexpectedValueException | BadMethodCallException $erro) {
            throw new RuntimeException('Não foi possível abrir a planilha exportada pelo Google Sheets.', 0, $erro);
        } finally {
            unset($xml, $zip);
            if (is_file($arquivo)) { unlink($arquivo); }
            if (is_file($temporario)) { unlink($temporario); }
        }
    }

    public static function periodo(array $celula, bool $data1904 = false): ?string
    {
        $texto = trim($celula['valor']);
        if ($celula['numero']) {
            $dias = (int) floor((float) $texto);
            if ($dias < 1 || $dias > 2958465) { return null; }
            return (new DateTimeImmutable($data1904 ? '1904-01-01' : '1899-12-30'))->modify('+' . $dias . ' days')->format('Y-m');
        }
        $mes = $ano = null;
        if (preg_match('/^(\d{4})-(\d{1,2})(?:-\d{2}(?:T.*)?)?$/', $texto, $m)) {
            [, $ano, $mes] = $m;
        } elseif (preg_match('~^(?:\d{1,2}/)?(\d{1,2})/(\d{2}|\d{4})$~', $texto, $m)) {
            [, $mes, $ano] = $m;
        } elseif (preg_match('~^([\p{L}]+)\.?[\s/.-]+(\d{2}|\d{4})$~u', $texto, $m)) {
            $meses = ['jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6,
                'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12];
            $mes = $meses[strtolower(substr($m[1], 0, 3))] ?? null;
            $ano = $m[2];
        }
        if ($mes === null || $ano === null) { return null; }
        $ano = (int) $ano < 100 ? 2000 + (int) $ano : (int) $ano;
        return checkdate((int) $mes, 1, $ano) ? sprintf('%04d-%02d', $ano, $mes) : null;
    }

    public static function percentual(?array $celula): ?float
    {
        if ($celula === null) { return null; }
        $texto = trim($celula['valor']);
        if ($celula['numero']) {
            // Regra da planilha: o número em H já é o percentual (75 = 75%).
            return (float) $texto;
        }
        // Algumas células contêm o percentual na primeira linha e uma explicação abaixo.
        $primeiraLinha = trim(preg_split('/\R/u', $texto)[0]);
        if (!preg_match('/^([+-]?\d+(?:[.,]\d+)?)\s*%?$/', $primeiraLinha, $m)) { return null; }
        return (float) str_replace(',', '.', $m[1]);
    }

    public static function resumir(array $folhas, DateTimeImmutable $hoje): array
    {
        $ano = $hoje->format('Y');
        $referencia = $hoje->format('Y-m');
        $meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $resultado = ['referencia' => $meses[(int) $hoje->format('n') - 1] . '/' . $ano,
            'rotulos' => array_map(static fn($mes) => $mes . ' ' . $hoje->format('y'), $meses), 'folhas' => []];
        $resultado['em_andamento'] = 0;
        foreach ([2, 4] as $numero) {
            $serie = array_fill(0, 12, null);
            $estimadosMensais = array_fill(0, 12, null);
            $projetosColunaF = array_fill(0, 12, null);
            $atual = null;
            $encontrados = [];
            foreach ($folhas[$numero]['linhas'] as $linha) {
                $periodo = self::periodo($linha['A'], $folhas[$numero]['data1904']);
                if ($periodo === null || substr($periodo, 0, 4) !== $ano) { continue; }
                if (isset($encontrados[$periodo])) {
                    throw new RuntimeException('Há mais de uma linha para ' . $periodo . ' na aba ' . $folhas[$numero]['nome'] . '. Mantenha uma linha de resumo por mês.');
                }
                $encontrados[$periodo] = true;
                $status = strtoupper(trim(preg_replace('/\s+/u', ' ', preg_split('/\R/u', trim($linha['G']['valor'] ?? ''))[0])));
                if ($status === 'EM ANDAMENTO') {
                    $resultado['em_andamento']++;
                }
                $percentual = self::percentual($linha['H'] ?? null);
                $serie[(int) substr($periodo, 5, 2) - 1] = $percentual;
                $estimadosMensais[(int) substr($periodo, 5, 2) - 1] = self::percentual($linha['E'] ?? null);
                $projetosColunaF[(int) substr($periodo, 5, 2) - 1] = self::percentual($linha['F'] ?? null);
                if ($periodo === $referencia) {
                    $atual = ['percentual' => $percentual, 'status' => $status];
                }
            }
            $resultado['folhas'][$numero] = ['nome' => $folhas[$numero]['nome'], 'serie' => $serie, 'atual' => $atual];
            $seriesAcumular = ['projetos_estimados_acumulados' => $estimadosMensais];
            $seriesAcumular['projetos_coluna_f_acumulados'] = $projetosColunaF;
            foreach ($seriesAcumular as $chave => $mensais) {
                $total = 0;
                $acumulados = [];
                foreach ($mensais as $valor) {
                    if ($valor === null) {
                        $acumulados[] = null;
                        continue;
                    }
                    $total += $valor;
                    $acumulados[] = $total;
                }
                $resultado['folhas'][$numero][$chave] = $acumulados;
                $resultado['folhas'][$numero]['totais'][$chave] = count(array_filter($mensais, static fn($valor) => $valor !== null)) > 0 ? $total : null;
            }
        }
        $totaisAnuais = [];
        foreach (['previstos' => 'projetos_estimados_acumulados', 'entregues' => 'projetos_coluna_f_acumulados'] as $nomeTotal => $chave) {
            $totalProjetos = $resultado['folhas'][2]['totais'][$chave];
            $totalUsinas = $resultado['folhas'][4]['totais'][$chave];
            $totaisAnuais[$nomeTotal] = $totalProjetos === null || $totalUsinas === null ? null : $totalProjetos + $totalUsinas;
        }
        $totaisAnuais['percentual'] = $totaisAnuais['previstos'] !== null && $totaisAnuais['previstos'] > 0 && $totaisAnuais['entregues'] !== null
            ? $totaisAnuais['entregues'] / $totaisAnuais['previstos'] * 100 : null;
        $resultado['resumo_anual'] = $totaisAnuais;
        $resultado['cards'] = [];
        foreach ([
            ['titulo' => 'Entrega de Projetos', 'folha' => 2, 'cor' => 'azul', 'andamento' => null],
            ['titulo' => 'Entregas por Usinas', 'folha' => 4, 'cor' => 'verde', 'andamento' => '-']
        ] as $card) {
            $atual = $resultado['folhas'][$card['folha']]['atual'];
            $emAndamento = $card['folha'] === 4 && ($atual['status'] ?? '') === 'EM ANDAMENTO';
            $card['percentual'] = $atual['percentual'] ?? null;
            $card['texto'] = $emAndamento && $card['percentual'] === null ? $card['andamento'] : null;
            $card['meta'] = $card['folha'] === 4 && ($atual['status'] ?? '') === 'SIM' ? 100 : null;
            $card['aviso'] = $atual === null ? 'Sem registro para este mês.'
                : ($atual['percentual'] === null
                    ? 'A coluna H não retornou um percentual para este mês na aba "' . $resultado['folhas'][$card['folha']]['nome'] . '".' : '');
            $resultado['cards'][] = $card;
        }
        return $resultado;
    }
}
