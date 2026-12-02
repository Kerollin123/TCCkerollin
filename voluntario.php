<?php
// Inicia a sessão para ler os dados do usuário conectado
session_start();

// Garante que apenas usuários logados (voluntárias ou admin) acessem esta área
if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

// Conecta ao banco de dados MySQL e ajusta codificação UTF-8
require_once "conecta.php";
mysqli_set_charset($conexao, "utf8mb4");

// Define título e subtítulo exibidos na barra superior (topbar.php)
$titulo_pagina    = "Espaço da Voluntária";
$subtitulo_pagina = "ÁREA DE APOIO E ORIENTAÇÃO";

// Lê nome e perfil da pessoa conectada a partir da sessão
$nome_user = $_SESSION["nome"] ?? "Voluntária";
$tipo_user = $_SESSION["tipo"] ?? "voluntario";

// Busca até 4 instituições ativas e verificadas para referência rápida da voluntária
$inst_proximas = mysqli_query(
    $conexao,
    "SELECT i.nome, i.tipo, i.telefone, i.endereco, c.nome AS cidade, e.sigla
     FROM instituicao i
     INNER JOIN cidade c ON i.id_cidade = c.id_cidade
     INNER JOIN estado e ON c.id_estado = e.id_estado
     WHERE i.ativo = 1 AND i.verificado = 1
     ORDER BY i.id_instituicao DESC LIMIT 4"
);

// Busca até 3 profissionais aprovados de saúde mental para encaminhamento
$psicologos_apoio = mysqli_query(
    $conexao,
    "SELECT nome, tipo_profissional, crp, especialidade, telefone
     FROM profissional
     WHERE ativo = 1 AND aprovado = 1
     LIMIT 3"
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Define UTF-8 e responsividade em telas menores -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espaço da Voluntária — Rede Valente</title>
    <!-- Carrega fontes Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Folha de estilos principal -->
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Layout em duas colunas: diretrizes/instituições à esquerda e emergência/psicólogas à direita */
        .vol-grid-main { display: grid; grid-template-columns: 1fr 360px; gap: 28px; align-items: start; }
        /* Em telas menores que 1024px, empilha as colunas */
        @media (max-width: 1024px) { .vol-grid-main { grid-template-columns: 1fr; } }
        /* Mostra a foto do banner de boas-vindas apenas a partir de tablets/desktop */
        @media (min-width: 768px) { .banner-img-wrap { display: block !important; } }
    </style>
</head>
<body class="admin-body">

    <!-- Menu lateral adaptado ao perfil da voluntária -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Área principal da tela -->
    <div class="admin-main-viewport">
        <!-- Barra superior com título e botão Saída Rápida -->
        <?php include "includes/topbar.php"; ?>

        <main class="admin-content-area">

            <!-- Banner verde de boas-vindas com atalhos principais -->
            <div style="background-color:var(--bg-green-dark); color:#ffffff; border-radius:var(--radius-card); padding:0; margin-bottom:28px; display:flex; overflow:hidden; box-shadow:var(--shadow-card); min-height:180px;">
                <!-- Foto ilustrativa exibida em telas médias/grandes -->
                <div style="width:200px; flex-shrink:0; display:none;" class="banner-img-wrap">
                    <img src="assets/img/mulheres-rede.jpg" alt="Rede Valente" style="width:200px; height:100%; object-fit:cover; object-position:top; display:block;">
                </div>
                <!-- Texto de acolhimento e botões de ação rápida -->
                <div style="flex:1; padding:36px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px;">
                    <div>
                        <span style="font-size:0.75rem; font-weight:700; letter-spacing:0.1em; color:#a8d5be; text-transform:uppercase;">Comunidade Rede Valente</span>
                        <h2 style="font-family:var(--font-serif); font-size:2.2rem; font-weight:800; margin:6px 0 10px;">Olá, <?= htmlspecialchars($nome_user) ?>!</h2>
                        <p style="font-size:0.95rem; opacity:0.9; max-width:540px; line-height:1.6;">
                            Obrigada por doar seu tempo, sensibilidade e conhecimento para fortalecer a rede de proteção às mulheres brasileiras.
                        </p>
                    </div>
                    <!-- Botões laterais de atalho -->
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <a href="meus_cards.php" class="btn-pill-cream" style="background:#fff; color:var(--bg-green-dark); font-weight:700;">📝 Meus Cards de Conteúdo &rarr;</a>
                        <a href="index.php#instituicoes" target="_blank" class="btn-pill-cream" style="background:transparent; border-color:#ffffff; color:#ffffff;">Ver Mapa de Apoio Público</a>
                        <?php if ($tipo_user === 'admin'): ?>
                            <a href="admin.php" class="btn-pill-cream" style="background:transparent; border-color:#ffffff; color:#ffffff;">Painel de Controle Geral</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="vol-grid-main">
                <!-- Coluna esquerda: Diretrizes de acolhimento + Instituições de referência -->
                <div>
                    <!-- Card 1: Princípios éticos de atendimento -->
                    <div class="admin-panel-card">
                        <div class="admin-card-header">
                            <div>
                                <h3 class="admin-card-title">Diretrizes Fundamentais de Acolhimento</h3>
                                <span style="font-size:0.75rem; color:var(--text-muted);">Princípios inegociáveis para orientação humanizada</span>
                            </div>
                        </div>

                        <div style="padding:28px; display:flex; flex-direction:column; gap:20px;">
                            <!-- Diretriz 1 -->
                            <div style="display:flex; gap:16px; align-items:flex-start;">
                                <div style="width:36px; height:36px; border-radius:10px; background:#faecea; color:var(--wine-primary); display:flex; align-items:center; justify-content:center; flex-shrink:0; font-weight:800;">1</div>
                                <div>
                                    <h4 style="font-size:1.05rem; font-weight:700; color:var(--text-primary); margin-bottom:4px;">Escuta Ativa sem Julgamentos</h4>
                                    <p style="font-size:0.88rem; color:var(--text-body); line-height:1.6;">Acolha com serenidade. Jamais culpabilize a mulher pelas escolhas, tempo de permanência na relação ou decisões. A violência nunca é culpa da vítima.</p>
                                </div>
                            </div>

                            <!-- Diretriz 2 -->
                            <div style="display:flex; gap:16px; align-items:flex-start;">
                                <div style="width:36px; height:36px; border-radius:10px; background:#edf5f0; color:var(--bg-green-dark); display:flex; align-items:center; justify-content:center; flex-shrink:0; font-weight:800;">2</div>
                                <div>
                                    <h4 style="font-size:1.05rem; font-weight:700; color:var(--text-primary); margin-bottom:4px;">Sigilo Absoluto e Discrição</h4>
                                    <p style="font-size:0.88rem; color:var(--text-body); line-height:1.6;">Dados, relatos e contatos devem ser tratados sob sigilo rigoroso. Oriente a usuária sobre apagar conversas ou navegar de forma anônima quando compartilhar aparelhos com agressores.</p>
                                </div>
                            </div>

                            <!-- Diretriz 3 -->
                            <div style="display:flex; gap:16px; align-items:flex-start;">
                                <div style="width:36px; height:36px; border-radius:10px; background:#f2eae2; color:var(--text-primary); display:flex; align-items:center; justify-content:center; flex-shrink:0; font-weight:800;">3</div>
                                <div>
                                    <h4 style="font-size:1.05rem; font-weight:700; color:var(--text-primary); margin-bottom:4px;">Encaminhamento Seguro (180 e 190)</h4>
                                    <p style="font-size:0.88rem; color:var(--text-body); line-height:1.6;">A plataforma não substitui os canais oficiais de socorro emergencial. Em situações de perigo iminente, direcione imediatamente para o 190 e informe a DEAM mais próxima.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Lista de instituições verificadas para encaminhamento -->
                    <div class="admin-panel-card">
                        <div class="admin-card-header">
                            <div>
                                <h3 class="admin-card-title">Pontos Oficiais de Referência e Encaminhamento</h3>
                                <span style="font-size:0.75rem; color:var(--text-muted);">DEAMs e Centros de Referência verificados</span>
                            </div>
                        </div>

                        <div style="padding:20px; display:flex; flex-direction:column; gap:12px;">
                            <?php while ($inst = mysqli_fetch_assoc($inst_proximas)): ?>
                                <div style="background:#fcf9f5; border:1px solid var(--border-soft); border-radius:12px; padding:16px; display:flex; justify-content:space-between; align-items:center;">
                                    <div>
                                        <span style="font-size:0.7rem; font-weight:700; color:var(--wine-primary); text-transform:uppercase;"><?= htmlspecialchars($inst['tipo']) ?></span>
                                        <h4 style="font-size:0.95rem; font-weight:700; color:var(--text-primary); margin:2px 0;"><?= htmlspecialchars($inst['nome']) ?></h4>
                                        <p style="font-size:0.8rem; color:var(--text-muted);"><?= htmlspecialchars($inst['cidade']) ?>/<?= htmlspecialchars($inst['sigla']) ?> &bull; <?= htmlspecialchars($inst['endereco']) ?></p>
                                    </div>
                                    <?php if ($inst['telefone']): ?>
                                        <a href="tel:<?= htmlspecialchars($inst['telefone']) ?>" class="btn-pill-cream" style="font-size:0.78rem; padding:6px 12px; font-weight:700;"><?= htmlspecialchars($inst['telefone']) ?></a>
                                    <?php endif; ?>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>

                <!-- Coluna direita: Números de emergência e profissionais de saúde mental -->
                <div>
                    <!-- Card vinho com telefones de emergência 180 e 190 -->
                    <div style="background-color:var(--wine-primary); color:#ffffff; border-radius:var(--radius-card); padding:28px; margin-bottom:24px; box-shadow:var(--shadow-card);">
                        <span style="font-size:0.75rem; font-weight:700; letter-spacing:0.1em; opacity:0.85; text-transform:uppercase;">Emergência Direta</span>
                        <div style="font-family:var(--font-serif); font-size:3.2rem; font-weight:800; line-height:1; margin:8px 0;">180 / 190</div>
                        <p style="font-size:0.85rem; opacity:0.92; line-height:1.5; margin-bottom:16px;">Oriente a usuária a memorizar os números de atendimento rápido. O Ligue 180 funciona 24 horas por dia em todo o país.</p>
                        <a href="tel:180" class="btn-pill-emergency-white" style="width:100%; justify-content:center; padding:10px;">Ligar para o 180</a>
                    </div>

                    <!-- Card com profissionais aprovados da rede -->
                    <div class="admin-panel-card">
                        <div class="admin-card-header">
                            <div>
                                <h3 class="admin-card-title">Rede Profissional</h3>
                                <span style="font-size:0.75rem; color:var(--text-muted);">Psicólogas e Orientadoras Aprovadas</span>
                            </div>
                        </div>

                        <div style="padding:18px; display:flex; flex-direction:column; gap:12px;">
                            <?php while ($psi = mysqli_fetch_assoc($psicologos_apoio)): ?>
                                <div style="background:#fbf8f4; border:1px solid var(--border-soft); border-radius:10px; padding:14px;">
                                    <h4 style="font-size:0.92rem; font-weight:700; color:var(--text-primary);"><?= htmlspecialchars($psi['nome']) ?></h4>
                                    <div style="font-size:0.75rem; color:var(--wine-primary); font-weight:600;"><?= htmlspecialchars($psi['tipo_profissional']) ?> &bull; <?= htmlspecialchars($psi['crp'] ?? '') ?></div>
                                    <p style="font-size:0.8rem; color:var(--text-muted); margin:4px 0 8px;"><?= htmlspecialchars($psi['especialidade'] ?? '') ?></p>
                                    <?php if ($psi['telefone']): ?>
                                        <a href="tel:<?= htmlspecialchars($psi['telefone']) ?>" style="font-size:0.78rem; font-weight:700; color:var(--bg-green-dark);"><?= htmlspecialchars($psi['telefone']) ?></a>
                                    <?php endif; ?>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>
            </div>

        </main>
    </div>

    <!-- Script geral da plataforma -->
    <script src="assets/js/main.js"></script>
</body>
</html>
