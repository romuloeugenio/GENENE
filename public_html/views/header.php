<?php

if (!isset($titulo)) {
    http_response_code(403);
    exit('Acesse uma página do sistema.');
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= escapar($titulo) ?> - <?= escapar(NOME_EMPRESA) ?></title>
        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        <link rel="stylesheet" href="<?= escapar(endereco('assets/css/custom.css')) ?>?v=<?= (int) filemtime(__DIR__ . '/../assets/css/custom.css') ?>">
        <link rel="stylesheet" href="<?= escapar(endereco('assets/css/paineis.css')) ?>?v=<?= substr(hash_file('sha256', __DIR__ . '/../assets/css/paineis.css'), 0, 12) ?>">

        <?php if (!empty($carregarBibliotecaGraficos)): ?>
            <script>
                window.glpiChartReady = new Promise(function (resolve, reject) {
                    const sources = [
                        'https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js',
                        'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.5.1/chart.umd.min.js'
                    ];
                    let sourceIndex = 0;
                    const loadNextSource = function () {
                        if (typeof window.Chart !== 'undefined') {
                            resolve(window.Chart);
                            return;
                        }
                        if (sourceIndex >= sources.length) {
                            reject(new Error('Não foi possível carregar o Chart.js pelos CDNs configurados.'));
                            return;
                        }
                        const script = document.createElement('script');
                        script.src = sources[sourceIndex++];
                        script.onload = loadNextSource;
                        script.onerror = loadNextSource;
                        document.head.appendChild(script);
                    };
                    loadNextSource();
                });
            </script>
        <?php elseif ($titulo === 'Dashboard'): ?>
            <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
        <?php endif; ?>

        <script defer src="<?= escapar(endereco('assets/js/main.js')) ?>?v=<?= (int) filemtime(__DIR__ . '/../assets/js/main.js') ?>"></script>
    </head>
    <body<?= !empty($dashboardEmbed) ? ' class="dashboard-embutido"' : '' ?>>
        <?php if (empty($dashboardEmbed)): ?>
        <header class="barra-superior">
            <div>
                <button type="button" id="alternar-menu" class="botao secundario" aria-controls="menu" aria-expanded="true">Menu</button>
                <strong><?= escapar(NOME_EMPRESA) ?></strong>
            </div>

            <div>
                <span><?= escapar($_SESSION['nome']) ?></span>
                <form method="post" action="<?= escapar(endereco('logout.php')) ?>">
                    <input type="hidden" name="token" value="<?= escapar(obterToken()) ?>">
                    <button type="submit" class="botao secundario">Sair</button>
                </form>
            </div>
        </header>

        <?php require __DIR__ . '/sidebar.php'; ?>
        <?php endif; ?>

        <main class="conteudo<?= !empty($dashboardEmbed) ? ' conteudo--incorporado' : '' ?><?= !empty($dashboardLayoutKpis) ? ' glpi-dashboard-kpis' : '' ?>">
            <?php if (empty($dashboardEmbed)): ?>
                <h1><?= escapar($titulo) ?></h1>
            <?php endif; ?>

            <?php if (lerCampo($_GET, 'msg') === 'sucesso'): ?>
                <div class="aviso sucesso" role="status">Operação realizada com sucesso.</div>
            <?php endif; ?>

            <?php if (lerCampo($_GET, 'error') === '1'): ?>
                <div class="aviso erro" role="alert">
                    <?= escapar($_SESSION['mensagem_erro'] ?? 'Não foi possível concluir a operação.') ?>
                </div>
                <?php unset($_SESSION['mensagem_erro']); ?>
            <?php endif; ?>
