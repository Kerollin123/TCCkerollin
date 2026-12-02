<?php
// Inicia ou retoma a sessão do usuário logado
session_start();
// Importa a conexão com o banco de dados MySQL ($conexao)
require_once "conecta.php";
// Configura o charset da conexão para UTF-8 completo
mysqli_set_charset($conexao, "utf8mb4");

// Verifica se existe usuário logado; se não houver, redireciona para o login
if (!isset($_SESSION["id_usuario"])) {
    // Envia cabeçalho de redirecionamento para login.php
    header("Location: login.php");
    // Encerra a execução da página
    exit;
}

// Verifica se o usuário autenticado possui perfil de administrador (controla permissões de escrita)
$is_admin = isset($_SESSION["tipo"]) && $_SESSION["tipo"] === "admin";
// Define o título da página para a barra superior
$titulo_pagina = "Gestão de Instituições";
// Define o subtítulo da página para a barra superior
$subtitulo_pagina = "REDE DE APOIO E PROTEÇÃO";

// Mapeamento das mensagens de feedback conforme o parâmetro ?status= da URL
$msgs = [
    'cadastrado'  => ['tipo' => 'sucesso', 'texto' => 'Instituição cadastrada com sucesso!'],
    'atualizado'  => ['tipo' => 'sucesso', 'texto' => 'Instituição atualizada com sucesso!'],
    'excluido'    => ['tipo' => 'sucesso', 'texto' => 'Instituição removida da base.'],
    'toggle_ok'   => ['tipo' => 'sucesso', 'texto' => 'Status da instituição alterado com sucesso!'],
    'erro_dados'  => ['tipo' => 'erro',    'texto' => 'Por favor, preencha o Nome, Tipo e Município da instituição.']
];
// Seleciona a mensagem correspondente ao parâmetro 'status', ou null se não houver
$msg_feedback = $msgs[$_GET['status'] ?? ''] ?? null;

// Alterna os campos booleanos 'ativo' ou 'verificado' quando solicitado por um admin via GET
if ($is_admin && ($_GET['acao'] ?? '') === 'toggle' && ($id_toggle = intval($_GET['id'] ?? 0))) {
    // Limita o nome da coluna apenas a 'verificado' ou 'ativo' (evita injeção de SQL)
    $campo = ($_GET['campo'] ?? 'ativo') === 'verificado' ? 'verificado' : 'ativo';
    // Converte o novo valor recebido para inteiro (0 ou 1)
    $novo = intval($_GET['valor'] ?? 0);
    // Prepara a atualização na coluna escolhida
    $stmt = mysqli_prepare($conexao, "UPDATE instituicao SET $campo = ? WHERE id_instituicao = ?");
    // Vincula os dois parâmetros inteiros ("ii")
    mysqli_stmt_bind_param($stmt, "ii", $novo, $id_toggle);
    // Executa a atualização no banco
    mysqli_stmt_execute($stmt);
    // Redireciona informando que o status foi alterado
    header("Location: instituicao.php?status=toggle_ok");
    // Encerra o script
    exit;
}

// Exclui uma instituição caso o usuário seja admin e envie ?acao=excluir&id=...
if ($is_admin && ($_GET['acao'] ?? '') === 'excluir' && ($id_del = intval($_GET['id'] ?? 0))) {
    // Prepara a remoção segura pelo ID da instituição
    $stmt = mysqli_prepare($conexao, "DELETE FROM instituicao WHERE id_instituicao = ?");
    // Vincula o ID inteiro
    mysqli_stmt_bind_param($stmt, "i", $id_del);
    // Executa o DELETE no banco
    mysqli_stmt_execute($stmt);
    // Redireciona confirmando a exclusão
    header("Location: instituicao.php?status=excluido");
    // Encerra o script
    exit;
}

// Processa o formulário de cadastro ou edição enviado via POST por um administrador
if ($_SERVER["REQUEST_METHOD"] === "POST" && $is_admin) {
    // Lê a ação do formulário ('cadastrar' ou 'editar')
    $acao        = $_POST['acao'] ?? '';
    // Limpa espaços extras dos campos textuais do formulário
    $nome        = trim($_POST['nome'] ?? '');
    $tipo        = trim($_POST['tipo'] ?? '');
    $descricao   = trim($_POST['descricao'] ?? '');
    $telefone    = trim($_POST['telefone'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $endereco    = trim($_POST['endereco'] ?? '');
    $bairro_nome = trim($_POST['bairro'] ?? '');
    $cep         = trim($_POST['cep'] ?? '');
    $horario     = trim($_POST['horario_funcionamento'] ?? '');
    // Converte latitude e longitude para float ou mantém null se estiverem vazias
    $lat         = ($_POST['lat'] ?? '') !== '' ? floatval($_POST['lat']) : null;
    $lng         = ($_POST['lng'] ?? '') !== '' ? floatval($_POST['lng']) : null;
    // Converte o ID da cidade para inteiro
    $id_cidade   = intval($_POST['id_cidade'] ?? 0);
    // Converte os checkboxes para 1 (marcado) ou 0 (desmarcado)
    $ativo       = isset($_POST['ativo']) ? 1 : 0;
    $verificado  = isset($_POST['verificado']) ? 1 : 0;
    // Converte o ID da instituição (usado na edição) para inteiro
    $id_inst     = intval($_POST['id_instituicao'] ?? 0);

    // Valida se os campos obrigatórios (nome, tipo e cidade) foram informados
    if ($nome && $tipo && $id_cidade > 0) {
        // Inicializa o ID do bairro como nulo
        $id_bairro = null;
        // Se um nome de bairro foi enviado, busca ou cria o registro na tabela bairro
        if ($bairro_nome !== '') {
            // Procura bairro existente na mesma cidade ignorando maiúsculas/minúsculas
            $stmt_b = mysqli_prepare($conexao, "SELECT id_bairro FROM bairro WHERE id_cidade = ? AND LOWER(nome) = LOWER(?) LIMIT 1");
            // Vincula cidade (int) e nome do bairro (string)
            mysqli_stmt_bind_param($stmt_b, "is", $id_cidade, $bairro_nome);
            // Executa a busca de bairro
            mysqli_stmt_execute($stmt_b);
            // Obtém o resultado da consulta
            $res_b = mysqli_stmt_get_result($stmt_b);
            // Se o bairro já existir, reaproveita seu ID
            if ($row_b = mysqli_fetch_assoc($res_b)) {
                $id_bairro = intval($row_b['id_bairro']);
            // Caso não exista, cadastra o novo bairro vinculado à cidade
            } else {
                // Prepara o INSERT do novo bairro
                $stmt_in_b = mysqli_prepare($conexao, "INSERT INTO bairro (nome, id_cidade) VALUES (?, ?)");
                // Vincula nome e id_cidade
                mysqli_stmt_bind_param($stmt_in_b, "si", $bairro_nome, $id_cidade);
                // Executa o INSERT e recupera o ID recém-gerado
                if (mysqli_stmt_execute($stmt_in_b)) {
                    $id_bairro = mysqli_insert_id($conexao);
                }
            }
        }

        // Caso seja um novo cadastro de instituição
        if ($acao === 'cadastrar') {
            // Prepara a inserção completa da instituição no banco de dados
            $stmt = mysqli_prepare($conexao, "INSERT INTO instituicao (nome, tipo, descricao, telefone, email, endereco, bairro, id_bairro, cep, horario_funcionamento, lat, lng, ativo, verificado, id_cidade, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            // Obtém o ID do usuário logado que está realizando o cadastro
            $id_u = $_SESSION['id_usuario'];
            // Vincula os 16 parâmetros com seus respectivos tipos (s=string, i=int, d=double)
            mysqli_stmt_bind_param($stmt, "sssssssisddiiiii", $nome, $tipo, $descricao, $telefone, $email, $endereco, $bairro_nome, $id_bairro, $cep, $horario, $lat, $lng, $ativo, $verificado, $id_cidade, $id_u);
            // Define o parâmetro de retorno para cadastrado
            $redir = 'cadastrado';
        // Caso seja atualização de uma instituição existente
        } elseif ($acao === 'editar' && $id_inst > 0) {
            // Prepara o UPDATE de todos os dados da instituição selecionada
            $stmt = mysqli_prepare($conexao, "UPDATE instituicao SET nome=?, tipo=?, descricao=?, telefone=?, email=?, endereco=?, bairro=?, id_bairro=?, cep=?, horario_funcionamento=?, lat=?, lng=?, ativo=?, verificado=?, id_cidade=? WHERE id_instituicao=?");
            // Vincula os 16 parâmetros respeitando a ordem dos marcadores '?'
            mysqli_stmt_bind_param($stmt, "sssssssisddiiiii", $nome, $tipo, $descricao, $telefone, $email, $endereco, $bairro_nome, $id_bairro, $cep, $horario, $lat, $lng, $ativo, $verificado, $id_cidade, $id_inst);
            // Define o parâmetro de retorno para atualizado
            $redir = 'atualizado';
        }

        // Executa a query preparada e redireciona em caso de sucesso
        if (isset($stmt) && mysqli_stmt_execute($stmt)) {
            // Redireciona para evitar duplicação de envio ao recarregar a página
            header("Location: instituicao.php?status=$redir");
            // Encerra o script
            exit;
        }
    }
    // Redireciona com mensagem de erro caso falte algum dado obrigatório
    header("Location: instituicao.php?status=erro_dados");
    // Encerra o script
    exit;
}

// Controla o estado do formulário lateral (cadastro ou edição)
$modo_edicao = false;
// Array padrão com os campos vazios para o formulário de cadastro
$inst_edit = [
    'id_instituicao' => '', 'nome' => '', 'tipo' => '', 'descricao' => '', 'telefone' => '', 
    'email' => '', 'endereco' => '', 'bairro' => '', 'id_bairro' => '', 'cep' => '', 'horario_funcionamento' => '', 'lat' => '', 'lng' => '', 
    'ativo' => 1, 'verificado' => 1, 'id_cidade' => ''
];

// Se ?acao=editar&id=... foi solicitado, carrega os dados da instituição do banco
if (($_GET['acao'] ?? '') === 'editar' && ($id_edit = intval($_GET['id'] ?? 0))) {
    // Prepara a consulta pelo ID da instituição
    $stmt = mysqli_prepare($conexao, "SELECT * FROM instituicao WHERE id_instituicao = ?");
    // Vincula o ID inteiro
    mysqli_stmt_bind_param($stmt, "i", $id_edit);
    // Executa a consulta
    mysqli_stmt_execute($stmt);
    // Se encontrar o registro, preenche o formulário e habilita o modo edição
    if ($res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        // Armazena os valores do banco em $inst_edit
        $inst_edit = $res;
        // Ativa o modo edição
        $modo_edicao = true;
    }
}

// Lê os filtros de busca textual e cidade enviados via GET
$busca = trim($_GET['busca'] ?? '');
$filtro_cidade = intval($_GET['cidade'] ?? 0);
// Inicializa os arrays de condições SQL dinâmicas e parâmetros
$where = [];
$params = [];
$types = "";

// Se houver texto na busca, filtra por nome, tipo ou endereço usando LIKE
if ($busca !== '') {
    // Adiciona condição agrupada com OR para buscar nos 3 campos
    $where[] = "(i.nome LIKE ? OR i.tipo LIKE ? OR i.endereco LIKE ?)";
    // Adiciona três tipos string ("sss")
    $types .= "sss";
    // Prepara o padrão de busca parcial com '%'
    $p = "%$busca%";
    // Adiciona o mesmo padrão para os 3 placeholders
    $params[] = $p;
    $params[] = $p;
    $params[] = $p;
}
// Se houver uma cidade selecionada no filtro, adiciona filtro por id_cidade
if ($filtro_cidade > 0) {
    // Adiciona condição de igualdade para a cidade
    $where[] = "i.id_cidade = ?";
    // Adiciona tipo inteiro ("i")
    $types .= "i";
    // Armazena o ID da cidade no array de parâmetros
    $params[] = $filtro_cidade;
}

// Monta a cláusula WHERE apenas se houver filtros ativos
$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";
// Monta a query principal unindo instituição, cidade e estado, da mais recente para a mais antiga
$sql = "SELECT i.*, c.nome AS nome_cidade, e.sigla 
        FROM instituicao i 
        INNER JOIN cidade c ON i.id_cidade = c.id_cidade 
        INNER JOIN estado e ON c.id_estado = e.id_estado 
        $where_clause ORDER BY i.id_instituicao DESC";
// Prepara a consulta dinâmica no MySQL
$stmt = mysqli_prepare($conexao, $sql);
// Caso existam parâmetros de filtro, vincula todos dinamicamente
if ($types) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
// Executa a listagem
mysqli_stmt_execute($stmt);
// Obtém o conjunto de resultados para exibir na tabela
$lista_inst = mysqli_stmt_get_result($stmt);

// Busca todas as cidades com a sigla do estado para popular os <select>
$cidades = mysqli_query($conexao, "SELECT c.id_cidade, c.nome, e.sigla FROM cidade c INNER JOIN estado e ON c.id_estado = e.id_estado ORDER BY c.nome ASC");
// Lista fixa de tipos padronizados de instituições da rede de proteção
$tipos_padrao = [
    'Delegacia Especializada de Atendimento à Mulher (DEAM)',
    'Centro de Referência de Atendimento à Mulher (CRAM)',
    'Casa Abrigo / Acolhimento Provisório',
    'CRAS / CREAS',
    'Defensoria Pública - NUDEM',
    'Vara de Violência Doméstica',
    'Hospital / Serviço de Saúde Especializado',
    'ONG e Apoio Comunitário'
];
?>
<!-- Declara o documento como HTML5 -->
<!DOCTYPE html>
<!-- Raiz do HTML em português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico da página -->
<head>
    <!-- Define codificação UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura responsividade em dispositivos móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título da guia do navegador -->
    <title>Gestão de Instituições — Rede Valente</title>
    <!-- Pré-conexão com Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conexão com domínio estático das fontes -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa a folha de estilos principal do sistema -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos locais para organizar o formulário e a tabela lado a lado -->
    <style>
        /* Grade com coluna fixa de 380px para o formulário e coluna expansível para a lista */
        .grid-crud-layout {
            display: grid; /* Ativa layout em grade */
            grid-template-columns: 380px 1fr; /* Define largura das duas colunas */
            gap: 28px; /* Espaço entre os dois cartões */
            align-items: start; /* Alinha pelo topo */
        }
        /* Regra responsiva para telas menores ou iguais a 1024px */
        @media (max-width: 1024px) {
            /* Empilha formulário e listagem em uma coluna */
            .grid-crud-layout { grid-template-columns: 1fr; }
        }
    </style>
</head>
<!-- Corpo da página administrativa -->
<body class="admin-body">

    <!-- Inclui o menu lateral de navegação -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Container principal ao lado da sidebar -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior -->
        <?php include "includes/topbar.php"; ?>

        <!-- Área principal do conteúdo -->
        <main class="admin-content-area">

            <!-- Se existir mensagem de feedback na URL, exibe o alerta -->
            <?php if ($msg_feedback): ?>
                <!-- Banner verde (sucesso) ou vermelho (erro) -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem protegido com htmlspecialchars -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão para fechar o alerta -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <?php endif; ?>

            <!-- Grade com formulário e tabela de instituições -->
            <div class="grid-crud-layout">

                <!-- FORMULÁRIO DE CADASTRO / EDIÇÃO -->
                <!-- Exibe o formulário apenas para administradores -->
                <?php if ($is_admin): ?>
                    <!-- Cartão do formulário -->
                    <div class="admin-panel-card">
                        <!-- Cabeçalho do cartão -->
                        <div class="admin-card-header">
                            <!-- Título e subtítulo dinâmicos -->
                            <div>
                                <!-- Exibe 'Editar Instituição' ou 'Cadastrar Instituição' -->
                                <h2 class="admin-card-title"><?= $modo_edicao ? 'Editar Instituição' : 'Cadastrar Instituição' ?></h2>
                                <!-- Subtítulo explicativo -->
                                <span style="font-size:0.75rem; color:var(--text-muted);"><?= $modo_edicao ? 'Modificando registro existente' : 'Novo ponto de apoio para o mapa' ?></span>
                            </div>
                            <!-- Exibe botão Cancelar apenas no modo de edição -->
                            <?php if ($modo_edicao): ?>
                                <!-- Volta para instituicao.php saindo do modo edição -->
                                <a href="instituicao.php" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px;">Cancelar</a>
                            <?php endif; ?>
                        </div>

                        <!-- Espaçamento interno do formulário -->
                        <div style="padding:24px;">
                            <!-- Formulário enviado via POST para instituicao.php -->
                            <form method="POST" action="instituicao.php">
                                <!-- Campo oculto informando se é cadastro ou edição -->
                                <input type="hidden" name="acao" value="<?= $modo_edicao ? 'editar' : 'cadastrar' ?>">
                                <!-- Envia o ID da instituição apenas quando estiver editando -->
                                <?php if ($modo_edicao): ?>
                                    <!-- ID oculto do registro editado -->
                                    <input type="hidden" name="id_instituicao" value="<?= htmlspecialchars($inst_edit['id_instituicao']) ?>">
                                <?php endif; ?>

                                <!-- Campo obrigatório Nome da Instituição -->
                                <div class="form-field">
                                    <!-- Rótulo do campo nome -->
                                    <label class="form-label">Nome da Instituição *</label>
                                    <!-- Input obrigatório com valor atual em caso de edição -->
                                    <input type="text" name="nome" class="form-input" required placeholder="Ex: 1ª DEAM Centro, CRAS..." value="<?= htmlspecialchars($inst_edit['nome']) ?>">
                                </div>

                                <!-- Campo obrigatório Tipo de Serviço -->
                                <div class="form-field">
                                    <!-- Rótulo do tipo -->
                                    <label class="form-label">Tipo de Serviço *</label>
                                    <!-- Select obrigatório preenchido a partir de $tipos_padrao -->
                                    <select name="tipo" class="form-select" required>
                                        <!-- Opção inicial vazia -->
                                        <option value="">Selecione o tipo...</option>
                                        <!-- Percorre todos os tipos padrão disponíveis -->
                                        <?php foreach ($tipos_padrao as $t): ?>
                                            <!-- Opção selecionada automaticamente se igual ao tipo salvo -->
                                            <option value="<?= htmlspecialchars($t) ?>" <?= ($inst_edit['tipo'] === $t) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($t) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Campo obrigatório Município e Estado -->
                                <div class="form-field">
                                    <!-- Rótulo da cidade -->
                                    <label class="form-label">Município e Estado *</label>
                                    <!-- Select obrigatório com as cidades pré-cadastradas -->
                                    <select name="id_cidade" class="form-select" required>
                                        <!-- Opção vazia padrão -->
                                        <option value="">Selecione a cidade...</option>
                                        <!-- Reinicia o ponteiro da consulta de cidades e gera as opções -->
                                        <?php mysqli_data_seek($cidades, 0); while ($c = mysqli_fetch_assoc($cidades)): ?>
                                            <!-- Opção com ID da cidade e marcação 'selected' na edição -->
                                            <option value="<?= $c['id_cidade'] ?>" <?= ($inst_edit['id_cidade'] == $c['id_cidade']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['nome']) ?> (<?= htmlspecialchars($c['sigla']) ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>

                                <!-- Campo de Endereço Completo -->
                                <div class="form-field">
                                    <!-- Rótulo do endereço -->
                                    <label class="form-label">Endereço Completo</label>
                                    <!-- Input de texto para rua, número e bairro -->
                                    <input type="text" name="endereco" class="form-input" placeholder="Rua, número, bairro..." value="<?= htmlspecialchars($inst_edit['endereco']) ?>">
                                </div>

                                <!-- Grade de 2 colunas para Telefone e CEP -->
                                <div class="form-grid-2col" style="margin-bottom:0;">
                                    <!-- Campo Telefone -->
                                    <div class="form-field">
                                        <!-- Rótulo do telefone -->
                                        <label class="form-label">Telefone</label>
                                        <!-- Input tipo tel para telefone de contato -->
                                        <input type="tel" name="telefone" class="form-input" placeholder="(00) 0000-0000" value="<?= htmlspecialchars($inst_edit['telefone']) ?>">
                                    </div>
                                    <!-- Campo CEP -->
                                    <div class="form-field">
                                        <!-- Rótulo do CEP -->
                                        <label class="form-label">CEP</label>
                                        <!-- Input de texto para o CEP -->
                                        <input type="text" name="cep" class="form-input" placeholder="00000-000" value="<?= htmlspecialchars($inst_edit['cep']) ?>">
                                    </div>
                                </div>

                                <!-- Campo E-mail de Contato -->
                                <div class="form-field">
                                    <!-- Rótulo do e-mail -->
                                    <label class="form-label">E-mail de Contato</label>
                                    <!-- Input tipo email -->
                                    <input type="email" name="email" class="form-input" placeholder="contato@instituicao.gov.br" value="<?= htmlspecialchars($inst_edit['email']) ?>">
                                </div>

                                <!-- Campo Horário de Funcionamento -->
                                <div class="form-field">
                                    <!-- Rótulo do horário -->
                                    <label class="form-label">Horário de Funcionamento</label>
                                    <!-- Input de texto para turno ou plantão -->
                                    <input type="text" name="horario_funcionamento" class="form-input" placeholder="Ex: Plantão 24h ou Seg-Sex 08h-18h" value="<?= htmlspecialchars($inst_edit['horario_funcionamento']) ?>">
                                </div>

                                <!-- Grade de 2 colunas para coordenadas GPS usadas no mapa -->
                                <div class="form-grid-2col" style="margin-bottom:0;">
                                    <!-- Campo Latitude -->
                                    <div class="form-field">
                                        <!-- Rótulo da latitude -->
                                        <label class="form-label">Latitude (GPS)</label>
                                        <!-- Input numérico aceitando decimais livres (step="any") -->
                                        <input type="number" step="any" name="lat" class="form-input" placeholder="-23.5505" value="<?= htmlspecialchars($inst_edit['lat']) ?>">
                                    </div>
                                    <!-- Campo Longitude -->
                                    <div class="form-field">
                                        <!-- Rótulo da longitude -->
                                        <label class="form-label">Longitude (GPS)</label>
                                        <!-- Input numérico aceitando decimais livres (step="any") -->
                                        <input type="number" step="any" name="lng" class="form-input" placeholder="-46.6333" value="<?= htmlspecialchars($inst_edit['lng']) ?>">
                                    </div>
                                </div>

                                <!-- Campo de Descrição e observações -->
                                <div class="form-field">
                                    <!-- Rótulo da descrição -->
                                    <label class="form-label">Descrição / Observações de Atendimento</label>
                                    <!-- Textarea para detalhes do atendimento -->
                                    <textarea name="descricao" class="form-input" rows="3" placeholder="Informações úteis sobre acolhimento e suporte..."><?= htmlspecialchars($inst_edit['descricao']) ?></textarea>
                                </div>

                                <!-- Checkboxes de status Ativa e Verificada -->
                                <div style="display:flex; gap:16px; margin:16px 0;">
                                    <!-- Checkbox Instituição Ativa -->
                                    <label class="checkbox-wrapper" style="margin:0;">
                                        <!-- Marcado se ativo == 1 -->
                                        <input type="checkbox" name="ativo" value="1" <?= ($inst_edit['ativo'] == 1) ? 'checked' : '' ?>>
                                        <!-- Texto do checkbox -->
                                        <span style="font-weight:600; color:var(--text-primary);">Instituição Ativa</span>
                                    </label>
                                    <!-- Checkbox Verificada -->
                                    <label class="checkbox-wrapper" style="margin:0;">
                                        <!-- Marcado se verificado == 1 -->
                                        <input type="checkbox" name="verificado" value="1" <?= ($inst_edit['verificado'] == 1) ? 'checked' : '' ?>>
                                        <!-- Texto do checkbox -->
                                        <span style="font-weight:600; color:var(--text-primary);">Verificada</span>
                                    </label>
                                </div>

                                <!-- Botão de envio do formulário -->
                                <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:12px;">
                                    <?= $modo_edicao ? 'Salvar Alterações' : 'Cadastrar e Publicar' ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <!-- Fim da verificação de permissão de administrador -->
                <?php endif; ?>

                <!-- LISTA DE INSTITUIÇÕES -->
                <!-- Cartão da listagem e barra de pesquisa -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho empilhando título e filtros -->
                    <div class="admin-card-header" style="flex-direction:column; align-items:stretch; gap:12px;">
                        <!-- Linha superior com título e contagem -->
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <!-- Bloco de título -->
                            <div>
                                <!-- Título exibindo total de instituições filtradas -->
                                <h2 class="admin-card-title">Instituições Cadastradas (<?= mysqli_num_rows($lista_inst) ?>)</h2>
                                <!-- Subtítulo informativo -->
                                <span style="font-size:0.75rem; color:var(--text-muted);">Rede de apoio exibida no mapa interativo</span>
                            </div>
                        </div>

                        <!-- BARRA DE FILTRO -->
                        <!-- Formulário GET para filtrar instituições por texto e cidade -->
                        <form method="GET" action="instituicao.php" style="display:flex; gap:10px; flex-wrap:wrap;">
                            <!-- Campo de busca por nome, tipo ou endereço -->
                            <input type="text" name="busca" class="form-input" style="flex:1; min-width:200px; padding:8px 12px; font-size:0.85rem;" placeholder="Buscar por nome, tipo ou endereço..." value="<?= htmlspecialchars($busca) ?>">
                            <!-- Select de filtro por cidade -->
                            <select name="cidade" class="form-select" style="width:auto; padding:8px 12px; font-size:0.85rem;">
                                <!-- Opção padrão para listar todas as cidades -->
                                <option value="">Todas as cidades</option>
                                <!-- Reinicia o ponteiro da consulta de cidades e cria cada opção -->
                                <?php mysqli_data_seek($cidades, 0); while ($c = mysqli_fetch_assoc($cidades)): ?>
                                    <!-- Opção marcada se corresponder ao filtro selecionado -->
                                    <option value="<?= $c['id_cidade'] ?>" <?= ($filtro_cidade == $c['id_cidade']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['nome']) ?> (<?= htmlspecialchars($c['sigla']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <!-- Botão para aplicar os filtros -->
                            <button type="submit" class="btn-pill-cream" style="padding:8px 16px; font-size:0.85rem;">Filtrar</button>
                            <!-- Exibe botão Limpar apenas se houver filtro ativo -->
                            <?php if ($busca || $filtro_cidade): ?>
                                <!-- Link que remove todos os parâmetros de filtro da URL -->
                                <a href="instituicao.php" class="btn-pill-cream" style="padding:8px 16px; font-size:0.85rem;">Limpar</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <!-- Wrapper para rolagem horizontal em telas estreitas -->
                    <div class="table-responsive">
                        <!-- Tabela de instituições -->
                        <table class="admin-table">
                            <!-- Cabeçalho da tabela -->
                            <thead>
                                <!-- Linha com os títulos das colunas -->
                                <tr>
                                    <!-- Nome e endereço -->
                                    <th>Instituição</th>
                                    <!-- Categoria/tipo de serviço -->
                                    <th>Tipo</th>
                                    <!-- Cidade e UF -->
                                    <th>Município</th>
                                    <!-- Telefone de contato -->
                                    <th>Contato</th>
                                    <!-- Situação (Verificada, Ativa ou Inativa) -->
                                    <th>Status</th>
                                    <!-- Botões administrativos -->
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Verifica se há instituições retornadas pela busca -->
                                <?php if (mysqli_num_rows($lista_inst) > 0): ?>
                                    <!-- Percorre cada instituição encontrada -->
                                    <?php while ($inst = mysqli_fetch_assoc($lista_inst)): ?>
                                        <!-- Linha da instituição -->
                                        <tr>
                                            <!-- Nome e endereço -->
                                            <td>
                                                <!-- Nome em destaque -->
                                                <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($inst['nome']) ?></strong>
                                                <!-- Endereço em fonte menor -->
                                                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">
                                                    <?= htmlspecialchars($inst['endereco'] ?? 'Endereço não informado') ?>
                                                </div>
                                            </td>
                                            <!-- Tipo de atendimento -->
                                            <td>
                                                <!-- Texto do tipo em maiúsculas na cor vinho -->
                                                <span style="font-size:0.75rem; font-weight:700; color:var(--wine-primary); text-transform:uppercase;">
                                                    <?= htmlspecialchars($inst['tipo']) ?>
                                                </span>
                                            </td>
                                            <!-- Município e sigla da UF -->
                                            <td>
                                                <?= htmlspecialchars($inst['nome_cidade']) ?>/<?= htmlspecialchars($inst['sigla']) ?>
                                            </td>
                                            <!-- Telefone clicável ou traço se não informado -->
                                            <td>
                                                <!-- Mostra link tel: quando existir telefone cadastrado -->
                                                <?php if ($inst['telefone']): ?>
                                                    <!-- Link de ligação direta -->
                                                    <a href="tel:<?= htmlspecialchars($inst['telefone']) ?>" style="color:var(--bg-green-dark); font-weight:600; font-size:0.82rem;"><?= htmlspecialchars($inst['telefone']) ?></a>
                                                <!-- Caso não haja telefone -->
                                                <?php else: ?>
                                                    <!-- Traço neutro indicando ausência de telefone -->
                                                    <span style="color:var(--text-muted); font-size:0.8rem;">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <!-- Selo visual de status -->
                                            <td>
                                                <!-- Ativa e verificada -->
                                                <?php if ($inst['ativo'] == 1 && $inst['verificado'] == 1): ?>
                                                    <span class="badge-status badge-active">Verificada</span>
                                                <!-- Apenas ativa (sem verificação) -->
                                                <?php elseif ($inst['ativo'] == 1): ?>
                                                    <span class="badge-status badge-pending">Ativa</span>
                                                <!-- Inativa -->
                                                <?php else: ?>
                                                    <span class="badge-status badge-inactive">Inativa</span>
                                                <?php endif; ?>
                                            </td>
                                            <!-- Botões de ação (somente para administradores) -->
                                            <td style="text-align:right;">
                                                <!-- Container flexível dos botões -->
                                                <div style="display:inline-flex; gap:6px;">
                                                    <!-- Exibe botões de editar, verificar e excluir apenas para admin -->
                                                    <?php if ($is_admin): ?>
                                                        <!-- Link para editar esta instituição -->
                                                        <a href="instituicao.php?acao=editar&id=<?= $inst['id_instituicao'] ?>" class="act-btn act-btn-edit">Editar</a>
                                                        <!-- Link GET que alterna o campo 'verificado' entre 0 e 1 -->
                                                        <a href="instituicao.php?acao=toggle&campo=verificado&valor=<?= $inst['verificado'] == 1 ? '0' : '1' ?>&id=<?= $inst['id_instituicao'] ?>" class="act-btn <?= $inst['verificado'] == 1 ? 'act-btn-del' : 'act-btn-approve' ?>">
                                                            <?= $inst['verificado'] == 1 ? 'Desmarcar' : 'Verificar' ?>
                                                        </a>
                                                        <!-- Link de exclusão com caixa de confirmação -->
                                                        <a href="instituicao.php?acao=excluir&id=<?= $inst['id_instituicao'] ?>" onclick="return confirm('Deseja realmente remover esta instituição da base de dados?')" class="act-btn act-btn-del">Excluir</a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <!-- Fim do loop while das instituições -->
                                    <?php endwhile; ?>
                                <!-- Caso nenhuma instituição seja encontrada -->
                                <?php else: ?>
                                    <!-- Linha de aviso de tabela vazia -->
                                    <tr>
                                        <!-- Célula cobrindo todas as 6 colunas -->
                                        <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">
                                            Nenhuma instituição encontrada para os filtros selecionados.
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
