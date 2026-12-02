<?php
// Inicia ou retoma a sessão PHP para identificar a voluntária logada
session_start();
// Inclui o arquivo de conexão com o banco de dados MySQL (variável $conexao)
require_once "conecta.php";
// Configura a conexão para usar utf8mb4, garantindo suporte completo a acentos e emojis
mysqli_set_charset($conexao, "utf8mb4");
// Inclui o módulo de notificações por e-mail (usado ao cadastrar novo card)
require_once "includes/email.php";

// Verifica se existe um usuário autenticado na sessão
if (!isset($_SESSION["id_usuario"])) {
    // Redireciona visitantes não logados para a página de login
    header("Location: login.php");
    // Encerra a execução do script imediatamente
    exit;
}

// Obtém o ID numérico do usuário logado na sessão
$id_user_logado   = intval($_SESSION["id_usuario"]);
// Obtém o nome do usuário logado, usando "Voluntária" como padrão se estiver ausente
$nome_user_logado = $_SESSION["nome"] ?? "Voluntária";
// Obtém o perfil do usuário logado (ex.: 'voluntario' ou 'admin')
$tipo_user_logado = $_SESSION["tipo"] ?? "voluntario";

// Define o título principal exibido no topo da página
$titulo_pagina    = "Meus Cards de Conteúdo";
// Define o subtítulo institucional exibido na barra superior
$subtitulo_pagina = "CONTEÚDOS INFORMATIVOS E DIREITOS DA MULHER";

// Mapeia os códigos de status da URL (?status=...) para mensagens de feedback na interface
$msgs = [
    // Mensagem exibida após o envio de um novo card
    'cadastrado' => ['tipo' => 'sucesso', 'texto' => 'Card enviado para aprovação com sucesso! Ele será analisado pelo administrador antes de ser publicado.'],
    // Mensagem exibida após editar um card existente
    'atualizado' => ['tipo' => 'sucesso', 'texto' => 'Card atualizado com sucesso! Como foi editado, ele voltou para o status "Pendente" para reavaliação.'],
    // Mensagem exibida após excluir um card
    'excluido'   => ['tipo' => 'sucesso', 'texto' => 'Card excluído com sucesso.'],
    // Mensagem exibida quando campos obrigatórios não são preenchidos
    'erro_dados' => ['tipo' => 'erro',    'texto' => 'Por favor, preencha o Título e o Texto informativo.'],
    // Mensagem exibida quando alguém tenta editar um card que não pertence ao próprio usuário
    'erro_permissao' => ['tipo' => 'erro', 'texto' => 'Você não tem permissão para alterar este conteúdo.']
];
// Seleciona a mensagem correspondente ao parâmetro 'status' da URL, ou null se não houver
$msg_feedback = $msgs[$_GET['status'] ?? ''] ?? null;

// ── 1. EXCLUSÃO DE CARD VIA POST ──────────────────────────────────────────────
// Verifica se a requisição é POST e se a ação solicitada é 'excluir'
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['acao'] ?? '') === 'excluir') {
    // Converte o ID do card recebido do formulário para inteiro
    $id_del = intval($_POST['id_informacao'] ?? 0);
    // Só executa a exclusão se o ID for válido (maior que zero)
    if ($id_del > 0) {
        // Prepara DELETE filtrando por id_informacao e id_autor para impedir exclusão de cards de terceiros
        $stmt_del = mysqli_prepare($conexao, "DELETE FROM informacao WHERE id_informacao = ? AND id_autor = ?");
        // Associa o ID do card e o ID do usuário logado aos marcadores '?'
        mysqli_stmt_bind_param($stmt_del, "ii", $id_del, $id_user_logado);
        // Executa o comando DELETE no banco de dados
        mysqli_stmt_execute($stmt_del);
        // Redireciona usando padrão PRG (Post-Redirect-Get) com status de excluído
        header("Location: meus_cards.php?status=excluido");
        // Interrompe o script após o redirecionamento
        exit;
    }
}

// ── 2. CADASTRO OU EDIÇÃO DE CARD VIA POST ────────────────────────────────────
// Verifica se a requisição é POST e se a ação é 'cadastrar' ou 'editar'
if ($_SERVER["REQUEST_METHOD"] === "POST" && in_array(($_POST['acao'] ?? ''), ['cadastrar', 'editar'])) {
    // Armazena qual operação está sendo realizada
    $acao      = $_POST['acao'];
    // Captura o código/ordem do card (padrão '01')
    $codigo    = trim($_POST['codigo'] ?? '01');
    // Captura a categoria selecionada (padrão 'direitos')
    $categoria = trim($_POST['categoria'] ?? 'direitos');
    // Captura e limpa o título do card
    $titulo    = trim($_POST['titulo'] ?? '');
    // Captura e limpa o resumo curto do card
    $resumo    = trim($_POST['resumo'] ?? '');
    // Captura e limpa o texto informativo completo
    $texto     = trim($_POST['texto'] ?? '');
    // Captura e limpa a fonte oficial informada
    $fonte     = trim($_POST['fonte'] ?? '');
    // Captura e limpa o link externo oficial
    $link      = trim($_POST['link'] ?? '');
    // Converte o ID do card para inteiro (usado no modo editar)
    $id_info   = intval($_POST['id_informacao'] ?? 0);

    // Valida que os dois campos obrigatórios (título e texto) foram preenchidos
    if ($titulo && $texto) {
        // Caso seja um novo cadastro de card
        if ($acao === 'cadastrar') {
            // Todo card criado por voluntário nasce como 'pendente' para revisão da coordenação
            $stmt = mysqli_prepare($conexao, 
                "INSERT INTO informacao (codigo, categoria, titulo, resumo, texto, fonte, link, ativo, id_usuario, id_autor, status, data_criacao) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 'pendente', NOW())");
            // Vincula os 7 textos (s) e 2 IDs inteiros (i) do autor/usuário na ordem da query
            mysqli_stmt_bind_param($stmt, "sssssssii", $codigo, $categoria, $titulo, $resumo, $texto, $fonte, $link, $id_user_logado, $id_user_logado);
            // Executa a inserção e verifica se foi bem-sucedida
            if (mysqli_stmt_execute($stmt)) {
                // Envia notificação por e-mail ao administrador avisando do novo card pendente (se configurado)
                notificarAdminNovoCard($conexao, $titulo, $nome_user_logado);
                // Redireciona para evitar reenvio de formulário ao atualizar a página
                header("Location: meus_cards.php?status=cadastrado");
                // Encerra o script após o redirect
                exit;
            }
        // Caso seja atualização de um card já existente
        } elseif ($acao === 'editar' && $id_info > 0) {
            // Ao editar, o status volta para 'pendente' e o motivo de rejeição anterior é limpo (NULL)
            $stmt = mysqli_prepare($conexao, 
                "UPDATE informacao 
                 SET codigo=?, categoria=?, titulo=?, resumo=?, texto=?, fonte=?, link=?, status='pendente', motivo_rejeicao=NULL 
                 WHERE id_informacao=? AND id_autor=?");
            // Vincula os campos atualizados, o ID do card e o ID do autor logado (segurança de posse)
            mysqli_stmt_bind_param($stmt, "sssssssii", $codigo, $categoria, $titulo, $resumo, $texto, $fonte, $link, $id_info, $id_user_logado);
            // Executa a atualização no banco de dados
            if (mysqli_stmt_execute($stmt)) {
                // Redireciona informando que o card foi atualizado e voltou para aprovação
                header("Location: meus_cards.php?status=atualizado");
                // Encerra a execução do script
                exit;
            }
        }
    } else {
        // Se faltar título ou texto, redireciona exibindo a mensagem de erro de dados
        header("Location: meus_cards.php?status=erro_dados");
        // Encerra a execução do script
        exit;
    }
}

// ── 3. CARREGAMENTO DE DADOS PARA MODO EDIÇÃO (VIA GET) ───────────────────────
// Define inicialmente que a página está no modo de cadastro (não edição)
$modo_edicao = false;
// Inicializa o array com valores padrão vazios para preencher o formulário
$info_edit = [
    'id_informacao' => '', 'codigo' => '01', 'categoria' => 'direitos', 
    'titulo' => '', 'resumo' => '', 'texto' => '', 'fonte' => '', 'link' => ''
];

// Verifica se a URL pediu edição (?acao=editar&id=...) com um ID numérico válido
if (($_GET['acao'] ?? '') === 'editar' && ($id_edit = intval($_GET['id'] ?? 0))) {
    // Busca o card garantindo que ele pertença ao usuário logado (id_autor = ?)
    $stmt_busca = mysqli_prepare($conexao, "SELECT * FROM informacao WHERE id_informacao = ? AND id_autor = ?");
    // Associa o ID do card e o ID da voluntária logada
    mysqli_stmt_bind_param($stmt_busca, "ii", $id_edit, $id_user_logado);
    // Executa a consulta preparada
    mysqli_stmt_execute($stmt_busca);
    // Obtém o resultado da consulta
    $res_busca = mysqli_stmt_get_result($stmt_busca);
    // Se o card existir e pertencer à usuária, preenche o formulário com seus dados
    if ($dados = mysqli_fetch_assoc($res_busca)) {
        // Substitui os valores padrão pelos dados vindos do banco
        $info_edit = $dados;
        // Ativa a flag de modo edição para mudar título, botão e ação do formulário
        $modo_edicao = true;
    } else {
        // Caso o card não exista ou seja de outro autor, redireciona com erro de permissão
        header("Location: meus_cards.php?status=erro_permissao");
        // Interrompe a execução do script
        exit;
    }
}

// ── 4. LISTAGEM DOS CARDS DA VOLUNTÁRIA LOGADA ────────────────────────────────
// Prepara consulta para listar todos os cards criados pela usuária logada, do mais novo para o mais antigo
$stmt_lista = mysqli_prepare($conexao, "SELECT * FROM informacao WHERE id_autor = ? ORDER BY id_informacao DESC");
// Vincula o ID da usuária logada ao marcador '?'
mysqli_stmt_bind_param($stmt_lista, "i", $id_user_logado);
// Executa a consulta de listagem
mysqli_stmt_execute($stmt_lista);
// Obtém o conjunto de resultados para exibir na tabela HTML
$lista_meus_cards = mysqli_stmt_get_result($stmt_lista);
// Conta quantos cards foram retornados para exibir no cabeçalho da tabela
$total_cards = mysqli_num_rows($lista_meus_cards);
?>
<!-- Declara o documento como HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz da página com idioma português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho da página com metadados, fontes e estilos -->
<head>
    <!-- Define a codificação de caracteres como UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura a visualização responsiva para dispositivos móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título da aba do navegador -->
    <title>Meus Cards de Informação — Rede Valente</title>
    <!-- Pré-conexão com o Google Fonts para carregamento mais rápido -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conexão com o servidor estático de fontes -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa o CSS global do sistema evitando cache antigo com time() -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <!-- Regras CSS exclusivas desta tela de gerenciamento de cards -->
    <style>
        /* Layout em duas colunas: formulário de 380px à esquerda e tabela ocupando o restante à direita */
        .grid-crud-layout {
            /* Ativa CSS Grid */
            display: grid;
            /* Define coluna fixa de 380px para o formulário e coluna flexível para a tabela */
            grid-template-columns: 380px 1fr;
            /* Espaçamento de 28px entre formulário e tabela */
            gap: 28px;
            /* Alinha ambos os cartões pelo topo */
            align-items: start;
        }
        /* Regra responsiva para telas menores ou iguais a 1024px */
        @media (max-width: 1024px) {
            /* Empilha o formulário acima da tabela em uma única coluna */
            .grid-crud-layout { grid-template-columns: 1fr; }
        }
        /* Caixa destacada para exibir o motivo caso um card tenha sido rejeitado */
        .status-box-motivo {
            /* Fundo rosa claro de alerta */
            background: #fff1f2;
            /* Borda vermelha suave */
            border: 1px solid #fecdd3;
            /* Cor vinho/vermelha escura para contraste do texto */
            color: #9f1239;
            /* Espaçamento interno */
            padding: 8px 12px;
            /* Cantos arredondados */
            border-radius: 8px;
            /* Fonte pequena para caber na célula da tabela */
            font-size: 0.8rem;
            /* Altura de linha confortável */
            line-height: 1.4;
            /* Margem superior para separar do selo "Rejeitado" */
            margin-top: 6px;
        }
    </style>
</head>
<!-- Corpo da página com estilo padrão da área restrita -->
<body class="admin-body">

    <!-- Inclui o menu lateral de navegação do painel -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Área principal à direita da barra lateral -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior com título e dados da usuária logada -->
        <?php include "includes/topbar.php"; ?>

        <!-- Container principal do conteúdo da tela -->
        <main class="admin-content-area">

            <!-- Exibe a barra de feedback quando há parâmetro status válido na URL -->
            <?php if ($msg_feedback): ?>
                <!-- Caixa de alerta verde para sucesso ou vermelha para erro -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem escapado contra XSS -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão simples em JS inline para fechar a notificação na tela -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <!-- Fim do bloco condicional de feedback -->
            <?php endif; ?>

            <!-- Grade principal dividindo formulário (esquerda) e listagem (direita) -->
            <div class="grid-crud-layout">

                <!-- COLUNA ESQUERDA: FORMULÁRIO DE CRIAÇÃO OU EDIÇÃO DE CARD -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão do formulário -->
                    <div class="admin-card-header">
                        <!-- Container do título e subtítulo -->
                        <div>
                            <!-- Título dinâmico conforme o modo (edição ou novo cadastro) -->
                            <h2 class="admin-card-title"><?= $modo_edicao ? 'Editar Card' : 'Sugerir Novo Card' ?></h2>
                            <!-- Mensagem explicando o fluxo de aprovação -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">
                                <!-- Texto adaptado para edição ou criação -->
                                <?= $modo_edicao ? 'Ao salvar, o card voltará para status Pendente' : 'O conteúdo passará por aprovação antes de ir ao ar' ?>
                            </span>
                        </div>
                        <!-- Botão para sair do modo edição e voltar ao formulário limpo -->
                        <?php if ($modo_edicao): ?>
                            <!-- Link simples que recarrega meus_cards.php sem parâmetros de edição -->
                            <a href="meus_cards.php" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px;">Cancelar</a>
                        <!-- Fim da verificação de modo edição -->
                        <?php endif; ?>
                    </div>

                    <!-- Área interna do formulário -->
                    <div style="padding:24px;">
                        <!-- Formulário enviado via POST para o próprio arquivo meus_cards.php -->
                        <form method="POST" action="meus_cards.php">
                            <!-- Campo oculto indicando ao PHP se deve 'editar' ou 'cadastrar' -->
                            <input type="hidden" name="acao" value="<?= $modo_edicao ? 'editar' : 'cadastrar' ?>">
                            <!-- No modo edição, envia também o ID do card que está sendo alterado -->
                            <?php if ($modo_edicao): ?>
                                <!-- Campo oculto com o id_informacao escapado -->
                                <input type="hidden" name="id_informacao" value="<?= htmlspecialchars($info_edit['id_informacao']) ?>">
                            <!-- Fim do campo oculto de edição -->
                            <?php endif; ?>

                            <!-- Linha com 2 campos lado a lado: Código/Ordem e Categoria -->
                            <div class="form-grid-2col" style="margin-bottom:0;">
                                <!-- Campo: Código / Ordem de exibição -->
                                <div class="form-field">
                                    <!-- Rótulo do campo código -->
                                    <label class="form-label">Código / Ordem</label>
                                    <!-- Input de texto para numeração do card -->
                                    <input type="text" name="codigo" class="form-input" placeholder="Ex: 01, 02..." value="<?= htmlspecialchars($info_edit['codigo']) ?>">
                                </div>
                                <!-- Campo: Categoria temática do card -->
                                <div class="form-field">
                                    <!-- Rótulo do select de categoria -->
                                    <label class="form-label">Categoria</label>
                                    <!-- Menu suspenso com as categorias disponíveis -->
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

                            <!-- Campo obrigatório: Título do Card -->
                            <div class="form-field">
                                <!-- Rótulo do título -->
                                <label class="form-label">Título do Card *</label>
                                <!-- Input obrigatório preenchido com o título atual no modo edição -->
                                <input type="text" name="titulo" class="form-input" required placeholder="Ex: Medidas Protetivas de Urgência" value="<?= htmlspecialchars($info_edit['titulo']) ?>">
                            </div>

                            <!-- Campo opcional: Resumo curto exibido na frente do card -->
                            <div class="form-field">
                                <!-- Rótulo do resumo -->
                                <label class="form-label">Resumo Exibido no Card</label>
                                <!-- Input de texto para a frase resumida -->
                                <input type="text" name="resumo" class="form-input" placeholder="Frase curta de apresentação..." value="<?= htmlspecialchars($info_edit['resumo']) ?>">
                            </div>

                            <!-- Campo obrigatório: Texto informativo completo exibido no modal -->
                            <div class="form-field">
                                <!-- Rótulo do texto completo -->
                                <label class="form-label">Texto Informativo Completo *</label>
                                <!-- Área de texto com 5 linhas e preenchimento obrigatório -->
                                <textarea name="texto" class="form-input" rows="5" required placeholder="Explicação clara, humanizada e detalhada para as mulheres..."><?= htmlspecialchars($info_edit['texto']) ?></textarea>
                            </div>

                            <!-- Campo opcional: Fonte oficial de referência -->
                            <div class="form-field">
                                <!-- Rótulo da fonte -->
                                <label class="form-label">Fonte Oficial para Consulta</label>
                                <!-- Input indicando lei, órgão ou documento oficial -->
                                <input type="text" name="fonte" class="form-input" placeholder="Ex: Lei 11.340/2006 / CNJ" value="<?= htmlspecialchars($info_edit['fonte']) ?>">
                            </div>

                            <!-- Campo opcional: Link externo oficial validado como URL -->
                            <div class="form-field" style="margin-bottom:20px;">
                                <!-- Rótulo do link -->
                                <label class="form-label">Link Externo Oficial (Opcional)</label>
                                <!-- Input tipo url para links oficiais externos -->
                                <input type="url" name="link" class="form-input" placeholder="https://www.gov.br/..." value="<?= htmlspecialchars($info_edit['link']) ?>">
                            </div>

                            <!-- Aviso informativo reforçando a moderação pela coordenação -->
                            <div style="background:#fcf9f5; border:1px solid var(--border-soft); border-radius:10px; padding:12px; margin-bottom:18px; font-size:0.8rem; color:var(--text-muted); line-height:1.5;">
                                ℹ️ <strong>Importante:</strong> Seus conteúdos passarão pela revisão da coordenação antes de serem exibidos no site público da Rede Valente.
                            </div>

                            <!-- Botão principal de envio do formulário -->
                            <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:12px;">
                                <!-- Texto dinâmico dependendo se está editando ou criando -->
                                <?= $modo_edicao ? 'Salvar e Enviar para Nova Aprovação' : 'Enviar Card para Aprovação' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- COLUNA DIREITA: TABELA DE LISTAGEM DOS CARDS DA VOLUNTÁRIA -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão de listagem -->
                    <div class="admin-card-header">
                        <!-- Título com contador total e descrição -->
                        <div>
                            <!-- Mostra a quantidade total de cards cadastrados pela voluntária -->
                            <h2 class="admin-card-title">Meus Conteúdos Sugeridos (<?= $total_cards ?>)</h2>
                            <!-- Subtítulo explicativo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">Acompanhe o status de avaliação de cada card cadastrado por você</span>
                        </div>
                    </div>

                    <!-- Container com rolagem horizontal para telas pequenas -->
                    <div class="table-responsive">
                        <!-- Tabela padrão do painel administrativo -->
                        <table class="admin-table">
                            <!-- Cabeçalho das colunas da tabela -->
                            <thead>
                                <!-- Linha de títulos -->
                                <tr>
                                    <!-- Coluna de ordem/código -->
                                    <th style="width:50px;">Ord.</th>
                                    <!-- Coluna de título, resumo e data -->
                                    <th>Título e Resumo</th>
                                    <!-- Coluna da categoria -->
                                    <th>Categoria</th>
                                    <!-- Coluna do status de aprovação e eventual motivo de rejeição -->
                                    <th>Status de Aprovação</th>
                                    <!-- Coluna alinhada à direita para botões Editar e Excluir -->
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Verifica se a voluntária já enviou pelo menos um card -->
                                <?php if ($total_cards > 0): ?>
                                    <!-- Percorre cada card retornado pela consulta SQL -->
                                    <?php while ($card = mysqli_fetch_assoc($lista_meus_cards)): ?>
                                        <!-- Linha individual representando um card -->
                                        <tr>
                                            <!-- Célula 1: Código numérico do card -->
                                            <td>
                                                <!-- Destaque tipográfico em fonte serifada -->
                                                <span style="font-family:var(--font-serif); font-size:1.05rem; font-weight:700; color:var(--wine-primary);">
                                                    <!-- Exibe o código ou '00' se estiver nulo -->
                                                    <?= htmlspecialchars($card['codigo'] ?? '00') ?>
                                                </span>
                                            </td>
                                            <!-- Célula 2: Título, trecho resumido e data de criação -->
                                            <td>
                                                <!-- Título do card em negrito -->
                                                <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($card['titulo']) ?></strong>
                                                <!-- Resumo ou primeiros 80 caracteres do texto completo -->
                                                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px; max-width:340px;">
                                                    <!-- Usa o resumo se existir; caso contrário recorta o texto -->
                                                    <?= htmlspecialchars($card['resumo'] ?? substr($card['texto'], 0, 80) . '...') ?>
                                                </div>
                                                <!-- Data e hora em que o card foi enviado -->
                                                <div style="font-size:0.72rem; color:var(--text-muted); margin-top:4px;">
                                                    <!-- Formata a data do banco para o padrão brasileiro -->
                                                    Enviado em: <?= date('d/m/Y H:i', strtotime($card['data_criacao'])) ?>
                                                </div>
                                            </td>
                                            <!-- Célula 3: Etiqueta da categoria -->
                                            <td>
                                                <!-- Selo discreto em letras maiúsculas -->
                                                <span style="background:#f2eae2; padding:3px 8px; border-radius:6px; font-size:0.75rem; font-weight:600; text-transform:uppercase;">
                                                    <!-- Nome da categoria escapado -->
                                                    <?= htmlspecialchars($card['categoria']) ?>
                                                </span>
                                            </td>
                                            <!-- Célula 4: Status atual da revisão pela coordenação -->
                                            <td>
                                                <!-- Caso 1: Card aprovado e publicado na página inicial -->
                                                <?php if ($card['status'] === 'aprovado'): ?>
                                                    <!-- Selo verde de aprovado -->
                                                    <span class="badge-status badge-active">Aprovado</span>
                                                    <!-- Confirmação de visibilidade pública -->
                                                    <div style="font-size:0.72rem; color:#155738; margin-top:4px; font-weight:600;">
                                                        ✔ Visível no site público
                                                    </div>
                                                <!-- Caso 2: Card rejeitado pela coordenação -->
                                                <?php elseif ($card['status'] === 'rejeitado'): ?>
                                                    <!-- Selo vermelho de rejeitado -->
                                                    <span class="badge-status badge-inactive">Rejeitado</span>
                                                    <!-- Se houver justificativa cadastrada pelo admin, exibe a caixa de motivo -->
                                                    <?php if (!empty($card['motivo_rejeicao'])): ?>
                                                        <!-- Caixa rosada com a explicação para que a voluntária possa corrigir -->
                                                        <div class="status-box-motivo">
                                                            <!-- Exibe o motivo da rejeição protegido com htmlspecialchars -->
                                                            <strong>Motivo:</strong> <?= htmlspecialchars($card['motivo_rejeicao']) ?>
                                                        </div>
                                                    <!-- Fim da verificação de motivo -->
                                                    <?php endif; ?>
                                                <!-- Caso 3: Card aguardando análise -->
                                                <?php else: ?>
                                                    <!-- Selo amarelo/pendente -->
                                                    <span class="badge-status badge-pending">Pendente</span>
                                                    <!-- Mensagem informativa de espera -->
                                                    <div style="font-size:0.72rem; color:#92400e; margin-top:4px;">
                                                        ⏳ Aguardando revisão
                                                    </div>
                                                <!-- Fim da estrutura condicional de status -->
                                                <?php endif; ?>
                                            </td>
                                            <!-- Célula 5: Botões de ação (Editar e Excluir) -->
                                            <td style="text-align:right;">
                                                <!-- Container flexível alinhando os dois botões lado a lado -->
                                                <div style="display:inline-flex; gap:6px; align-items:center;">
                                                    <!-- Link GET que carrega este card no formulário à esquerda para edição -->
                                                    <a href="meus_cards.php?acao=editar&id=<?= $card['id_informacao'] ?>" class="act-btn act-btn-edit" title="Editar este card">
                                                        Editar
                                                    </a>
                                                    <!-- Formulário POST dedicado para excluir com confirmação JS -->
                                                    <form method="POST" action="meus_cards.php" style="display:inline;" onsubmit="return confirm('Deseja realmente excluir este card?')">
                                                        <!-- Campo oculto indicando a ação excluir -->
                                                        <input type="hidden" name="acao" value="excluir">
                                                        <!-- Campo oculto com o ID do card a remover -->
                                                        <input type="hidden" name="id_informacao" value="<?= $card['id_informacao'] ?>">
                                                        <!-- Botão de envio da exclusão -->
                                                        <button type="submit" class="act-btn act-btn-del" style="border:none; cursor:pointer;">
                                                            Excluir
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <!-- Fim do laço while que percorre os cards -->
                                    <?php endwhile; ?>
                                <!-- Caso a voluntária ainda não tenha nenhum card cadastrado -->
                                <?php else: ?>
                                    <!-- Linha única ocupando todas as 5 colunas da tabela -->
                                    <tr>
                                        <!-- Mensagem de estado vazio convidando a cadastrar o primeiro card -->
                                        <td colspan="5" style="text-align:center; padding:36px; color:var(--text-muted);">
                                            Você ainda não cadastrou nenhum card. Use o formulário ao lado para enviar sua primeira sugestão!
                                        </td>
                                    </tr>
                                <!-- Fim da verificação de total_cards -->
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>
    </div>

    <!-- Carrega o script JavaScript global do painel -->
    <script src="assets/js/main.js"></script>
</body>
</html>
