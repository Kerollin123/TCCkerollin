<?php
// Inicia ou retoma a sessão do usuário logado
session_start();
// Importa a conexão com o banco de dados MySQL ($conexao)
require_once "conecta.php";
// Configura a codificação de caracteres para UTF-8 completo
mysqli_set_charset($conexao, "utf8mb4");

// Bloqueia o acesso se o usuário não estiver autenticado
if (!isset($_SESSION["id_usuario"])) {
    // Redireciona para a página de login
    header("Location: login.php");
    // Encerra a execução do script
    exit;
}

// Verifica se o usuário logado tem perfil de administrador
$is_admin = isset($_SESSION["tipo"]) && $_SESSION["tipo"] === "admin";
// Define o título da página para a barra superior
$titulo_pagina = "Gestão de Profissionais";
// Define o subtítulo da página para a barra superior
$subtitulo_pagina = "APOIO PSICOLÓGICO E SOCIAL";

// Mapa de mensagens de retorno exibidas conforme ?status= na URL
$msgs = [
    'cadastrado'  => ['tipo' => 'sucesso', 'texto' => 'Profissional cadastrado com sucesso!'],
    'atualizado'  => ['tipo' => 'sucesso', 'texto' => 'Dados do profissional atualizados!'],
    'excluido'    => ['tipo' => 'sucesso', 'texto' => 'Profissional excluído da base.'],
    'aprovado_ok' => ['tipo' => 'sucesso', 'texto' => 'Perfil profissional APROVADO! Agora ele é exibido no site público.'],
    'desaprovado' => ['tipo' => 'sucesso', 'texto' => 'Perfil profissional colocado em análise (oculto no site público).'],
    'erro_dados'  => ['tipo' => 'erro',    'texto' => 'Preencha o Nome, Tipo de Profissional e Cidade.']
];
// Seleciona a mensagem correspondente ao parâmetro 'status' da URL, ou null se não existir
$msg_feedback = $msgs[$_GET['status'] ?? ''] ?? null;

// Alterna aprovação e visibilidade pública do profissional (somente admin via GET)
if ($is_admin && in_array(($_GET['acao'] ?? ''), ['aprovar', 'desaprovar']) && ($id_aprov = intval($_GET['id'] ?? 0))) {
    // Define 1 para aprovar/ativar ou 0 para colocar em análise/ocultar
    $novo_status = ($_GET['acao'] === 'aprovar') ? 1 : 0;
    // Prepara a atualização simultânea de 'aprovado' e 'ativo'
    $stmt = mysqli_prepare($conexao, "UPDATE profissional SET aprovado = ?, ativo = ? WHERE id_profissional = ?");
    // Vincula os três inteiros ("iii")
    mysqli_stmt_bind_param($stmt, "iii", $novo_status, $novo_status, $id_aprov);
    // Executa a atualização no banco
    mysqli_stmt_execute($stmt);
    // Redireciona com a mensagem adequada ao novo estado
    header("Location: profissional.php?status=" . ($novo_status === 1 ? 'aprovado_ok' : 'desaprovado'));
    // Encerra o script
    exit;
}

// Exclui um cadastro de profissional (somente admin via GET)
if ($is_admin && ($_GET['acao'] ?? '') === 'excluir' && ($id_del = intval($_GET['id'] ?? 0))) {
    // Prepara o DELETE seguro pelo ID do profissional
    $stmt = mysqli_prepare($conexao, "DELETE FROM profissional WHERE id_profissional = ?");
    // Vincula o ID inteiro
    mysqli_stmt_bind_param($stmt, "i", $id_del);
    // Executa a exclusão
    mysqli_stmt_execute($stmt);
    // Redireciona confirmando a exclusão
    header("Location: profissional.php?status=excluido");
    // Encerra o script
    exit;
}

// Processa o formulário de cadastro ou edição via POST (somente admin)
if ($_SERVER["REQUEST_METHOD"] === "POST" && $is_admin) {
    // Lê a ação do formulário ('cadastrar' ou 'editar')
    $acao              = $_POST['acao'] ?? '';
    // Limpa espaços extras dos campos textuais enviados
    $nome              = trim($_POST['nome'] ?? '');
    $tipo_profissional = trim($_POST['tipo_profissional'] ?? '');
    $crp               = trim($_POST['crp'] ?? '');
    $especialidade     = trim($_POST['especialidade'] ?? '');
    $descricao         = trim($_POST['descricao'] ?? '');
    $telefone          = trim($_POST['telefone'] ?? '');
    $email             = trim($_POST['email'] ?? '');
    $endereco          = trim($_POST['endereco'] ?? '');
    // Garante que a modalidade esteja entre as opções válidas; padrão é 'ambos'
    $modalidade        = in_array($_POST['modalidade'] ?? '', ['online', 'presencial', 'ambos']) ? $_POST['modalidade'] : 'ambos';
    // Converte o ID da cidade para inteiro
    $id_cidade         = intval($_POST['id_cidade'] ?? 0);
    // Define aprovado como 1 se o checkbox foi marcado, ou 0 caso contrário
    $aprovado          = isset($_POST['aprovado']) ? 1 : 0;
    // Mantém o perfil ativo sincronizado com o status de aprovação
    $ativo             = $aprovado; // Perfil ativo se aprovado
    // Converte o ID do profissional para inteiro (usado na edição)
    $id_prof           = intval($_POST['id_profissional'] ?? 0);

    // Verifica se os campos obrigatórios (nome, tipo e cidade) foram preenchidos
    if ($nome && $tipo_profissional && $id_cidade > 0) {
        // Caso seja um novo cadastro
        if ($acao === 'cadastrar') {
            // Prepara o INSERT com todos os dados do profissional
            $stmt = mysqli_prepare($conexao, "INSERT INTO profissional (nome, tipo_profissional, crp, especialidade, descricao, telefone, email, endereco, modalidade, ativo, aprovado, id_cidade, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            // Obtém o ID do usuário logado que está cadastrando
            $id_u = $_SESSION['id_usuario'];
            // Vincula 9 strings e 4 inteiros ("sssssssssiiii")
            mysqli_stmt_bind_param($stmt, "sssssssssiiii", $nome, $tipo_profissional, $crp, $especialidade, $descricao, $telefone, $email, $endereco, $modalidade, $ativo, $aprovado, $id_cidade, $id_u);
            // Define o status de redirecionamento
            $redir = 'cadastrado';
        // Caso seja atualização de um registro existente
        } elseif ($acao === 'editar' && $id_prof > 0) {
            // Prepara o UPDATE do profissional pelo ID
            $stmt = mysqli_prepare($conexao, "UPDATE profissional SET nome=?, tipo_profissional=?, crp=?, especialidade=?, descricao=?, telefone=?, email=?, endereco=?, modalidade=?, ativo=?, aprovado=?, id_cidade=? WHERE id_profissional=?");
            // Vincula 9 strings e 4 inteiros ("sssssssssiiii")
            mysqli_stmt_bind_param($stmt, "sssssssssiiii", $nome, $tipo_profissional, $crp, $especialidade, $descricao, $telefone, $email, $endereco, $modalidade, $ativo, $aprovado, $id_cidade, $id_prof);
            // Define o status de redirecionamento
            $redir = 'atualizado';
        }

        // Executa o comando SQL e redireciona se for bem-sucedido
        if (isset($stmt) && mysqli_stmt_execute($stmt)) {
            // Redireciona evitando reenvio do formulário ao atualizar
            header("Location: profissional.php?status=$redir");
            // Encerra o script
            exit;
        }
    }
    // Redireciona com erro se faltar campo obrigatório ou ocorrer falha
    header("Location: profissional.php?status=erro_dados");
    // Encerra o script
    exit;
}

// Controla se o formulário está no modo de edição
$modo_edicao = false;
// Valores iniciais padrão para o formulário de cadastro
$prof_edit = [
    'id_profissional' => '', 'nome' => '', 'tipo_profissional' => 'Psicóloga Clínica', 
    'crp' => '', 'especialidade' => '', 'descricao' => '', 'telefone' => '', 
    'email' => '', 'endereco' => '', 'modalidade' => 'ambos', 'ativo' => 0, 'aprovado' => 0, 'id_cidade' => ''
];

// Se ?acao=editar&id=... foi solicitado, busca os dados do profissional no banco
if (($_GET['acao'] ?? '') === 'editar' && ($id_edit = intval($_GET['id'] ?? 0))) {
    // Prepara a consulta pelo ID do profissional
    $stmt = mysqli_prepare($conexao, "SELECT * FROM profissional WHERE id_profissional = ?");
    // Vincula o ID inteiro
    mysqli_stmt_bind_param($stmt, "i", $id_edit);
    // Executa a consulta
    mysqli_stmt_execute($stmt);
    // Se encontrar o profissional, carrega seus dados no formulário
    if ($res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        // Substitui os valores padrão pelos dados vindos do banco
        $prof_edit = $res;
        // Ativa o modo edição
        $modo_edicao = true;
    }
}

// Lê o filtro de status pela URL ('todos', 'aprovados' ou 'pendentes')
$filtro_status = $_GET['filtro_status'] ?? 'todos';
// Array para acumular condições WHERE conforme o filtro escolhido
$where = [];
// Filtra apenas profissionais aprovados
if ($filtro_status === 'aprovados') {
    $where[] = "p.aprovado = 1";
// Filtra apenas profissionais pendentes (em análise)
} elseif ($filtro_status === 'pendentes') {
    $where[] = "p.aprovado = 0";
}
// Monta a cláusula WHERE se houver condição aplicada
$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";

// Monta a query trazendo os profissionais com nome da cidade e sigla do estado (pendentes primeiro)
$sql = "SELECT p.*, c.nome AS nome_cidade, e.sigla 
        FROM profissional p 
        INNER JOIN cidade c ON p.id_cidade = c.id_cidade 
        INNER JOIN estado e ON c.id_estado = e.id_estado 
        $where_clause ORDER BY p.aprovado ASC, p.id_profissional DESC";
// Executa a consulta da listagem de profissionais
$lista_prof = mysqli_query($conexao, $sql);

// Busca todas as cidades e siglas de estado ordenadas por nome para o <select>
$cidades = mysqli_query($conexao, "SELECT c.id_cidade, c.nome, e.sigla FROM cidade c INNER JOIN estado e ON c.id_estado = e.id_estado ORDER BY c.nome ASC");
?>
<!-- Declara documento HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz em português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico da página -->
<head>
    <!-- Define codificação UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura visualização responsiva em telas móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título da aba do navegador -->
    <title>Gestão de Profissionais — Rede Valente</title>
    <!-- Pré-conexão com Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conexão com domínio estático das fontes -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa a folha de estilos global -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- CSS específico desta tela para dividir formulário e tabela -->
    <style>
        /* Grade com coluna de 380px para o formulário e coluna flexível para a lista */
        .grid-crud-layout {
            display: grid; /* Ativa CSS Grid */
            grid-template-columns: 380px 1fr; /* Largura das colunas */
            gap: 28px; /* Espaço entre formulário e tabela */
            align-items: start; /* Alinha ambos pelo topo */
        }
        /* Regra responsiva para telas de até 1024px */
        @media (max-width: 1024px) {
            /* Empilha formulário e tabela em uma única coluna */
            .grid-crud-layout { grid-template-columns: 1fr; }
        }
    </style>
</head>
<!-- Corpo da página administrativa -->
<body class="admin-body">

    <!-- Inclui o menu lateral -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Container principal à direita do menu lateral -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior -->
        <?php include "includes/topbar.php"; ?>

        <!-- Área principal de conteúdo -->
        <main class="admin-content-area">

            <!-- Exibe alerta colorido caso exista mensagem de feedback -->
            <?php if ($msg_feedback): ?>
                <!-- Caixa verde (sucesso) ou vermelha (erro) -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem protegido contra XSS -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão para fechar a mensagem -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <?php endif; ?>

            <!-- Grade de duas colunas: formulário + listagem -->
            <div class="grid-crud-layout">

                <!-- FORMULÁRIO -->
                <!-- Cartão do formulário de cadastro/edição -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão do formulário -->
                    <div class="admin-card-header">
                        <!-- Título e subtítulo dinâmicos -->
                        <div>
                            <!-- Mostra 'Editar Profissional' ou 'Cadastrar Profissional' -->
                            <h2 class="admin-card-title"><?= $modo_edicao ? 'Editar Profissional' : 'Cadastrar Profissional' ?></h2>
                            <!-- Subtítulo descritivo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);"><?= $modo_edicao ? 'Revisão de cadastro' : 'Adicionar psicóloga ou assistente social' ?></span>
                        </div>
                        <!-- Exibe link Cancelar apenas durante edição -->
                        <?php if ($modo_edicao): ?>
                            <!-- Recarrega profissional.php limpando o modo de edição -->
                            <a href="profissional.php" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px;">Cancelar</a>
                        <?php endif; ?>
                    </div>

                    <!-- Área interna do formulário -->
                    <div style="padding:24px;">
                        <!-- Formulário enviado via POST para profissional.php -->
                        <form method="POST" action="profissional.php">
                            <!-- Campo oculto indicando 'cadastrar' ou 'editar' -->
                            <input type="hidden" name="acao" value="<?= $modo_edicao ? 'editar' : 'cadastrar' ?>">
                            <!-- No modo edição, envia o ID oculto do profissional -->
                            <?php if ($modo_edicao): ?>
                                <!-- ID do profissional em edição -->
                                <input type="hidden" name="id_profissional" value="<?= htmlspecialchars($prof_edit['id_profissional']) ?>">
                            <?php endif; ?>

                            <!-- Campo obrigatório Nome Completo -->
                            <div class="form-field">
                                <!-- Rótulo do nome -->
                                <label class="form-label">Nome Completo do Profissional *</label>
                                <!-- Input obrigatório -->
                                <input type="text" name="nome" class="form-input" required placeholder="Ex: Dra. Mariana Vasconcelos" value="<?= htmlspecialchars($prof_edit['nome']) ?>">
                            </div>

                            <!-- Campo obrigatório Área / Ocupação -->
                            <div class="form-field">
                                <!-- Rótulo da ocupação -->
                                <label class="form-label">Área / Ocupação *</label>
                                <!-- Input obrigatório com o tipo de profissional -->
                                <input type="text" name="tipo_profissional" class="form-input" required placeholder="Ex: Psicóloga Clínica, Assistente Social..." value="<?= htmlspecialchars($prof_edit['tipo_profissional']) ?>">
                            </div>

                            <!-- Grade de 2 colunas para Registro Profissional e Modalidade -->
                            <div class="form-grid-2col" style="margin-bottom:0;">
                                <!-- Campo do número de conselho (CRP/CRESS/OAB) -->
                                <div class="form-field">
                                    <!-- Rótulo do registro -->
                                    <label class="form-label">Registro (CRP/CRESS/OAB)</label>
                                    <!-- Input de texto para o registro -->
                                    <input type="text" name="crp" class="form-input" placeholder="Ex: CRP 06/123456" value="<?= htmlspecialchars($prof_edit['crp']) ?>">
                                </div>
                                <!-- Campo de seleção da modalidade de atendimento -->
                                <div class="form-field">
                                    <!-- Rótulo da modalidade -->
                                    <label class="form-label">Modalidade</label>
                                    <!-- Select com as três modalidades aceitas -->
                                    <select name="modalidade" class="form-select">
                                        <!-- Opção Online e Presencial -->
                                        <option value="ambos" <?= $prof_edit['modalidade'] === 'ambos' ? 'selected' : '' ?>>Online e Presencial</option>
                                        <!-- Opção Somente Online -->
                                        <option value="online" <?= $prof_edit['modalidade'] === 'online' ? 'selected' : '' ?>>Somente Online</option>
                                        <!-- Opção Somente Presencial -->
                                        <option value="presencial" <?= $prof_edit['modalidade'] === 'presencial' ? 'selected' : '' ?>>Somente Presencial</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Campo Especialidade -->
                            <div class="form-field">
                                <!-- Rótulo da especialidade -->
                                <label class="form-label">Especialidade / Foco de Atuação</label>
                                <!-- Input de texto para especialidade -->
                                <input type="text" name="especialidade" class="form-input" placeholder="Ex: Acolhimento em crise, violência doméstica..." value="<?= htmlspecialchars($prof_edit['especialidade']) ?>">
                            </div>

                            <!-- Campo obrigatório Município e Estado -->
                            <div class="form-field">
                                <!-- Rótulo do município -->
                                <label class="form-label">Município e Estado *</label>
                                <!-- Select obrigatório com as cidades cadastradas -->
                                <select name="id_cidade" class="form-select" required>
                                    <!-- Opção inicial vazia -->
                                    <option value="">Selecione a cidade...</option>
                                    <!-- Reinicia o ponteiro da consulta de cidades e lista todas -->
                                    <?php mysqli_data_seek($cidades, 0); while ($c = mysqli_fetch_assoc($cidades)): ?>
                                        <!-- Opção marcada como selected se for a cidade atual do registro -->
                                        <option value="<?= $c['id_cidade'] ?>" <?= ($prof_edit['id_cidade'] == $c['id_cidade']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['nome']) ?> (<?= htmlspecialchars($c['sigla']) ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Grade de 2 colunas para Telefone e E-mail -->
                            <div class="form-grid-2col" style="margin-bottom:0;">
                                <!-- Campo Telefone / WhatsApp -->
                                <div class="form-field">
                                    <!-- Rótulo do telefone -->
                                    <label class="form-label">Telefone / WhatsApp</label>
                                    <!-- Input tipo tel -->
                                    <input type="tel" name="telefone" class="form-input" placeholder="(00) 00000-0000" value="<?= htmlspecialchars($prof_edit['telefone']) ?>">
                                </div>
                                <!-- Campo E-mail -->
                                <div class="form-field">
                                    <!-- Rótulo do e-mail -->
                                    <label class="form-label">E-mail</label>
                                    <!-- Input tipo email -->
                                    <input type="email" name="email" class="form-input" placeholder="contato@psi.com" value="<?= htmlspecialchars($prof_edit['email']) ?>">
                                </div>
                            </div>

                            <!-- Campo Endereço de Atendimento -->
                            <div class="form-field">
                                <!-- Rótulo do endereço -->
                                <label class="form-label">Endereço de Atendimento (se presencial)</label>
                                <!-- Input de texto para endereço do consultório -->
                                <input type="text" name="endereco" class="form-input" placeholder="Consultório, clínica ou bairro..." value="<?= htmlspecialchars($prof_edit['endereco']) ?>">
                            </div>

                            <!-- Campo Descrição / Apresentação Ética -->
                            <div class="form-field">
                                <!-- Rótulo da apresentação -->
                                <label class="form-label">Descrição / Apresentação Ética</label>
                                <!-- Textarea com o texto descritivo do profissional -->
                                <textarea name="descricao" class="form-input" rows="3" placeholder="Informações de acolhimento e escuta qualificada..."><?= htmlspecialchars($prof_edit['descricao']) ?></textarea>
                            </div>

                            <!-- Checkbox para aprovar e publicar o perfil no site público -->
                            <label class="checkbox-wrapper" style="margin:16px 0;">
                                <!-- Caixa de seleção marcada quando aprovado == 1 -->
                                <input type="checkbox" name="aprovado" value="1" <?= ($prof_edit['aprovado'] == 1) ? 'checked' : '' ?>>
                                <!-- Texto do checkbox -->
                                <span style="font-weight:700; color:var(--wine-primary);">
                                    Aprovar e Exibir Publicamente no Site
                                </span>
                            </label>

                            <!-- Botão de envio do formulário -->
                            <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:12px;">
                                <?= $modo_edicao ? 'Salvar Dados' : 'Cadastrar Profissional' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- LISTAGEM -->
                <!-- Cartão da tabela de profissionais -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho com título e filtros por status -->
                    <div class="admin-card-header">
                        <!-- Bloco de título e contador -->
                        <div>
                            <!-- Título mostrando total de profissionais filtrados -->
                            <h2 class="admin-card-title">Profissionais Cadastrados (<?= mysqli_num_rows($lista_prof) ?>)</h2>
                            <!-- Subtítulo descritivo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">Controle de verificação e publicação</span>
                        </div>

                        <!-- FILTROS DE STATUS -->
                        <!-- Botões de filtro rápido por status de aprovação -->
                        <div style="display:flex; gap:6px;">
                            <!-- Filtro para exibir todos os profissionais -->
                            <a href="profissional.php?filtro_status=todos" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'todos' ? 'background:#ebd3cd; font-weight:700;' : '' ?>">Todos</a>
                            <!-- Filtro para exibir apenas os pendentes -->
                            <a href="profissional.php?filtro_status=pendentes" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'pendentes' ? 'background:#fef3c7; font-weight:700;' : '' ?>">Pendentes</a>
                            <!-- Filtro para exibir apenas os aprovados -->
                            <a href="profissional.php?filtro_status=aprovados" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px; <?= $filtro_status === 'aprovados' ? 'background:#d7f0e3; font-weight:700;' : '' ?>">Aprovados</a>
                        </div>
                    </div>

                    <!-- Wrapper responsivo para rolagem horizontal -->
                    <div class="table-responsive">
                        <!-- Tabela de profissionais cadastrados -->
                        <table class="admin-table">
                            <!-- Cabeçalho da tabela -->
                            <thead>
                                <!-- Linha com os nomes das colunas -->
                                <tr>
                                    <!-- Nome, ocupação e registro -->
                                    <th>Profissional</th>
                                    <!-- Especialidade informada -->
                                    <th>Especialidade</th>
                                    <!-- Cidade/UF e modalidade -->
                                    <th>Local / Modalidade</th>
                                    <!-- Selo indicando se está visível ou em análise -->
                                    <th>Status de Exibição</th>
                                    <!-- Botões de ação -->
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Verifica se há profissionais retornados pela consulta -->
                                <?php if (mysqli_num_rows($lista_prof) > 0): ?>
                                    <!-- Percorre cada profissional retornado -->
                                    <?php while ($prof = mysqli_fetch_assoc($lista_prof)): ?>
                                        <!-- Linha do profissional -->
                                        <tr>
                                            <!-- Nome, ocupação e registro profissional -->
                                            <td>
                                                <!-- Nome completo em destaque -->
                                                <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($prof['nome']) ?></strong>
                                                <!-- Tipo profissional e registro (ou 'Sem CRP') -->
                                                <div style="font-size:0.78rem; color:var(--wine-primary); font-weight:600;">
                                                    <?= htmlspecialchars($prof['tipo_profissional']) ?> &bull; <?= htmlspecialchars($prof['crp'] ?? 'Sem CRP') ?>
                                                </div>
                                            </td>
                                            <!-- Especialidade do profissional -->
                                            <td>
                                                <!-- Texto da especialidade ou traço se vazia -->
                                                <span style="font-size:0.85rem; color:var(--text-body);"><?= htmlspecialchars($prof['especialidade'] ?? '-') ?></span>
                                            </td>
                                            <!-- Cidade, UF e modalidade -->
                                            <td>
                                                <!-- Município e sigla do estado -->
                                                <?= htmlspecialchars($prof['nome_cidade']) ?>/<?= htmlspecialchars($prof['sigla']) ?><br>
                                                <!-- Modalidade formatada com inicial maiúscula -->
                                                <span style="font-size:0.75rem; color:var(--text-muted);"><?= ucfirst($prof['modalidade']) ?></span>
                                            </td>
                                            <!-- Selo visual de aprovação -->
                                            <td>
                                                <!-- Se aprovado == 1, está visível no site público -->
                                                <?php if ($prof['aprovado'] == 1): ?>
                                                    <span class="badge-status badge-active">Aprovado (Visível)</span>
                                                <!-- Caso contrário, permanece oculto em análise -->
                                                <?php else: ?>
                                                    <span class="badge-status badge-pending">Em Análise (Oculto)</span>
                                                <?php endif; ?>
                                            </td>
                                            <!-- Botões de moderação e edição -->
                                            <td style="text-align:right;">
                                                <!-- Container flexível alinhando os botões -->
                                                <div style="display:inline-flex; gap:6px;">
                                                    <!-- Se já estiver aprovado, exibe botão Suspender; senão exibe Aprovar -->
                                                    <?php if ($prof['aprovado'] == 1): ?>
                                                        <!-- Link GET para desaprovar e ocultar do site público -->
                                                        <a href="profissional.php?acao=desaprovar&id=<?= $prof['id_profissional'] ?>" class="act-btn act-btn-del" title="Ocultar do site público">Suspender</a>
                                                    <?php else: ?>
                                                        <!-- Link GET para aprovar e publicar no site -->
                                                        <a href="profissional.php?acao=aprovar&id=<?= $prof['id_profissional'] ?>" class="act-btn act-btn-approve" title="Aprovar e exibir no site público">Aprovar</a>
                                                    <?php endif; ?>
                                                    <!-- Link para carregar este profissional no formulário de edição -->
                                                    <a href="profissional.php?acao=editar&id=<?= $prof['id_profissional'] ?>" class="act-btn act-btn-edit">Editar</a>
                                                    <!-- Link para excluir o profissional com confirmação -->
                                                    <a href="profissional.php?acao=excluir&id=<?= $prof['id_profissional'] ?>" onclick="return confirm('Deseja excluir este cadastro?')" class="act-btn act-btn-del">Excluir</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <!-- Fim do loop while dos profissionais -->
                                    <?php endwhile; ?>
                                <!-- Caso nenhum profissional corresponda ao filtro -->
                                <?php else: ?>
                                    <!-- Linha de aviso de tabela vazia -->
                                    <tr>
                                        <!-- Mensagem centralizada ocupando todas as 5 colunas -->
                                        <td colspan="5" style="text-align:center; padding:32px; color:var(--text-muted);">
                                            Nenhum profissional encontrado para os filtros selecionados.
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

    <!-- Script JavaScript principal do painel -->
    <script src="assets/js/main.js"></script>
</body>
</html>
