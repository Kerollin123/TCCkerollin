<?php
// Inicia ou retoma a sessão do usuário logado
session_start();
// Importa o arquivo de conexão com o banco de dados MySQL ($conexao)
require_once "conecta.php";
// Define o conjunto de caracteres da conexão como UTF-8 completo
mysqli_set_charset($conexao, "utf8mb4");

// Garante que apenas administradores autenticados acessem esta página
if (!isset($_SESSION["id_usuario"]) || !isset($_SESSION["tipo"]) || $_SESSION["tipo"] !== "admin") {
    // Redireciona visitantes ou não administradores para a tela de login
    header("Location: login.php");
    // Encerra a execução imediatamente
    exit;
}

// Define o título exibido na barra superior do painel
$titulo_pagina = "Direitos e Informações";
// Define o subtítulo exibido na barra superior
$subtitulo_pagina = "CONTEÚDOS INFORMATIVOS E LEIS";

// Mapeia os possíveis códigos de ?status= na URL para mensagens visuais de retorno
$msgs = [
    'cadastrado' => ['tipo' => 'sucesso', 'texto' => 'Conteúdo informativo cadastrado e aprovado com sucesso!'],
    'atualizado' => ['tipo' => 'sucesso', 'texto' => 'Conteúdo atualizado com sucesso!'],
    'excluido'   => ['tipo' => 'sucesso', 'texto' => 'Conteúdo removido da base.'],
    'aprovado'   => ['tipo' => 'sucesso', 'texto' => 'Card aprovado! Já está visível no site público.'],
    'rejeitado'  => ['tipo' => 'alerta',  'texto' => 'Card rejeitado. O motivo foi registrado para a voluntária.'],
    'toggle_ok'  => ['tipo' => 'sucesso', 'texto' => 'Status de publicação alterado!'],
    'erro_dados' => ['tipo' => 'erro',    'texto' => 'Preencha o Título e o Texto informativo.']
];
// Seleciona a mensagem correspondente à URL atual ou null se não existir
$msg_feedback = $msgs[$_GET['status'] ?? ''] ?? null;

// Processa aprovação ou rejeição de cards enviados por voluntárias (via POST)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['acao_card'])) {
    // Obtém a decisão ('aprovar' ou 'rejeitar')
    $acao_card = $_POST['acao_card'];
    // Converte o ID do card para inteiro
    $id_card   = intval($_POST['id_informacao'] ?? 0);
    // Obtém o ID do administrador autenticado na sessão
    $id_admin  = intval($_SESSION['id_usuario']);

    // Executa somente se o ID do card for válido
    if ($id_card > 0) {
        // Caso o administrador aprove o conteúdo
        if ($acao_card === 'aprovar') {
            // Prepara o UPDATE para aprovar o card, salvar o aprovador e limpar eventual rejeição antiga
            $stmt = mysqli_prepare($conexao, "UPDATE informacao SET status = 'aprovado', id_aprovador = ?, motivo_rejeicao = NULL WHERE id_informacao = ?");
            // Vincula os dois IDs inteiros ("ii")
            mysqli_stmt_bind_param($stmt, "ii", $id_admin, $id_card);
            // Executa a atualização no banco
            mysqli_stmt_execute($stmt);
            // Redireciona com mensagem de card aprovado
            header("Location: informacao.php?status=aprovado");
            // Encerra o script
            exit;
        // Caso o administrador rejeite o conteúdo
        } elseif ($acao_card === 'rejeitar') {
            // Remove espaços extras do motivo digitado no modal
            $motivo = trim($_POST['motivo_rejeicao'] ?? '');
            // Define um motivo padrão caso o campo tenha vindo vazio
            if (empty($motivo)) {
                $motivo = "Conteúdo não aprovado na revisão editorial.";
            }
            // Prepara o UPDATE marcando como rejeitado e gravando o motivo para a autora
            $stmt = mysqli_prepare($conexao, "UPDATE informacao SET status = 'rejeitado', id_aprovador = ?, motivo_rejeicao = ? WHERE id_informacao = ?");
            // Vincula inteiro, string e inteiro ("isi")
            mysqli_stmt_bind_param($stmt, "isi", $id_admin, $motivo, $id_card);
            // Executa a atualização no banco
            mysqli_stmt_execute($stmt);
            // Redireciona informando que o card foi rejeitado
            header("Location: informacao.php?status=rejeitado");
            // Encerra o script
            exit;
        }
    }
}

// Alterna a visibilidade (ativo = 1 ou 0) de um card já aprovado via GET
if (($_GET['acao'] ?? '') === 'toggle' && ($id_toggle = intval($_GET['id'] ?? 0))) {
    // Converte o novo valor de visibilidade recebido na URL para inteiro
    $novo = intval($_GET['valor'] ?? 0);
    // Prepara a atualização da coluna 'ativo'
    $stmt = mysqli_prepare($conexao, "UPDATE informacao SET ativo = ? WHERE id_informacao = ?");
    // Vincula os dois inteiros ("ii")
    mysqli_stmt_bind_param($stmt, "ii", $novo, $id_toggle);
    // Executa a alteração no banco
    mysqli_stmt_execute($stmt);
    // Redireciona com feedback de status alterado
    header("Location: informacao.php?status=toggle_ok");
    // Encerra o script
    exit;
}

// Exclui permanentemente um card do banco quando solicitado via GET
if (($_GET['acao'] ?? '') === 'excluir' && ($id_del = intval($_GET['id'] ?? 0))) {
    // Prepara o comando DELETE seguro pelo ID
    $stmt = mysqli_prepare($conexao, "DELETE FROM informacao WHERE id_informacao = ?");
    // Vincula o ID inteiro do card a ser excluído
    mysqli_stmt_bind_param($stmt, "i", $id_del);
    // Executa a exclusão
    mysqli_stmt_execute($stmt);
    // Redireciona confirmando a remoção
    header("Location: informacao.php?status=excluido");
    // Encerra o script
    exit;
}

// Processa o formulário principal de criação ou edição de card via POST
if ($_SERVER["REQUEST_METHOD"] === "POST" && in_array(($_POST['acao'] ?? ''), ['cadastrar', 'editar'])) {
    // Identifica se a operação é 'cadastrar' ou 'editar'
    $acao      = $_POST['acao'] ?? '';
    // Limpa os campos de texto recebidos do formulário
    $codigo    = trim($_POST['codigo'] ?? '01');
    $categoria = trim($_POST['categoria'] ?? 'direitos');
    $titulo    = trim($_POST['titulo'] ?? '');
    $resumo    = trim($_POST['resumo'] ?? '');
    $texto     = trim($_POST['texto'] ?? '');
    $fonte     = trim($_POST['fonte'] ?? '');
    $link      = trim($_POST['link'] ?? '');
    // Converte o checkbox 'ativo' para 1 (marcado) ou 0 (desmarcado)
    $ativo     = isset($_POST['ativo']) ? 1 : 0;
    // Obtém o ID do card em caso de edição
    $id_info   = intval($_POST['id_informacao'] ?? 0);

    // Exige que título e texto principal estejam preenchidos
    if ($titulo && $texto) {
        // Caso seja um novo card criado pelo administrador
        if ($acao === 'cadastrar') {
            // Cards criados pelo admin são sempre salvos direto como 'aprovado'
            $stmt = mysqli_prepare($conexao, "INSERT INTO informacao (codigo, categoria, titulo, resumo, texto, fonte, link, ativo, id_usuario, id_autor, id_aprovador, status, data_criacao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aprovado', NOW())");
            // Usa o ID do admin logado como usuário, autor e aprovador
            $id_u = $_SESSION['id_usuario'];
            // Vincula 7 strings e 4 inteiros ("sssssssiiii")
            mysqli_stmt_bind_param($stmt, "sssssssiiii", $codigo, $categoria, $titulo, $resumo, $texto, $fonte, $link, $ativo, $id_u, $id_u, $id_u);
            // Define o status de redirecionamento após o INSERT
            $redir = 'cadastrado';
        // Caso seja atualização de um card existente
        } elseif ($acao === 'editar' && $id_info > 0) {
            // Prepara o UPDATE dos campos editáveis do conteúdo
            $stmt = mysqli_prepare($conexao, "UPDATE informacao SET codigo=?, categoria=?, titulo=?, resumo=?, texto=?, fonte=?, link=?, ativo=? WHERE id_informacao=?");
            // Vincula 7 strings e 2 inteiros ("sssssssii")
            mysqli_stmt_bind_param($stmt, "sssssssii", $codigo, $categoria, $titulo, $resumo, $texto, $fonte, $link, $ativo, $id_info);
            // Define o status de redirecionamento após o UPDATE
            $redir = 'atualizado';
        }

        // Executa o comando preparado e redireciona em caso de sucesso
        if (isset($stmt) && mysqli_stmt_execute($stmt)) {
            // Redireciona aplicando o padrão Post/Redirect/Get
            header("Location: informacao.php?status=$redir");
            // Encerra o script
            exit;
        }
    }
    // Redireciona com erro caso faltem campos obrigatórios ou ocorra falha
    header("Location: informacao.php?status=erro_dados");
    // Encerra o script
    exit;
}

// Controla se o formulário lateral está em modo de edição ou cadastro
$modo_edicao = false;
// Valores padrão do formulário quando está no modo de novo cadastro
$info_edit = [
    'id_informacao' => '', 'codigo' => '07', 'categoria' => 'direitos', 
    'titulo' => '', 'resumo' => '', 'texto' => '', 'fonte' => '', 'link' => '', 'ativo' => 1
];

// Se ?acao=editar&id=... foi passado na URL, busca o registro correspondente
if (($_GET['acao'] ?? '') === 'editar' && ($id_edit = intval($_GET['id'] ?? 0))) {
    // Prepara consulta para carregar os dados do card selecionado
    $stmt = mysqli_prepare($conexao, "SELECT * FROM informacao WHERE id_informacao = ?");
    // Vincula o ID inteiro
    mysqli_stmt_bind_param($stmt, "i", $id_edit);
    // Executa a consulta
    mysqli_stmt_execute($stmt);
    // Se o card existir, preenche $info_edit e ativa o modo edição
    if ($res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        // Carrega os dados do banco no formulário
        $info_edit = $res;
        // Ativa a flag de edição
        $modo_edicao = true;
    }
}

// Lista todos os cards com dados do autor, colocando pendentes no topo e ordenando por código
$lista_infos = mysqli_query($conexao, "SELECT i.*, u.nome AS autor_nome, u.email AS autor_email FROM informacao i LEFT JOIN usuario u ON i.id_autor = u.id_usuario ORDER BY (i.status = 'pendente') DESC, i.codigo ASC, i.id_informacao ASC");
?>
<!-- Declara o documento no padrão HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz em português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico da página -->
<head>
    <!-- Define codificação UTF-8 -->
    <meta charset="UTF-8">
    <!-- Torna o layout adaptável a diferentes tamanhos de tela -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Gestão de Informações e Leis — Rede Valente</title>
    <!-- Pré-conexão com o Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conexão com os arquivos estáticos das fontes -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Carrega as fontes Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Carrega o arquivo CSS global -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos específicos do layout em duas colunas desta página -->
    <style>
        /* Layout em grade com coluna fixa de 380px para o formulário e coluna flexível para a tabela */
        .grid-crud-layout {
            display: grid; /* Ativa CSS Grid */
            grid-template-columns: 380px 1fr; /* Define largura das duas colunas */
            gap: 28px; /* Espaçamento entre os blocos */
            align-items: start; /* Alinha pelo topo */
        }
        /* Regra responsiva para telas menores ou iguais a 1024px */
        @media (max-width: 1024px) {
            /* Empilha formulário e tabela em uma única coluna */
            .grid-crud-layout { grid-template-columns: 1fr; }
        }
    </style>
</head>
<!-- Corpo da página administrativa -->
<body class="admin-body">

    <!-- Inclui a barra lateral de navegação -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Container principal à direita da sidebar -->
    <div class="admin-main-viewport">
        <!-- Inclui o cabeçalho superior -->
        <?php include "includes/topbar.php"; ?>

        <!-- Área central de conteúdo -->
        <main class="admin-content-area">

            <!-- Exibe alerta de feedback se houver status na URL -->
            <?php if ($msg_feedback): ?>
                <!-- Caixa de alerta verde para sucesso ou vermelha para erro/alerta -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem protegido contra XSS -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão para fechar a notificação -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <?php endif; ?>

            <!-- Grade dividindo o formulário (esquerda) e a tabela de cards (direita) -->
            <div class="grid-crud-layout">

                <!-- FORMULÁRIO -->
                <!-- Cartão do formulário de criação ou edição de card -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão -->
                    <div class="admin-card-header">
                        <!-- Título e subtítulo conforme o modo ativo -->
                        <div>
                            <!-- Exibe 'Editar Conteúdo' ou 'Novo Card / Artigo' -->
                            <h2 class="admin-card-title"><?= $modo_edicao ? 'Editar Conteúdo' : 'Novo Card / Artigo' ?></h2>
                            <!-- Subtítulo descritivo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);"><?= $modo_edicao ? 'Atualizando texto oficial' : 'Adicionar informação para a seção de direitos' ?></span>
                        </div>
                        <!-- Mostra botão Cancelar apenas durante edição -->
                        <?php if ($modo_edicao): ?>
                            <!-- Volta para informacao.php no modo de cadastro -->
                            <a href="informacao.php" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px;">Cancelar</a>
                        <?php endif; ?>
                    </div>

                    <!-- Área interna com padding para os campos do formulário -->
                    <div style="padding:24px;">
                        <!-- Formulário enviado via POST para informacao.php -->
                        <form method="POST" action="informacao.php">
                            <!-- Campo oculto definindo a operação ('cadastrar' ou 'editar') -->
                            <input type="hidden" name="acao" value="<?= $modo_edicao ? 'editar' : 'cadastrar' ?>">
                            <!-- Inclui o ID oculto do registro apenas quando está editando -->
                            <?php if ($modo_edicao): ?>
                                <!-- ID do card em edição -->
                                <input type="hidden" name="id_informacao" value="<?= htmlspecialchars($info_edit['id_informacao']) ?>">
                            <?php endif; ?>

                            <!-- Grade de 2 colunas para Código e Categoria -->
                            <div class="form-grid-2col" style="margin-bottom:0;">
                                <!-- Campo de código/ordem de exibição -->
                                <div class="form-field">
                                    <!-- Rótulo do código -->
                                    <label class="form-label">Código / Ordem</label>
                                    <!-- Input de texto para o número de ordenação -->
                                    <input type="text" name="codigo" class="form-input" placeholder="Ex: 01, 02..." value="<?= htmlspecialchars($info_edit['codigo']) ?>">
                                </div>
                                <!-- Campo de seleção da categoria -->
                                <div class="form-field">
                                    <!-- Rótulo da categoria -->
                                    <label class="form-label">Categoria</label>
                                    <!-- Select com as categorias temáticas do projeto -->
                                    <select name="categoria" class="form-select">
                                        <!-- Opção Acolhimento -->
                                        <option value="acolhimento" <?= $info_edit['categoria'] === 'acolhimento' ? 'selected' : '' ?>>Acolhimento</option>
                                        <!-- Opção Benefícios Sociais -->
                                        <option value="beneficios" <?= $info_edit['categoria'] === 'beneficios' ? 'selected' : '' ?>>Benefícios Sociais</option>
                                        <!-- Opção Canais de Denúncia -->
                                        <option value="denuncia" <?= $info_edit['categoria'] === 'denuncia' ? 'selected' : '' ?>>Canais de Denúncia</option>
                                        <!-- Opção Direitos e Proteção -->
                                        <option value="protecao" <?= $info_edit['categoria'] === 'protecao' ? 'selected' : '' ?>>Direitos e Proteção</option>
                                        <!-- Opção Lei Maria da Penha -->
                                        <option value="maria_da_penha" <?= $info_edit['categoria'] === 'maria_da_penha' ? 'selected' : '' ?>>Lei Maria da Penha</option>
                                        <!-- Opção Orientação Jurídica -->
                                        <option value="juridico" <?= $info_edit['categoria'] === 'juridico' ? 'selected' : '' ?>>Orientação Jurídica</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Campo obrigatório do Título -->
                            <div class="form-field">
                                <!-- Rótulo do título -->
                                <label class="form-label">Título do Card *</label>
                                <!-- Input de texto obrigatório -->
                                <input type="text" name="titulo" class="form-input" required placeholder="Ex: Acolhimento e assistência" value="<?= htmlspecialchars($info_edit['titulo']) ?>">
                            </div>

                            <!-- Campo opcional do Resumo curto -->
                            <div class="form-field">
                                <!-- Rótulo do resumo -->
                                <label class="form-label">Resumo Exibido no Card</label>
                                <!-- Input com texto breve de apresentação -->
                                <input type="text" name="resumo" class="form-input" placeholder="Breve frase de apresentação no grid..." value="<?= htmlspecialchars($info_edit['resumo']) ?>">
                            </div>

                            <!-- Campo obrigatório com o texto informativo completo -->
                            <div class="form-field">
                                <!-- Rótulo do texto completo -->
                                <label class="form-label">Texto Informativo Completo *</label>
                                <!-- Área de texto obrigatória preenchida com segurança -->
                                <textarea name="texto" class="form-input" rows="5" required placeholder="Explicação clara, humanizada e detalhada sobre o direito ou benefício..."><?= htmlspecialchars($info_edit['texto']) ?></textarea>
                            </div>

                            <!-- Campo para informar a fonte ou legislação -->
                            <div class="form-field">
                                <!-- Rótulo da fonte oficial -->
                                <label class="form-label">Fonte Oficial para Consulta</label>
                                <!-- Input de texto para citação da fonte -->
                                <input type="text" name="fonte" class="form-input" placeholder="Ex: Ministério das Mulheres / Lei nº 11.340/2006" value="<?= htmlspecialchars($info_edit['fonte']) ?>">
                            </div>

                            <!-- Campo URL opcional para referência externa -->
                            <div class="form-field">
                                <!-- Rótulo do link externo -->
                                <label class="form-label">Link Externo Oficial (Opcional)</label>
                                <!-- Input tipo url que valida formato de endereço web -->
                                <input type="url" name="link" class="form-input" placeholder="https://www.gov.br/..." value="<?= htmlspecialchars($info_edit['link']) ?>">
                            </div>

                            <!-- Checkbox para definir se o card ficará visível no site público -->
                            <label class="checkbox-wrapper" style="margin:16px 0;">
                                <!-- Caixa de seleção marcada quando ativo == 1 -->
                                <input type="checkbox" name="ativo" value="1" <?= ($info_edit['ativo'] == 1) ? 'checked' : '' ?>>
                                <!-- Rótulo visual do checkbox -->
                                <span style="font-weight:700; color:var(--text-primary);">
                                    Publicar no Site Oficial
                                </span>
                            </label>

                            <!-- Botão de envio do formulário -->
                            <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:12px;">
                                <?= $modo_edicao ? 'Salvar Conteúdo' : 'Cadastrar e Publicar' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- LISTAGEM -->
                <!-- Cartão que exibe a tabela com todos os cards informativos -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho da listagem com o contador total -->
                    <div class="admin-card-header">
                        <!-- Título e descrição -->
                        <div>
                            <!-- Título exibindo o total de linhas retornadas -->
                            <h2 class="admin-card-title">Cards de Informação (<?= mysqli_num_rows($lista_infos) ?>)</h2>
                            <!-- Subtítulo explicativo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">Conteúdos apresentados no grid de Direitos e Benefícios</span>
                        </div>
                    </div>

                    <!-- Wrapper para responsividade horizontal da tabela -->
                    <div class="table-responsive">
                        <!-- Tabela administrativa de conteúdos -->
                        <table class="admin-table">
                            <!-- Cabeçalho das colunas -->
                            <thead>
                                <!-- Linha de títulos -->
                                <tr>
                                    <!-- Coluna numérica de ordenação -->
                                    <th style="width:50px;">Ord.</th>
                                    <!-- Coluna de título, resumo e motivo de recusa -->
                                    <th>Título e Resumo</th>
                                    <!-- Coluna do autor -->
                                    <th>Autoria</th>
                                    <!-- Coluna da categoria -->
                                    <th>Categoria</th>
                                    <!-- Coluna do selo de status -->
                                    <th>Status</th>
                                    <!-- Coluna dos botões de ação -->
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Verifica se existem conteúdos cadastrados -->
                                <?php if (mysqli_num_rows($lista_infos) > 0): ?>
                                    <!-- Percorre cada card retornado do banco -->
                                    <?php while ($inf = mysqli_fetch_assoc($lista_infos)): ?>
                                        <!-- Destaca levemente em tom creme as linhas pendentes de revisão -->
                                        <tr style="<?= $inf['status'] === 'pendente' ? 'background:#fffbf5;' : '' ?>">
                                            <!-- Exibe o código/ordem do card -->
                                            <td>
                                                <!-- Número de ordem em fonte serifada -->
                                                <span style="font-family:var(--font-serif); font-size:1.1rem; font-weight:700; color:var(--wine-primary);">
                                                    <?= htmlspecialchars($inf['codigo'] ?? '00') ?>
                                                </span>
                                            </td>
                                            <!-- Exibe título, resumo e eventual justificativa de rejeição -->
                                            <td>
                                                <!-- Título do card -->
                                                <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($inf['titulo']) ?></strong>
                                                <!-- Resumo ou trecho inicial de até 80 caracteres do texto -->
                                                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px; max-width:320px;">
                                                    <?= htmlspecialchars($inf['resumo'] ?? substr($inf['texto'], 0, 80) . '...') ?>
                                                </div>
                                                <!-- Caso o card esteja rejeitado e tenha motivo gravado, mostra o motivo -->
                                                <?php if ($inf['status'] === 'rejeitado' && !empty($inf['motivo_rejeicao'])): ?>
                                                    <!-- Caixa vermelha clara exibindo o motivo da recusa -->
                                                    <div style="font-size:0.75rem; color:#991b1b; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; padding:4px 8px; margin-top:4px;">
                                                        <strong>Motivo da recusa:</strong> <?= htmlspecialchars($inf['motivo_rejeicao']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <!-- Exibe quem criou o card (ou 'Admin' se não houver autor vinculado) -->
                                            <td>
                                                <!-- Nome do autor -->
                                                <span style="font-size:0.82rem; font-weight:600; color:var(--text-primary);">
                                                    <?= htmlspecialchars($inf['autor_nome'] ?? 'Admin') ?>
                                                </span>
                                            </td>
                                            <!-- Exibe a etiqueta da categoria em letras maiúsculas -->
                                            <td>
                                                <!-- Tag da categoria -->
                                                <span style="background:#f2eae2; padding:3px 8px; border-radius:6px; font-size:0.75rem; font-weight:600; text-transform:uppercase;">
                                                    <?= htmlspecialchars($inf['categoria']) ?>
                                                </span>
                                            </td>
                                            <!-- Exibe o selo de status combinando status editorial e ativo -->
                                            <td>
                                                <!-- Se foi aprovado, verifica se está ativo ou oculto -->
                                                <?php if ($inf['status'] === 'aprovado'): ?>
                                                    <!-- Se ativo == 1, mostra 'Aprovado'; senão 'Oculto' -->
                                                    <?php if ($inf['ativo'] == 1): ?>
                                                        <span class="badge-status badge-active">Aprovado</span>
                                                    <?php else: ?>
                                                        <span class="badge-status badge-inactive">Oculto</span>
                                                    <?php endif; ?>
                                                <!-- Se foi rejeitado, mostra badge inativo 'Rejeitado' -->
                                                <?php elseif ($inf['status'] === 'rejeitado'): ?>
                                                    <span class="badge-status badge-inactive">Rejeitado</span>
                                                <!-- Caso contrário, mostra badge pendente -->
                                                <?php else: ?>
                                                    <span class="badge-status badge-pending">Pendente</span>
                                                <?php endif; ?>
                                            </td>
                                            <!-- Coluna de botões de moderação e CRUD -->
                                            <td style="text-align:right;">
                                                <!-- Container flexível alinhando os botões -->
                                                <div style="display:inline-flex; gap:6px; align-items:center;">
                                                    <!-- Se o card está pendente, mostra os botões Aprovar e Rejeitar -->
                                                    <?php if ($inf['status'] === 'pendente'): ?>
                                                        <!-- APROVAR (POST) -->
                                                        <!-- Formulário POST para aprovar o card com confirmação -->
                                                        <form method="POST" action="informacao.php" style="display:inline;" onsubmit="return confirm('Aprovar e publicar este card no site oficial?')">
                                                            <!-- Ação oculta de aprovação -->
                                                            <input type="hidden" name="acao_card" value="aprovar">
                                                            <!-- ID oculto do card -->
                                                            <input type="hidden" name="id_informacao" value="<?= $inf['id_informacao'] ?>">
                                                            <!-- Botão submit de aprovação -->
                                                            <button type="submit" class="act-btn act-btn-approve" style="border:none; cursor:pointer;" title="Aprovar card">
                                                                ✔ Aprovar
                                                            </button>
                                                        </form>
                                                        <!-- REJEITAR (Modal) -->
                                                        <!-- Botão que abre o modal de rejeição passando ID e título -->
                                                        <button type="button" class="act-btn act-btn-del" style="border:none; cursor:pointer;" onclick="abrirModalRejeicaoInfo(<?= $inf['id_informacao'] ?>, '<?= htmlspecialchars(addslashes($inf['titulo'])) ?>')">
                                                            ✖ Rejeitar
                                                        </button>
                                                    <!-- Caso já tenha sido analisado e esteja aprovado, permite ocultar/publicar -->
                                                    <?php else: ?>
                                                        <!-- Exibe o botão de alternância apenas para cards aprovados -->
                                                        <?php if ($inf['status'] === 'aprovado'): ?>
                                                            <!-- Link GET que inverte o valor de 'ativo' (1 para 0 ou 0 para 1) -->
                                                            <a href="informacao.php?acao=toggle&valor=<?= $inf['ativo'] == 1 ? '0' : '1' ?>&id=<?= $inf['id_informacao'] ?>" class="act-btn <?= $inf['ativo'] == 1 ? 'act-btn-del' : 'act-btn-approve' ?>">
                                                                <?= $inf['ativo'] == 1 ? 'Ocultar' : 'Publicar' ?>
                                                            </a>
                                                        <?php endif; ?>
                                                    <?php endif; ?>

                                                    <!-- Link para carregar este card no formulário de edição -->
                                                    <a href="informacao.php?acao=editar&id=<?= $inf['id_informacao'] ?>" class="act-btn act-btn-edit">Editar</a>
                                                    <!-- Link para excluir o card após confirmação do usuário -->
                                                    <a href="informacao.php?acao=excluir&id=<?= $inf['id_informacao'] ?>" onclick="return confirm('Deseja excluir este conteúdo?')" class="act-btn act-btn-del">Excluir</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <!-- Fim do loop while dos cards -->
                                    <?php endwhile; ?>
                                <!-- Caso não haja nenhum card cadastrado -->
                                <?php else: ?>
                                    <!-- Linha de aviso de tabela vazia -->
                                    <tr>
                                        <!-- Mensagem centralizada ocupando as 6 colunas -->
                                        <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">
                                            Nenhum conteúdo cadastrado até o momento.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>
    </div>

    <!-- MODAL DE REJEIÇÃO DE CARD (POST) -->
    <!-- Sobreposição escura do modal, inicialmente oculta -->
    <div id="modal-rejeitar-info" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:9999; align-items:center; justify-content:center; padding:20px;">
        <!-- Janela branca centralizada do modal -->
        <div style="background:#ffffff; border-radius:16px; max-width:480px; width:100%; padding:28px; box-shadow:0 20px 45px rgba(0,0,0,0.25);">
            <!-- Cabeçalho do modal -->
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                <!-- Título do modal -->
                <h3 style="font-family:var(--font-serif); font-size:1.35rem; font-weight:700; color:var(--text-primary); margin:0;">
                    Rejeitar Card de Informação
                </h3>
                <!-- Botão 'X' que fecha o modal -->
                <button type="button" onclick="fecharModalRejeicaoInfo()" style="background:none; border:none; font-size:1.4rem; cursor:pointer; color:var(--text-muted);">&times;</button>
            </div>
            <!-- Exibe o título do card selecionado para rejeição -->
            <p style="font-size:0.86rem; color:var(--text-muted); margin-bottom:18px;">
                Card: <strong id="modal-card-titulo-info" style="color:var(--text-primary);"></strong>
            </p>

            <!-- Formulário POST que envia a rejeição para informacao.php -->
            <form method="POST" action="informacao.php">
                <!-- Campo oculto definindo a ação 'rejeitar' -->
                <input type="hidden" name="acao_card" value="rejeitar">
                <!-- Campo oculto que recebe o ID do card via JavaScript -->
                <input type="hidden" name="id_informacao" id="modal-card-id-info" value="">

                <!-- Grupo de campo para digitar o motivo -->
                <div class="form-field" style="margin-bottom:20px;">
                    <!-- Rótulo associado ao campo de motivo -->
                    <label class="form-label" for="motivo_rejeicao_info">
                        Motivo da Rejeição (visível para a voluntária autora) *
                    </label>
                    <!-- Textarea obrigatório com a justificativa -->
                    <textarea name="motivo_rejeicao" id="motivo_rejeicao_info" class="form-input" rows="3" required placeholder="Ex: Ajustar a fonte citada, linguagem inadequada..."></textarea>
                </div>

                <!-- Botões de ação do modal -->
                <div style="display:flex; justify-content:flex-end; gap:10px;">
                    <!-- Cancela e fecha o modal -->
                    <button type="button" class="btn-pill-cream" onclick="fecharModalRejeicaoInfo()">Cancelar</button>
                    <!-- Envia o formulário confirmando a rejeição -->
                    <button type="submit" class="btn-pill-wine" style="background:#b91c1c; border-color:#b91c1c;">Confirmar Rejeição</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Script global do sistema -->
    <script src="assets/js/main.js"></script>
    <!-- Script local para abrir e fechar o modal de rejeição -->
    <script>
    // Abre o modal de rejeição e preenche ID e título do card escolhido
    function abrirModalRejeicaoInfo(id, titulo) {
        // Preenche o ID do card no input oculto
        document.getElementById('modal-card-id-info').value = id;
        // Mostra o título do card dentro do modal
        document.getElementById('modal-card-titulo-info').textContent = titulo;
        // Limpa o campo de motivo antes de exibir
        document.getElementById('motivo_rejeicao_info').value = '';
        // Seleciona o elemento do modal
        var m = document.getElementById('modal-rejeitar-info');
        // Exibe o modal centralizado com flexbox
        m.style.display = 'flex';
        // Dá foco automático ao textarea após 100ms
        setTimeout(() => document.getElementById('motivo_rejeicao_info').focus(), 100);
    }
    // Fecha o modal escondendo-o da tela
    function fecharModalRejeicaoInfo() {
        // Define display 'none' para ocultar o modal
        document.getElementById('modal-rejeitar-info').style.display = 'none';
    }
    // Permite fechar o modal clicando fora da janela branca
    window.addEventListener('click', function(e) {
        // Obtém o container externo do modal
        var m = document.getElementById('modal-rejeitar-info');
        // Fecha apenas se o clique tiver ocorrido exatamente no fundo escuro
        if (e.target === m) fecharModalRejeicaoInfo();
    });
    </script>
</body>
</html>
