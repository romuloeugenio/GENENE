<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$falhar = static function ($mensagem, $codigo = 1) {
    fwrite(STDERR, $mensagem . PHP_EOL);
    exit($codigo);
};

if (!extension_loaded('curl')) {
    $falhar('A extensão cURL do PHP não está habilitada.');
}

$arquivoCredenciais = __DIR__ . '/zabbix.credentials.php';
if (!is_file($arquivoCredenciais)) {
    $falhar('Arquivo zabbix.credentials.php não encontrado.');
}

$credenciais = require $arquivoCredenciais;
if (!is_array($credenciais) || !isset($credenciais['api_url']) || !is_string($credenciais['api_url'])) {
    $falhar('Configure api_url no arquivo zabbix.credentials.php.');
}

$apiUrl = trim($credenciais['api_url']);
$partesUrl = parse_url($apiUrl);
if (
    filter_var($apiUrl, FILTER_VALIDATE_URL) === false
    || !is_array($partesUrl)
    || !isset($partesUrl['scheme'], $partesUrl['host'])
    || !in_array(strtolower($partesUrl['scheme']), ['http', 'https'], true)
) {
    $falhar('Informe uma URL HTTP ou HTTPS válida para a API do Zabbix.');
}

if (strtolower($partesUrl['scheme']) === 'http' && !in_array('--allow-http', $argv, true)) {
    $falhar('A URL usa HTTP sem criptografia. Use HTTPS ou confirme o risco com --allow-http.');
}

if (strpos($apiUrl, 'zabbix.example.com') !== false) {
    $falhar('Edite api_url em zabbix.credentials.php e informe o endereço real da API.');
}

$requisicao = [
    'jsonrpc' => '2.0',
    'method' => 'apiinfo.version',
    'params' => new stdClass(),
    'id' => 1
];

$curl = curl_init($apiUrl);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($requisicao, JSON_THROW_ON_ERROR),
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json-rpc'
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2
]);

$corpoResposta = curl_exec($curl);
$erroCurl = curl_error($curl);
$codigoHttp = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($corpoResposta === false) {
    $falhar('Falha ao conectar à API do Zabbix: ' . $erroCurl);
}

try {
    $resposta = json_decode($corpoResposta, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $excecao) {
    $falhar('A API respondeu com conteúdo que não é JSON válido (HTTP ' . $codigoHttp . ').');
}

if ($codigoHttp < 200 || $codigoHttp >= 300) {
    $falhar('A API do Zabbix respondeu HTTP ' . $codigoHttp . '.');
}

if (!is_array($resposta) || ($resposta['jsonrpc'] ?? null) !== '2.0' || ($resposta['id'] ?? null) !== 1) {
    $falhar('A resposta não corresponde ao formato esperado da API JSON-RPC do Zabbix.');
}

if (isset($resposta['error'])) {
    $mensagemErro = is_array($resposta['error'])
        ? ($resposta['error']['message'] ?? 'Erro JSON-RPC sem descrição.')
        : 'Erro JSON-RPC retornado pelo servidor.';
    $falhar('A API do Zabbix retornou um erro: ' . $mensagemErro);
}

if (!isset($resposta['result']) || !is_string($resposta['result'])) {
    $falhar('A resposta da API não contém a versão do Zabbix.');
}

fwrite(STDOUT, 'Conexão com a API do Zabbix realizada com sucesso.' . PHP_EOL);
fwrite(STDOUT, 'HTTP: ' . $codigoHttp . PHP_EOL);
fwrite(STDOUT, 'Versão da API: ' . $resposta['result'] . PHP_EOL);
