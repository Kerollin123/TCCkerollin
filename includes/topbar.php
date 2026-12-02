<?php
// Define o título da página atual ou usa um texto padrão caso não tenha sido definido
$titulo_exibicao = $titulo_pagina ?? "PAINEL ADMINISTRATIVO";
// Define o subtítulo da página atual ou usa "REDE VALENTE" como padrão
$subtitulo_exibicao = $subtitulo_pagina ?? "REDE VALENTE";
?>
<!-- Barra superior fixa do painel administrativo/voluntário -->
<header class="admin-topbar">
    <!-- Bloco esquerdo com subtítulo e título principal da página -->
    <div class="admin-page-title-block">
        <!-- Exibe o subtítulo protegido contra XSS com htmlspecialchars -->
        <span><?= htmlspecialchars($subtitulo_exibicao) ?></span>
        <!-- Exibe o título principal da tela atual -->
        <h1><?= htmlspecialchars($titulo_exibicao) ?></h1>
    </div>

    <!-- Bloco direito com botões rápidos de navegação e segurança -->
    <div class="admin-topbar-actions">
        <!-- Link que abre o site público em uma nova aba -->
        <a href="index.php" target="_blank" class="btn-pill-cream" style="font-size:0.8rem; padding:8px 16px;">
            <!-- Ícone vetorial de abrir em nova janela -->
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
            Abrir Site
        </a>
        <!-- Botão de emergência ("Saída rápida") controlado pelo main.js -->
        <button type="button" class="btn-pill-quick-exit js-quick-exit" title="Sair imediatamente por segurança (ESC 2x)">
            <!-- Ícone vetorial de porta/saída -->
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            Saída rápida
        </button>
        <!-- Link para encerrar a sessão atual e voltar ao site público -->
        <a href="logout.php" class="btn-pill-cream" style="font-size:0.8rem; padding:8px 16px; background:#fff;">
            Sair
        </a>
    </div>
</header>
