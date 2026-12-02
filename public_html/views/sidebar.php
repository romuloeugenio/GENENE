<?php

if (!isset($titulo)) {
    http_response_code(403);
    exit('Acesse uma página do sistema.');
}

?>
        <aside class="menu<?= !empty($menuCompacto) ? ' menu--compacto' : '' ?>" id="menu">
            <nav aria-label="Menu principal">
                <?php
                $paginaMenu = basename($_SERVER['SCRIPT_NAME'] ?? '');
                $dashboardSubmenuAberto = in_array($paginaMenu, [
                    'dashusina.php',
                    'dashboard.php',
                    'dash_rede.php',
                    'zabbix_disponibilidade.php',
                    'glpi_relatorio.php',
                    'dash_planejamento.php'
                ], true);
                ?>
                <details class="menu-grupo-dashboard" <?= $dashboardSubmenuAberto ? 'open' : '' ?>>
                    <summary class="<?= $dashboardSubmenuAberto ? 'ativo' : '' ?>">DASHBOARD</summary>
                    <div class="menu-submenu-dashboard">
                        <a href="<?= escapar(endereco('views/dashusina.php')) ?>">Dashboard por Usina</a>
                        <a href="<?= escapar(endereco('views/dashboard.php')) ?>">Dashboard Todas Usinas</a>
                        <a href="<?= escapar(endereco('views/dash_rede.php')) ?>">Dashboard da Rede</a>
                        <a href="<?= escapar(endereco('views/zabbix_disponibilidade.php')) ?>">Dash Zabbix</a>
                        <a href="<?= escapar(endereco('views/glpi_relatorio.php')) ?>">Dash GLPI</a>
                        <a href="<?= escapar(endereco('views/dash_planejamento.php')) ?>">Dash Planejamento</a>
                    </div>
                </details>

                <?php if (ehAdministrador() && podeEditar() && podeExcluir()): ?>
                    <a href="<?= escapar(endereco('views/usuarios/index_usuarios.php')) ?>">Usuários</a>
                <?php endif; ?>

                <a href="<?= escapar(endereco('views/usinas/index_usinas.php')) ?>">Usinas</a>
                <a href="<?= escapar(endereco('views/tecnicos/index_tecnicos.php')) ?>">Técnicos</a>
                <a href="<?= escapar(endereco('views/producao/index_producao.php')) ?>">Produção de Energia</a>
                <a href="<?= escapar(endereco('views/producao_estimada/index_producao_estimada.php')) ?>">Produção Estimada</a>
                <a href="<?= escapar(endereco('views/despesas/index_despesas.php')) ?>">Despesas</a>
                <a href="<?= escapar(endereco('views/categoria/index_categoria.php')) ?>">Categorias</a>
            </nav>
        </aside>
