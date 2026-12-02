<?php
// Inicia a sessão para checar a permissão administrativa
session_start();
// Importa a conexão com o banco de dados MySQL
require_once "conecta.php";
// Garante codificação UTF-8 para acentos
mysqli_set_charset($conexao, "utf8mb4");

// Restringe a página somente ao usuário administrador logado
if (($_SESSION["tipo"] ?? "") !== "admin") {
    header("Location: login.php");
    exit;
}

// Define título e subtítulo para a barra superior (topbar.php)
$titulo_pagina    = "Inscrições de Voluntários";
$subtitulo_pagina = "GESTÃO DE ADESÕES DA REDE";

// Lista única dos status permitidos no sistema
$status_validos = ['pendente', 'em_contato', 'aprovado', 'rejeitado'];

// Ação GET 1: Alterar rapidamente o status de uma inscrição pelo seletor da tabela
if (isset($_GET['status_set'], $_GET['id'])) {
    $id_insc     = intval($_GET['id']);
    $novo_status = in_array($_GET['status_set'], $status_validos, true) ? $_GET['status_set'] : 'pendente';
    $stmt = mysqli_prepare($conexao, "UPDATE voluntario_inscricao SET status = ? WHERE id_inscricao = ?");
    mysqli_stmt_bind_param($stmt, "si", $novo_status, $id_insc);
    mysqli_stmt_execute($stmt);
    header("Location: voluntarios_lista.php?msg=ok");
    exit;
}

// Ação GET 2: Excluir uma inscrição de voluntária pelo botão X
if (isset($_GET['excluir']) && ($id_del = intval($_GET['excluir']))) {
    $stmt = mysqli_prepare($conexao, "DELETE FROM voluntario_inscricao WHERE id_inscricao = ?");
    mysqli_stmt_bind_param($stmt, "i", $id_del);
    mysqli_stmt_execute($stmt);
    header("Location: voluntarios_lista.php?msg=del_ok");
    exit;
}

// Lê filtro de status e termo de busca enviados via GET
$filtro_status = $_GET['filtro'] ?? 'todos';
$busca         = trim($_GET['busca'] ?? '');
$where         = [];
$params        = [];
$types         = "";

// Adiciona filtro de status se um status específico foi selecionado
if (in_array($filtro_status, $status_validos, true)) {
    $where[]  = "v.status = ?";
    $types   .= "s";
    $params[] = $filtro_status;
}

// Adiciona filtro textual por nome, e-mail ou área de atuação usando LIKE
if ($busca !== '') {
    $where[] = "(v.nome LIKE ? OR v.email LIKE ? OR v.area_atuacao LIKE ?)";
    $types  .= "sss";
    $p       = "%$busca%";
    array_push($params, $p, $p, $p);
}

// Monta a cláusula WHERE final e busca as inscrições + eventual ID de conta já criada
$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";
$sql = "SELECT v.*, c.nome AS nome_cidade, e.sigla,
        (SELECT id_usuario FROM usuario WHERE LOWER(TRIM(email COLLATE utf8mb4_unicode_ci)) = LOWER(TRIM(v.email)) LIMIT 1) AS id_usuario_vinculado
        FROM voluntario_inscricao v
        LEFT JOIN cidade c ON v.id_cidade = c.id_cidade
        LEFT JOIN estado e ON v.id_estado = e.id_estado
        $where_clause ORDER BY v.id_inscricao DESC";

$stmt = mysqli_prepare($conexao, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);
$total     = mysqli_num_rows($resultado);

// Mapa visual de cada status (evita vários if/elseif repetidos dentro da tabela HTML)
$badges_status = [
    'aprovado'   => ['classe' => 'badge-active',   'texto' => 'Aprovado',   'estilo' => ''],
    'em_contato' => ['classe' => 'badge-pending',  'texto' => 'Em Contato', 'estilo' => 'background:#eef3ff; color:#1a56db;'],
    'rejeitado'  => ['classe' => 'badge-inactive', 'texto' => 'Rejeitado',  'estilo' => ''],
    'pendente'   => ['classe' => 'badge-pending',  'texto' => 'Pendente',   'estilo' => ''],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Define UTF-8 e responsividade mobile -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscrições de Voluntários — Rede Valente</title>
    <!-- Importa fontes Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Folha de estilos global -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="admin-body">

    <!-- Menu lateral administrativo -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Área principal à direita do menu -->
    <div class="admin-main-viewport">
        <!-- Barra superior com título da página -->
        <?php include "includes/topbar.php"; ?>

        <main class="admin-content-area">
            <div class="admin-panel-card">
                <!-- Cabeçalho do card com filtros de status e barra de pesquisa -->
                <div class="admin-card-header" style="flex-direction:column; align-items:stretch; gap:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                        <div>
                            <h2 class="admin-card-title">Inscrições Recebidas (<?= $total ?>)</h2>
                            <span style="font-size:0.75rem; color:var(--text-muted);">Formulário público da seção "Faça Parte da Rede"</span>
                        </div>

                        <!-- Botões de filtro rápido por status -->
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <a href="voluntarios_lista.php?filtro=todos" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'todos' ? 'background:#ebd3cd; font-weight:700;' : '' ?>">Todos</a>
                            <a href="voluntarios_lista.php?filtro=pendente" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'pendente' ? 'background:#fef3c7; font-weight:700;' : '' ?>">Pendentes</a>
                            <a href="voluntarios_lista.php?filtro=em_contato" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'em_contato' ? 'background:#eef3ff; font-weight:700;' : '' ?>">Em Contato</a>
                            <a href="voluntarios_lista.php?filtro=aprovado" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'aprovado' ? 'background:#d7f0e3; font-weight:700;' : '' ?>">Aprovados</a>
                        </div>
                    </div>

                    <!-- Formulário de busca textual mantendo o filtro selecionado -->
                    <form method="GET" action="voluntarios_lista.php" style="display:flex; gap:10px;">
                        <input type="hidden" name="filtro" value="<?= htmlspecialchars($filtro_status) ?>">
                        <input type="text" name="busca" class="form-input" style="flex:1; padding:8px 12px; font-size:0.85rem;" placeholder="Buscar por nome, e-mail ou área..." value="<?= htmlspecialchars($busca) ?>">
                        <button type="submit" class="btn-pill-cream" style="padding:8px 16px; font-size:0.85rem;">Buscar</button>
                    </form>
                </div>

                <!-- Tabela responsiva listando todas as inscrições filtradas -->
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Candidato(a)</th>
                                <th>Contato</th>
                                <th>Área de Atuação</th>
                                <th>Localização</th>
                                <th>Status</th>
                                <th style="text-align:right;">Mudar Status / Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total > 0): ?>
                                <?php while ($v = mysqli_fetch_assoc($resultado)): ?>
                                    <?php $badge = $badges_status[$v['status']] ?? $badges_status['pendente']; ?>
                                    <tr>
                                        <!-- Data e hora da inscrição -->
                                        <td style="font-size:0.78rem; color:var(--text-muted); white-space:nowrap;">
                                            <?= date('d/m/Y H:i', strtotime($v['criado_em'])) ?>
                                        </td>
                                        <!-- Nome completo -->
                                        <td>
                                            <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($v['nome']) ?></strong>
                                        </td>
                                        <!-- E-mail e telefone clicáveis -->
                                        <td>
                                            <div><a href="mailto:<?= htmlspecialchars($v['email']) ?>" style="color:var(--wine-primary); font-size:0.85rem;"><?= htmlspecialchars($v['email']) ?></a></div>
                                            <div style="font-size:0.82rem; color:var(--text-muted);"><a href="tel:<?= htmlspecialchars($v['telefone']) ?>"><?= htmlspecialchars($v['telefone']) ?></a></div>
                                        </td>
                                        <!-- Área de atuação -->
                                        <td>
                                            <span style="background:#f2eae2; padding:3px 8px; border-radius:6px; font-size:0.78rem; font-weight:600;">
                                                <?= htmlspecialchars($v['area_atuacao']) ?>
                                            </span>
                                        </td>
                                        <!-- Cidade e UF -->
                                        <td>
                                            <?= htmlspecialchars($v['nome_cidade'] ?? 'N/D') ?>/<?= htmlspecialchars($v['sigla'] ?? '') ?>
                                        </td>
                                        <!-- Etiqueta colorida do status atual -->
                                        <td>
                                            <span class="badge-status <?= $badge['classe'] ?>" style="<?= $badge['estilo'] ?>">
                                                <?= $badge['texto'] ?>
                                            </span>
                                        </td>
                                        <!-- Controles para alterar status, editar, criar acesso ou excluir -->
                                        <td style="text-align:right;">
                                            <div style="display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap; justify-content:flex-end;">
                                                <!-- Select que atualiza o status ao trocar a opção -->
                                                <select onchange="window.location.href='voluntarios_lista.php?status_set='+this.value+'&id=<?= $v['id_inscricao'] ?>'" class="form-select" style="width:auto; padding:4px 8px; font-size:0.78rem;">
                                                    <option value="pendente" <?= $v['status'] === 'pendente' ? 'selected' : '' ?>>Pendente</option>
                                                    <option value="em_contato" <?= $v['status'] === 'em_contato' ? 'selected' : '' ?>>Em Contato</option>
                                                    <option value="aprovado" <?= $v['status'] === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
                                                    <option value="rejeitado" <?= $v['status'] === 'rejeitado' ? 'selected' : '' ?>>Rejeitado</option>
                                                </select>
                                                <!-- Botão para abrir a edição completa da voluntária -->
                                                <a href="editar_voluntario.php?id_inscricao=<?= $v['id_inscricao'] ?>" class="act-btn act-btn-edit" title="Editar voluntário (nome, cidade, contato)">Editar</a>
                                                <!-- Botão Criar Acesso / Acesso Ativo visível apenas quando aprovada -->
                                                <?php if ($v['status'] === 'aprovado'): ?>
                                                    <?php if ($v['id_usuario_vinculado']): ?>
                                                        <a href="criar_acesso_voluntario.php?id=<?= $v['id_inscricao'] ?>" class="act-btn act-btn-approve" title="Acesso ativo — gerenciar acesso" style="background:#d7f0e3; color:#155738;">Acesso ativo</a>
                                                    <?php else: ?>
                                                        <a href="criar_acesso_voluntario.php?id=<?= $v['id_inscricao'] ?>" class="act-btn act-btn-approve" title="Criar login e senha para esta voluntária">Criar Acesso</a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <!-- Botão de excluir inscrição com confirmação -->
                                                <a href="voluntarios_lista.php?excluir=<?= $v['id_inscricao'] ?>" onclick="return confirm('Deseja excluir esta inscrição?')" class="act-btn act-btn-del" title="Excluir">✕</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <!-- Mensagem exibida quando nenhum registro combina com o filtro -->
                                <tr>
                                    <td colspan="7" style="text-align:center; padding:32px; color:var(--text-muted);">
                                        Nenhuma inscrição encontrada com os critérios informados.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Script geral do sistema -->
    <script src="assets/js/main.js"></script>
</body>
</html>
