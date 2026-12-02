<?php
// Inicia ou retoma a sessão do usuário autenticado
session_start();
// Importa a conexão com o banco de dados MySQL ($conexao)
require_once "conecta.php";
// Configura a codificação da conexão para UTF-8 completo
mysqli_set_charset($conexao, "utf8mb4");

// Somente admin pode gerenciar cidades; bloqueia outros perfis ou usuários deslogados
if (!isset($_SESSION["id_usuario"]) || !isset($_SESSION["tipo"]) || $_SESSION["tipo"] !== "admin") {
    // Redireciona para a página de login
    header("Location: login.php");
    // Interrompe a execução da página
    exit;
}

// Define o título da página exibido no cabeçalho superior
$titulo_pagina = "Municípios e Estados";
// Define o subtítulo exibido no cabeçalho superior
$subtitulo_pagina = "COBERTURA GEOGRÁFICA NACIONAL";

// Lista de mensagens de feedback mapeadas pelo parâmetro ?status= da URL
$msgs = [
    'cadastrado'   => ['tipo' => 'sucesso', 'texto' => 'Cidade cadastrada com sucesso!'],
    'atualizado'   => ['tipo' => 'sucesso', 'texto' => 'Cidade atualizada com sucesso!'],
    'excluido'     => ['tipo' => 'sucesso', 'texto' => 'Cidade excluída da base.'],
    'erro_vinculo' => ['tipo' => 'erro',    'texto' => 'Não é possível excluir esta cidade porque há instituições ou profissionais vinculados a ela.'],
    'erro_dados'   => ['tipo' => 'erro',    'texto' => 'Preencha o nome da cidade e selecione o estado.']
];
// Busca a mensagem correspondente ao parâmetro 'status' da URL, ou null se não houver
$msg_feedback = $msgs[$_GET['status'] ?? ''] ?? null;

// Processa o formulário de cadastro ou edição quando enviado via POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Lê a ação do formulário ('cadastrar' ou 'editar')
    $acao      = $_POST['acao'] ?? '';
    // Remove espaços extras nas pontas do nome da cidade
    $nome      = trim($_POST['nome'] ?? '');
    // Converte o ID do estado selecionado para número inteiro
    $id_estado = intval($_POST['id_estado'] ?? 0);
    // Converte o ID da cidade para inteiro (usado na edição)
    $id_cidade = intval($_POST['id_cidade'] ?? 0);

    // Valida se o nome foi preenchido e se um estado válido foi selecionado
    if ($nome && $id_estado > 0) {
        // Caso seja um novo cadastro
        if ($acao === 'cadastrar') {
            // Prepara o INSERT seguro usando placeholders '?'
            $stmt = mysqli_prepare($conexao, "INSERT INTO cidade (nome, id_estado) VALUES (?, ?)");
            // Vincula o nome (string "s") e o ID do estado (inteiro "i")
            mysqli_stmt_bind_param($stmt, "si", $nome, $id_estado);
            // Define o parâmetro de redirecionamento de sucesso
            $redir = 'cadastrado';
        // Caso seja atualização de uma cidade existente com ID válido
        } elseif ($acao === 'editar' && $id_cidade > 0) {
            // Prepara o UPDATE seguro na tabela cidade
            $stmt = mysqli_prepare($conexao, "UPDATE cidade SET nome = ?, id_estado = ? WHERE id_cidade = ?");
            // Vincula nome (string), estado (int) e id da cidade (int) ("sii")
            mysqli_stmt_bind_param($stmt, "sii", $nome, $id_estado, $id_cidade);
            // Define o parâmetro de redirecionamento de atualização
            $redir = 'atualizado';
        }

        // Executa a query preparada e redireciona com status de sucesso se funcionar
        if (isset($stmt) && mysqli_stmt_execute($stmt)) {
            // Redireciona evitando reenvio de formulário ao atualizar a página (padrão PRG)
            header("Location: cidade.php?status=$redir");
            // Encerra o script
            exit;
        }
    }
    // Se faltarem dados ou ocorrer falha, redireciona com mensagem de erro
    header("Location: cidade.php?status=erro_dados");
    // Encerra o script
    exit;
}

// Processa a exclusão quando solicitada via GET (?acao=excluir&id=...)
if (($_GET['acao'] ?? '') === 'excluir' && ($id_del = intval($_GET['id'] ?? 0))) {
    // Soma quantas instituições e profissionais dependem desta cidade antes de excluir
    $vinculos = mysqli_fetch_row(mysqli_query($conexao, "SELECT (SELECT COUNT(*) FROM instituicao WHERE id_cidade = $id_del) + (SELECT COUNT(*) FROM profissional WHERE id_cidade = $id_del)"))[0] ?? 0;
    // Se existir algum vínculo ativo, bloqueia a exclusão para manter integridade referencial
    if ($vinculos > 0) {
        // Redireciona informando que há vínculos impedindo a exclusão
        header("Location: cidade.php?status=erro_vinculo");
        // Encerra o script
        exit;
    }
    // Prepara a exclusão segura da cidade
    $stmt = mysqli_prepare($conexao, "DELETE FROM cidade WHERE id_cidade = ?");
    // Vincula o ID inteiro da cidade a ser removida
    mysqli_stmt_bind_param($stmt, "i", $id_del);
    // Executa o DELETE no banco de dados
    mysqli_stmt_execute($stmt);
    // Redireciona confirmando a exclusão
    header("Location: cidade.php?status=excluido");
    // Encerra o script
    exit;
}

// Inicializa o modo edição como falso e os campos vazios para o formulário
$modo_edicao = false;
// Vetor padrão com valores vazios para preencher o formulário no modo cadastro
$cidade_edit = ['id_cidade' => '', 'nome' => '', 'id_estado' => ''];
// Verifica se foi solicitada edição via GET (?acao=editar&id=...)
if (($_GET['acao'] ?? '') === 'editar' && ($id_edit = intval($_GET['id'] ?? 0))) {
    // Prepara a busca dos dados da cidade selecionada
    $stmt = mysqli_prepare($conexao, "SELECT id_cidade, nome, id_estado FROM cidade WHERE id_cidade = ?");
    // Vincula o ID inteiro da cidade
    mysqli_stmt_bind_param($stmt, "i", $id_edit);
    // Executa a consulta
    mysqli_stmt_execute($stmt);
    // Se encontrar o registro, preenche o formulário e ativa o modo de edição
    if ($res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        // Substitui o vetor vazio pelos dados reais vindos do banco
        $cidade_edit = $res;
        // Ativa o indicador de edição para ajustar títulos e botões do formulário
        $modo_edicao = true;
    }
}

// Lê o termo de busca textual enviado via GET
$busca = trim($_GET['busca'] ?? '');
// Lê o filtro de estado selecionado via GET como inteiro
$filtro_estado = intval($_GET['estado'] ?? 0);
// Array para armazenar as condições da cláusula WHERE dinamicamente
$where = [];
// Array para guardar os valores vinculados aos placeholders '?'
$params = [];
// String acumuladora dos tipos dos parâmetros ("s", "i", etc.)
$types = "";

// Se houver texto na busca, adiciona filtro LIKE pelo nome da cidade
if ($busca !== '') {
    // Adiciona condição SQL para busca parcial
    $where[] = "c.nome LIKE ?";
    // Adiciona o tipo string ("s")
    $types .= "s";
    // Envolve o termo com '%' para buscar em qualquer parte do nome
    $p = "%$busca%";
    // Armazena o parâmetro no array
    $params[] = $p;
}
// Se houver estado selecionado, adiciona filtro por id_estado
if ($filtro_estado > 0) {
    // Adiciona condição de igualdade para o estado
    $where[] = "c.id_estado = ?";
    // Adiciona o tipo inteiro ("i")
    $types .= "i";
    // Armazena o ID do estado no array de parâmetros
    $params[] = $filtro_estado;
}

// Junta todas as condições com 'AND' caso exista pelo menos um filtro ativo
$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";
// Monta a consulta de cidades com nome do estado, sigla e contagem de instituições/profissionais
$sql = "SELECT c.id_cidade, c.nome AS nome_cidade, e.nome AS nome_estado, e.sigla,
        (SELECT COUNT(*) FROM instituicao WHERE id_cidade = c.id_cidade) AS total_inst,
        (SELECT COUNT(*) FROM profissional WHERE id_cidade = c.id_cidade) AS total_prof
        FROM cidade c 
        INNER JOIN estado e ON c.id_estado = e.id_estado 
        $where_clause ORDER BY e.sigla ASC, c.nome ASC";
// Prepara a consulta dinâmica no MySQL
$stmt = mysqli_prepare($conexao, $sql);
// Caso existam filtros ativos, vincula dinamicamente todos os parâmetros preparados
if ($types) {
    // Usa o operador spread (...) para passar os itens do array como argumentos
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
// Executa a consulta de listagem
mysqli_stmt_execute($stmt);
// Obtém o resultado da consulta preparada
$resultado_cidades = mysqli_stmt_get_result($stmt);
// Conta quantas cidades foram encontradas com os filtros atuais
$total_cidades = mysqli_num_rows($resultado_cidades);

// Busca todos os estados ordenados alfabeticamente para popular os campos <select>
$estados_lista = mysqli_query($conexao, "SELECT id_estado, nome, sigla FROM estado ORDER BY nome ASC");
?>
<!-- Declaração do tipo de documento HTML5 -->
<!DOCTYPE html>
<!-- Tag raiz do HTML em português brasileiro -->
<html lang="pt-BR">
<!-- Cabeçalho da página -->
<head>
    <!-- Define codificação UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura escala inicial para dispositivos móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título da aba do navegador -->
    <title>Gestão de Cidades e Estados — Rede Valente</title>
    <!-- Pré-conexão com Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conexão com domínio estático das fontes -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa o arquivo CSS principal do projeto -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos locais exclusivos para o layout de duas colunas desta página -->
    <style>
        /* Grade com formulário fixo de 360px à esquerda e tabela expansível à direita */
        .grid-crud-layout {
            display: grid; /* Ativa CSS Grid */
            grid-template-columns: 360px 1fr; /* Primeira coluna fixa e segunda flexível */
            gap: 28px; /* Espaçamento entre o formulário e a tabela */
            align-items: start; /* Alinha ambos os cartões pelo topo */
        }
        /* Regra responsiva para telas menores ou iguais a 1024px */
        @media (max-width: 1024px) {
            /* Empilha o formulário acima da listagem em uma única coluna */
            .grid-crud-layout { grid-template-columns: 1fr; }
        }
    </style>
<!-- Fecha a seção head -->
</head>
<!-- Corpo da página com estilo administrativo -->
<body class="admin-body">

    <!-- Inclui o menu lateral de navegação -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Container principal da área administrativa -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior -->
        <?php include "includes/topbar.php"; ?>

        <!-- Conteúdo principal da tela -->
        <main class="admin-content-area">

            <!-- Se houver mensagem de retorno, exibe o alerta colorido no topo -->
            <?php if ($msg_feedback): ?>
                <!-- Caixa de alerta verde (sucesso) ou vermelha (erro) -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem escapado contra XSS -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão para fechar e remover o alerta da tela -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <!-- Fim da verificação de alerta -->
            <?php endif; ?>

            <!-- Grade que divide formulário à esquerda e tabela à direita -->
            <div class="grid-crud-layout">

                <!-- FORMULÁRIO -->
                <!-- Cartão do formulário de cadastro/edição de município -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão do formulário -->
                    <div class="admin-card-header">
                        <!-- Título e subtítulo dinâmicos conforme modo edição ou cadastro -->
                        <div>
                            <!-- Mostra 'Editar Município' ou 'Cadastrar Município' -->
                            <h2 class="admin-card-title"><?= $modo_edicao ? 'Editar Município' : 'Cadastrar Município' ?></h2>
                            <!-- Subtítulo explicativo -->
                            <span style="font-size:0.75rem; color:var(--text-muted);"><?= $modo_edicao ? 'Atualizar nome ou estado' : 'Adicionar cidade para seleção nos cadastros' ?></span>
                        </div>
                        <!-- Exibe botão Cancelar apenas quando está editando um registro -->
                        <?php if ($modo_edicao): ?>
                            <!-- Volta para cidade.php limpando o modo de edição -->
                            <a href="cidade.php" class="btn-pill-cream" style="font-size:0.75rem; padding:4px 10px;">Cancelar</a>
                        <?php endif; ?>
                    </div>

                    <!-- Área interna com espaçamento ao redor do formulário -->
                    <div style="padding:24px;">
                        <!-- Formulário que envia os dados via POST para cidade.php -->
                        <form method="POST" action="cidade.php">
                            <!-- Campo oculto definindo se o POST fará cadastro ou edição -->
                            <input type="hidden" name="acao" value="<?= $modo_edicao ? 'editar' : 'cadastrar' ?>">
                            <!-- No modo edição, envia também o ID da cidade que está sendo alterada -->
                            <?php if ($modo_edicao): ?>
                                <!-- ID oculto do município em edição -->
                                <input type="hidden" name="id_cidade" value="<?= htmlspecialchars($cidade_edit['id_cidade']) ?>">
                            <?php endif; ?>

                            <!-- Campo de seleção do Estado -->
                            <div class="form-field">
                                <!-- Rótulo do campo Estado -->
                                <label class="form-label">Estado Federativo *</label>
                                <!-- Lista suspensa obrigatória com todos os estados do banco -->
                                <select name="id_estado" class="form-select" required>
                                    <!-- Opção inicial vazia para obrigar a escolha -->
                                    <option value="">Selecione o estado...</option>
                                    <!-- Reposiciona o ponteiro da consulta de estados no início e percorre cada estado -->
                                    <?php mysqli_data_seek($estados_lista, 0); while ($e = mysqli_fetch_assoc($estados_lista)): ?>
                                        <!-- Opção do estado, marcada como 'selected' se corresponder ao registro editado -->
                                        <option value="<?= $e['id_estado'] ?>" <?= ($cidade_edit['id_estado'] == $e['id_estado']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($e['nome']) ?> (<?= htmlspecialchars($e['sigla']) ?>)
                                        </option>
                                    <!-- Fim do loop de estados -->
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <!-- Campo de texto para o nome do município -->
                            <div class="form-field">
                                <!-- Rótulo do campo nome -->
                                <label class="form-label">Nome do Município *</label>
                                <!-- Input obrigatório pré-preenchido em caso de edição -->
                                <input type="text" name="nome" class="form-input" required placeholder="Ex: Campinas, Niterói, Feira de Santana..." value="<?= htmlspecialchars($cidade_edit['nome']) ?>">
                            </div>

                            <!-- Caixa informativa explicando por que as cidades são pré-cadastradas -->
                            <div style="background-color:#fcf9f5; border:1px solid #ebd3cd; border-radius:10px; padding:12px; margin:16px 0; font-size:0.8rem; color:var(--text-muted); line-height:1.5;">
                                <strong>Regra do Sistema:</strong> Os municípios pré-cadastrados evitam que usuários e voluntários digitem nomes livremente com grafias divergentes.
                            </div>

                            <!-- Botão principal de envio do formulário -->
                            <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:12px;">
                                <?= $modo_edicao ? 'Salvar Município' : 'Adicionar Município' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- LISTAGEM -->
                <!-- Cartão da listagem e filtros de municípios -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão empilhando título e barra de filtros -->
                    <div class="admin-card-header" style="flex-direction:column; align-items:stretch; gap:12px;">
                        <!-- Linha superior com título e contagem total -->
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <!-- Bloco de título -->
                            <div>
                                <!-- Título com quantidade de municípios exibidos -->
                                <h2 class="admin-card-title">Municípios Cobertos (<?= $total_cidades ?>)</h2>
                                <!-- Subtítulo explicativo -->
                                <span style="font-size:0.75rem; color:var(--text-muted);">Cidades disponíveis para filtros e cadastros</span>
                            </div>
                        </div>

                        <!-- FILTROS -->
                        <!-- Formulário GET para filtrar a listagem por nome e/ou estado -->
                        <form method="GET" action="cidade.php" style="display:flex; gap:10px; flex-wrap:wrap;">
                            <!-- Campo de busca por nome da cidade -->
                            <input type="text" name="busca" class="form-input" style="flex:1; min-width:180px; padding:8px 12px; font-size:0.85rem;" placeholder="Buscar cidade..." value="<?= htmlspecialchars($busca) ?>">
                            <!-- Seletor de filtro por estado -->
                            <select name="estado" class="form-select" style="width:auto; padding:8px 12px; font-size:0.85rem;">
                                <!-- Opção para exibir todos os estados -->
                                <option value="">Todos os estados</option>
                                <!-- Reinicia o ponteiro da lista de estados e gera cada opção -->
                                <?php mysqli_data_seek($estados_lista, 0); while ($e = mysqli_fetch_assoc($estados_lista)): ?>
                                    <!-- Opção marcada como selecionada se corresponder ao filtro atual -->
                                    <option value="<?= $e['id_estado'] ?>" <?= ($filtro_estado == $e['id_estado']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($e['sigla']) ?> - <?= htmlspecialchars($e['nome']) ?>
                                    </option>
                                <!-- Fim do loop de estados no filtro -->
                                <?php endwhile; ?>
                            </select>
                            <!-- Botão para aplicar os filtros -->
                            <button type="submit" class="btn-pill-cream" style="padding:8px 16px; font-size:0.85rem;">Filtrar</button>
                            <!-- Exibe o botão 'Limpar' somente se algum filtro estiver preenchido -->
                            <?php if ($busca || $filtro_estado): ?>
                                <!-- Link que recarrega a página sem parâmetros GET -->
                                <a href="cidade.php" class="btn-pill-cream" style="padding:8px 16px; font-size:0.85rem;">Limpar</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <!-- Wrapper para rolagem horizontal em telas pequenas -->
                    <div class="table-responsive">
                        <!-- Tabela de municípios cadastrados -->
                        <table class="admin-table">
                            <!-- Cabeçalho da tabela -->
                            <thead>
                                <!-- Linha com os nomes das colunas -->
                                <tr>
                                    <!-- Nome do município -->
                                    <th>Município</th>
                                    <!-- Sigla da Unidade Federativa -->
                                    <th>UF</th>
                                    <!-- Quantidade de instituições ligadas à cidade -->
                                    <th>Instituições Vinculadas</th>
                                    <!-- Quantidade de profissionais ligados à cidade -->
                                    <th>Profissionais</th>
                                    <!-- Coluna de ações alinhada à direita -->
                                    <th style="text-align:right;">Ações</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Verifica se há cidades para listar -->
                                <?php if ($total_cidades > 0): ?>
                                    <!-- Percorre cada cidade encontrada -->
                                    <?php while ($cid = mysqli_fetch_assoc($resultado_cidades)): ?>
                                        <!-- Linha de um município -->
                                        <tr>
                                            <!-- Nome do município em destaque -->
                                            <td>
                                                <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($cid['nome_cidade']) ?></strong>
                                            </td>
                                            <!-- Sigla do estado em destaque na cor vinho -->
                                            <td>
                                                <span style="font-weight:700; color:var(--wine-primary);"><?= htmlspecialchars($cid['sigla']) ?></span>
                                            </td>
                                            <!-- Contagem de instituições vinculadas -->
                                            <td>
                                                <span style="font-size:0.85rem;"><?= $cid['total_inst'] ?> instituição(ões)</span>
                                            </td>
                                            <!-- Contagem de profissionais vinculados -->
                                            <td>
                                                <span style="font-size:0.85rem;"><?= $cid['total_prof'] ?> profissional(is)</span>
                                            </td>
                                            <!-- Botões Editar e Excluir -->
                                            <td style="text-align:right;">
                                                <!-- Container flexível dos botões -->
                                                <div style="display:inline-flex; gap:6px;">
                                                    <!-- Link para carregar esta cidade no formulário de edição -->
                                                    <a href="cidade.php?acao=editar&id=<?= $cid['id_cidade'] ?>" class="act-btn act-btn-edit">Editar</a>
                                                    <!-- Permite excluir apenas se não houver instituições nem profissionais vinculados -->
                                                    <?php if ($cid['total_inst'] == 0 && $cid['total_prof'] == 0): ?>
                                                        <!-- Link de exclusão com caixa de confirmação -->
                                                        <a href="cidade.php?acao=excluir&id=<?= $cid['id_cidade'] ?>" onclick="return confirm('Deseja excluir este município?')" class="act-btn act-btn-del">Excluir</a>
                                                    <!-- Caso possua vínculos ativos -->
                                                    <?php else: ?>
                                                        <!-- Exibe botão visualmente desabilitado informando o bloqueio -->
                                                        <span class="act-btn" style="background:#f0eae1; color:#888; cursor:not-allowed;" title="Possui vínculos ativos">Excluir</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <!-- Fim do loop de cidades -->
                                    <?php endwhile; ?>
                                <!-- Caso nenhuma cidade corresponda aos filtros -->
                                <?php else: ?>
                                    <!-- Linha de tabela vazia -->
                                    <tr>
                                        <!-- Mensagem centralizada ocupando todas as 5 colunas -->
                                        <td colspan="5" style="text-align:center; padding:32px; color:var(--text-muted);">
                                            Nenhum município encontrado com os filtros aplicados.
                                        </td>
                                    </tr>
                                <!-- Fim da condição de cidades encontradas -->
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </main>
    </div>

    <!-- Carrega o JavaScript principal do painel -->
    <script src="assets/js/main.js"></script>
</body>
</html>
