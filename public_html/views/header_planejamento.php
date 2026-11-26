<?php
if (!isset($titulo)) {
    http_response_code(403);
    exit('Acesse uma página do sistema.');
}

// Mesmo cabeçalho, sidebar, CSS e controle de menu usados pelo dashboard.php.
$menuCompacto = true;
require __DIR__ . '/header.php';
?>
<script defer src="<?= escapar(endereco('assets/js/planejamento.js')) ?>?v=<?= (int) filemtime(__DIR__ . '/../assets/js/planejamento.js') ?>"></script>
<p class="mb-7 text-xs text-[#607080]">Entregas de projetos e usinas ao longo do ano.</p>
