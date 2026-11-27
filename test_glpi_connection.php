<?php

/*
 * Teste independente de conexão com a API do GLPI.
 *
 * O que este script verifica:
 * 1. Lê as configurações locais do arquivo glpi.credentials.php.
 * 2. Autentica na API v2.3 usando OAuth 2.0 (password grant).
 * 3. Consulta uma amostra de chamados para confirmar acesso à API.
 *
 * Execute no terminal, a partir da pasta do projeto:
 *     php test_glpi_connection.php --allow-http
 *
 * A opção --allow-http é necessária porque o endereço configurado usa HTTP.
 * HTTP não criptografa a comunicação. Use esta opção somente após aceitar
 * esse risco; prefira configurar HTTPS no servidor GLPI.
 *
 * Este script não mostra nem grava a senha, o segredo OAuth ou o token recebido.
 */

/*
 * Não permita que o script seja executado pelo navegador. As credenciais só
 * devem ser enviadas quando o operador inicia o teste no terminal.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Procura a opção explícita --allow-http entre os argumentos recebidos.
 * Sem essa confirmação, a execução é interrompida antes do envio de segredos.
 */
$permitirHttp = in_array('--allow-http', $argv, true);

/*
 * Carrega configurações que não devem ser publicadas no Git. Esse arquivo
 * contém a URL, o client ID, o client secret e as credenciais do usuário GLPI.
 */
$arquivoCredenciais = __DIR__ . '/glpi.credentials.php';
if (!is_file($arquivoCredenciais)) {
    fwrite(STDERR, "Erro: o arquivo glpi.credentials.php não foi encontrado.\n");
    exit(1);
}

$credenciais = require $arquivoCredenciais;
if (!is_array($credenciais)) {
    fwrite(STDERR, "Erro: o arquivo glpi.credentials.php não retornou uma configuração válida.\n");
    exit(1);
}

/*
 * Confirma que todos os valores necessários existem antes de tentar conectar.
 * O teste usa usuário e senha, além das credenciais do cliente OAuth.
 */
$camposObrigatorios = array(
    'api_url',
    'glpi_client_id',
    'glpi_client_secret',
    'glpi_username',
    'glpi_password'
);

foreach ($camposObrigatorios as $nomeCampo) {
    if (
        !isset($credenciais[$nomeCampo])
        || !is_string($credenciais[$nomeCampo])
        || trim($credenciais[$nomeCampo]) === ''
    ) {
        fwrite(
            STDERR,
            "Erro: preencha o campo \"" . $nomeCampo . "\" em glpi.credentials.php.\n"
        );
        exit(1);
    }
}

/*
 * Remove barras finais para compor os endereços /token e /v2.3/Assistance/Ticket.
 */
$urlBaseApi = rtrim($credenciais['api_url'], '/');
$protocolo = parse_url($urlBaseApi, PHP_URL_SCHEME);

if ($protocolo !== 'http' && $protocolo !== 'https') {
    fwrite(STDERR, "Erro: api_url deve começar com http:// ou https://.\n");
    exit(1);
}

if ($protocolo === 'http' && !$permitirHttp) {
    fwrite(
        STDERR,
        "Execução interrompida: a API usa HTTP sem criptografia. "
        . "Confirme o risco executando novamente com --allow-http.\n"
    );
    exit(1);
}

/*
 * Envia uma requisição HTTP e devolve o código de status e o corpo da resposta.
 *
 * A extensão cURL não está habilitada neste ambiente, então o teste usa os
 * recursos HTTP nativos do PHP (file_get_contents e stream_context_create).
 * A validação de certificado permanece ativa para conexões HTTPS.
 */
function enviarRequisicaoGlpi($url, $metodo, $cabecalhos, $corpo = null)
{
    $opcoesHttp = array(
        'method' => $metodo,
        'header' => implode("\r\n", $cabecalhos),
        'timeout' => 30,
        'ignore_errors' => true,
        'follow_location' => 0
    );

    if ($corpo !== null) {
        $opcoesHttp['content'] = $corpo;
    }

    $opcoes = array(
        'http' => $opcoesHttp,
        'ssl' => array(
            'verify_peer' => true,
            'verify_peer_name' => true
        )
    );

    /*
     * file_get_contents emite um aviso quando há erro de rede. Capturamos
     * somente esse aviso para exibir uma mensagem clara, restaurando depois
     * o manipulador original do PHP.
     */
    $avisoRequisicao = '';
    set_error_handler(
        function ($nivel, $mensagem) use (&$avisoRequisicao) {
            $avisoRequisicao = $mensagem;
            return true;
        }
    );

    try {
        $corpoResposta = file_get_contents(
            $url,
            false,
            stream_context_create($opcoes)
        );
    } finally {
        restore_error_handler();
    }

    if ($corpoResposta === false) {
        if ($avisoRequisicao === '') {
            $avisoRequisicao = 'erro de transporte sem detalhes fornecidos pelo PHP';
        }

        throw new RuntimeException(
            'Não foi possível conectar ao GLPI: ' . $avisoRequisicao
        );
    }

    /*
     * A variável $http_response_header é criada pelo PHP para esta requisição.
     * Lemos o status HTTP sem imprimir o corpo, que pode conter informações
     * internas da API.
     */
    $statusHttp = 0;
    foreach ($http_response_header as $linhaCabecalho) {
        if (preg_match('/^HTTP\/\S+\s+([0-9]{3})/', $linhaCabecalho, $partes)) {
            $statusHttp = (int) $partes[1];
        }
    }

    return array(
        'status' => $statusHttp,
        'body' => $corpoResposta
    );
}

try {
    /*
     * ETAPA 1: obter um token temporário OAuth.
     *
     * O endpoint /token recebe o client ID, client secret, nome de usuário,
     * senha e escopo. A senha e o segredo são enviados no corpo POST; não são
     * colocados na URL nem exibidos no terminal.
     */
    echo "Etapa 1/2: autenticando no GLPI...\n";

    $dadosAutenticacao = array(
        'grant_type' => 'password',
        'client_id' => $credenciais['glpi_client_id'],
        'client_secret' => $credenciais['glpi_client_secret'],
        'username' => $credenciais['glpi_username'],
        'password' => $credenciais['glpi_password'],
        'scope' => 'api'
    );

    $corpoAutenticacao = http_build_query($dadosAutenticacao);
    $respostaToken = enviarRequisicaoGlpi(
        $urlBaseApi . '/token',
        'POST',
        array(
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded'
        ),
        $corpoAutenticacao
    );

    $dadosToken = json_decode($respostaToken['body'], true);

    if (
        $respostaToken['status'] < 200
        || $respostaToken['status'] >= 300
        || !is_array($dadosToken)
        || !isset($dadosToken['access_token'])
        || !is_string($dadosToken['access_token'])
        || $dadosToken['access_token'] === ''
    ) {
        throw new RuntimeException(
            'O GLPI recusou a autenticação OAuth (HTTP '
            . $respostaToken['status']
            . '). Confira o cliente OAuth, o usuário, a senha e o escopo api.'
        );
    }

    echo "Autenticação aceita.\n";

    /*
     * ETAPA 2: consultar até um chamado para comprovar que o token permite
     * acessar o endpoint de chamados. O filtro limita a amostra a 2026.
     */
    echo "Etapa 2/2: verificando acesso aos chamados...\n";

    $parametrosConsulta = array(
        'filter' => 'date=ge=2026-01-01;date=lt=2027-01-01',
        'limit' => 1,
        'start' => 0
    );
    $consultaCodificada = http_build_query($parametrosConsulta);
    $cabecalhosConsulta = array(
        'Accept: application/json',
        'Authorization: Bearer ' . $dadosToken['access_token']
    );

    $respostaChamados = enviarRequisicaoGlpi(
        $urlBaseApi . '/v2.3/Assistance/Ticket?' . $consultaCodificada,
        'GET',
        $cabecalhosConsulta
    );

    if ($respostaChamados['status'] < 200 || $respostaChamados['status'] >= 300) {
        throw new RuntimeException(
            'A autenticação funcionou, mas o endpoint de chamados respondeu HTTP '
            . $respostaChamados['status']
            . '. Confira o escopo api e as permissões do usuário.'
        );
    }

    $listaChamados = json_decode($respostaChamados['body'], true);
    if (!is_array($listaChamados)) {
        throw new RuntimeException(
            'O endpoint de chamados respondeu com JSON inválido.'
        );
    }

    /*
     * A resposta deve ser uma lista numérica. Esta verificação é escrita sem
     * array_is_list para manter compatibilidade com versões antigas do PHP.
     */
    $respostaEhLista = true;
    $indiceEsperado = 0;
    foreach ($listaChamados as $indice => $chamado) {
        if ($indice !== $indiceEsperado) {
            $respostaEhLista = false;
            break;
        }
        $indiceEsperado++;
    }

    if (!$respostaEhLista) {
        throw new RuntimeException(
            'O endpoint de chamados respondeu em um formato diferente de uma lista.'
        );
    }

    /*
     * Se a amostra contiver um chamado, confirma que os campos necessários
     * para o relatório existem. Não mostra nenhum dado do chamado.
     */
    if (isset($listaChamados[0])) {
        if (
            !is_array($listaChamados[0])
            || !isset($listaChamados[0]['date'])
            || !array_key_exists('date_solve', $listaChamados[0])
        ) {
            throw new RuntimeException(
                'A API respondeu, mas não trouxe os campos date e date_solve.'
            );
        }
    }

    echo "Sucesso: conexão, autenticação e consulta de chamados concluídas.\n";
    echo 'Chamados recebidos na amostra: ' . count($listaChamados) . "\n";
} catch (Throwable $erro) {
    /*
     * A mensagem de erro descreve a etapa que falhou, mas nunca inclui o corpo
     * da resposta nem os valores de client secret, senha ou token OAuth.
     */
    fwrite(STDERR, 'Falha no teste: ' . $erro->getMessage() . "\n");
    exit(1);
}
