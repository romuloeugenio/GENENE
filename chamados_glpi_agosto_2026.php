<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function falhar($mensagem, $codigo = 1)
{
    fwrite(STDERR, $mensagem . PHP_EOL);
    exit($codigo);
}

$permitirHttp = in_array('--allow-http', $argv, true);
$arquivoCredenciais = __DIR__ . '/glpi.credentials.php';
if (!is_file($arquivoCredenciais)) {
    falhar('Arquivo glpi.credentials.php não encontrado.');
}

$credenciais = require $arquivoCredenciais;
if (!is_array($credenciais)) {
    falhar('Arquivo glpi.credentials.php inválido.');
}

foreach (['api_url', 'glpi_client_id', 'glpi_client_secret', 'glpi_username', 'glpi_password'] as $campo) {
    if (!isset($credenciais[$campo]) || !is_string($credenciais[$campo]) || trim($credenciais[$campo]) === '') {
        falhar('Preencha api_url, credenciais OAuth e usuário GLPI no arquivo glpi.credentials.php.');
    }
}

$apiUrl = rtrim($credenciais['api_url'], '/');
$esquema = parse_url($apiUrl, PHP_URL_SCHEME);
if (!in_array($esquema, ['http', 'https'], true)) {
    falhar('A URL da API deve usar HTTP ou HTTPS.');
}
if ($esquema === 'http' && !$permitirHttp) {
    falhar('A API está configurada com HTTP sem criptografia. Use HTTPS ou confirme o risco com --allow-http.');
}

$requisitar = static function ($url, $metodo, array $cabecalhos, $corpo = null) {
    $opcoes = [
        'http' => [
            'method' => $metodo,
            'header' => implode("\r\n", $cabecalhos),
            'timeout' => 45,
            'ignore_errors' => true,
            'follow_location' => 0
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true
        ]
    ];
    if ($corpo !== null) {
        $opcoes['http']['content'] = $corpo;
    }

    $aviso = '';
    set_error_handler(static function ($severidade, $mensagem) use (&$aviso) {
        $aviso = $mensagem;
        return true;
    });
    try {
        $resposta = file_get_contents($url, false, stream_context_create($opcoes));
    } finally {
        restore_error_handler();
    }
    if ($resposta === false) {
        throw new RuntimeException('Falha de conexão com o GLPI: ' . ($aviso !== '' ? $aviso : 'erro de transporte não identificado.'));
    }

    $status = 0;
    foreach ($http_response_header as $cabecalho) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $cabecalho, $correspondencia)) {
            $status = (int) $correspondencia[1];
        }
    }

    return [$status, $resposta];
};

$ehLista = static function (array $valores) {
    return $valores === [] || array_keys($valores) === range(0, count($valores) - 1);
};

try {
    [$statusToken, $respostaToken] = $requisitar(
        $apiUrl . '/token',
        'POST',
        ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'grant_type' => 'password',
            'client_id' => $credenciais['glpi_client_id'],
            'client_secret' => $credenciais['glpi_client_secret'],
            'username' => $credenciais['glpi_username'],
            'password' => $credenciais['glpi_password'],
            'scope' => 'api'
        ])
    );
    $dadosToken = json_decode($respostaToken, true);
    if ($statusToken < 200 || $statusToken >= 300 || !is_array($dadosToken) || empty($dadosToken['access_token'])) {
        throw new RuntimeException('O GLPI recusou a autenticação OAuth (HTTP ' . $statusToken . ').');
    }

    $filtro = 'date=ge=2026-08-01;date=lt=2026-09-01';
    $inicio = 0;
    $limite = 100;
    $chamados = [];
    do {
        $consulta = http_build_query([
            'filter' => $filtro,
            'start' => $inicio,
            'limit' => $limite
        ]);
        [$statusPagina, $respostaPagina] = $requisitar(
            $apiUrl . '/v2.3/Assistance/Ticket?' . $consulta,
            'GET',
            [
                'Accept: application/json',
                'Authorization: Bearer ' . $dadosToken['access_token']
            ]
        );
        if ($statusPagina < 200 || $statusPagina >= 300) {
            throw new RuntimeException('A consulta de chamados respondeu HTTP ' . $statusPagina . '. Confira o escopo e as permissões do usuário.');
        }

        $itens = json_decode($respostaPagina, true);
        if (!is_array($itens)) {
            throw new RuntimeException('A API retornou JSON inválido ao consultar chamados.');
        }
        if (!$ehLista($itens) && isset($itens['data']) && is_array($itens['data'])) {
            $itens = $itens['data'];
        }
        if (!$ehLista($itens)) {
            throw new RuntimeException('A API retornou os chamados em formato inesperado.');
        }

        foreach ($itens as $chamado) {
            if (!is_array($chamado) || !isset($chamado['id'], $chamado['date']) || !is_string($chamado['date'])) {
                throw new RuntimeException('Um chamado não contém o ID ou a data de abertura esperados.');
            }

            $dataAbertura = new DateTimeImmutable($chamado['date']);
            $dataFechamento = $chamado['date_close'] ?? null;
            $horas = '';
            if (is_string($dataFechamento) && trim($dataFechamento) !== '') {
                $fechamento = new DateTimeImmutable($dataFechamento);
                $segundos = $fechamento->getTimestamp() - $dataAbertura->getTimestamp();
                if ($segundos < 0) {
                    throw new RuntimeException('O chamado ' . (int) $chamado['id'] . ' tem fechamento anterior à abertura.');
                }
                $horas = number_format($segundos / 3600, 2, '.', '');
            } else {
                $dataFechamento = '';
            }

            $chamados[] = [
                (int) $chamado['id'],
                $dataAbertura->format('d/m/Y H:i:s'),
                $dataFechamento === '' ? '' : (new DateTimeImmutable($dataFechamento))->format('d/m/Y H:i:s'),
                $horas
            ];
        }

        $quantidadePagina = count($itens);
        $inicio += $quantidadePagina;
    } while ($quantidadePagina === $limite);

    $escapar = static function ($valor) {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    echo '<!doctype html>' . PHP_EOL;
    echo '<html lang="pt-BR">' . PHP_EOL;
    echo '<head>' . PHP_EOL;
    echo '    <meta charset="utf-8">' . PHP_EOL;
    echo '    <meta name="viewport" content="width=device-width, initial-scale=1">' . PHP_EOL;
    echo '    <title>Chamados GLPI - Agosto de 2026</title>' . PHP_EOL;
    echo '    <style>' . PHP_EOL;
    echo '        body{font-family:Arial,sans-serif;margin:2rem;color:#1f2937;background:#f3f4f6}' . PHP_EOL;
    echo '        main{max-width:1100px;margin:auto;background:#fff;padding:1.5rem;border-radius:8px;box-shadow:0 2px 8px #00000014}' . PHP_EOL;
    echo '        h1{margin-top:0} .resumo{color:#4b5563;margin-bottom:1rem}' . PHP_EOL;
    echo '        .tabela{overflow-x:auto} table{width:100%;border-collapse:collapse}' . PHP_EOL;
    echo '        th,td{padding:.75rem;text-align:left;border-bottom:1px solid #e5e7eb;white-space:nowrap}' . PHP_EOL;
    echo '        th{background:#f9fafb} tbody tr:hover{background:#f9fafb}' . PHP_EOL;
    echo '        td.numero{text-align:right;font-variant-numeric:tabular-nums}' . PHP_EOL;
    echo '        @media(max-width:600px){body{margin:.5rem}main{padding:1rem}}' . PHP_EOL;
    echo '    </style>' . PHP_EOL;
    echo '</head>' . PHP_EOL;
    echo '<body><main>' . PHP_EOL;
    echo '    <h1>Chamados abertos em agosto de 2026</h1>' . PHP_EOL;
    echo '    <p class="resumo">Total: ' . count($chamados) . ' chamado(s). As horas representam o tempo corrido entre abertura e fechamento; chamados sem fechamento ficam sem duração.</p>' . PHP_EOL;
    echo '    <div class="tabela"><table>' . PHP_EOL;
    echo '        <thead><tr><th>ID do chamado</th><th>Data de abertura</th><th>Data de fechamento</th><th>Horas corridas</th></tr></thead>' . PHP_EOL;
    echo '        <tbody>' . PHP_EOL;
    foreach ($chamados as $linha) {
        echo '            <tr>';
        echo '<td class="numero">' . $escapar($linha[0]) . '</td>';
        echo '<td>' . $escapar($linha[1]) . '</td>';
        echo '<td>' . ($linha[2] === '' ? 'Em aberto' : $escapar($linha[2])) . '</td>';
        echo '<td class="numero">' . ($linha[3] === '' ? '—' : $escapar($linha[3])) . '</td>';
        echo '</tr>' . PHP_EOL;
    }
    echo '        </tbody>' . PHP_EOL;
    echo '    </table></div>' . PHP_EOL;
    echo '</main></body></html>' . PHP_EOL;
} catch (Throwable $excecao) {
    falhar($excecao->getMessage());
}
