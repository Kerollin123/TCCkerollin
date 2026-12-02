<?php
// Inicia ou retoma a sessão do usuário para verificar se ele está logado
session_start();

// Verifica se o usuário está autenticado e se o perfil é exatamente 'admin'
if (!isset($_SESSION["id_usuario"]) || !isset($_SESSION["tipo"]) || $_SESSION["tipo"] !== "admin") {
    // Redireciona usuários não autorizados para a página de login
    header("Location: login.php");
    // Encerra a execução do script imediatamente após o redirecionamento
    exit;
}

// Importa o arquivo de conexão com o banco de dados MySQL ($conexao)
require_once "conecta.php";
// Define a codificação de caracteres da conexão para UTF-8 completo (suporta acentos e emojis)
mysqli_set_charset($conexao, "utf8mb4");

// Define o título principal exibido na barra superior (topbar)
$titulo_pagina = "Visão Geral do Sistema";
// Define o subtítulo institucional exibido na barra superior
$subtitulo_pagina = "PAINEL ADMINISTRATIVO";

// Verifica se o formulário enviou uma decisão administrativa sobre algum card via POST
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['acao_card'])) {
    // Captura a ação enviada ('aprovar' ou 'rejeitar')
    $acao_card = $_POST['acao_card'];
    // Converte o ID do card recebido para inteiro seguro (ou 0 se não existir)
    $id_card   = intval($_POST['id_informacao'] ?? 0);
    // Obtém o ID do administrador logado na sessão atual como inteiro
    $id_admin  = intval($_SESSION['id_usuario']);

    // Só executa alterações no banco se o ID do card for válido (maior que zero)
    if ($id_card > 0) {
        // Caso o administrador tenha clicado em aprovar o card
        if ($acao_card === 'aprovar') {
            // Prepara a consulta SQL para aprovar o card, registrar o aprovador e limpar eventual motivo anterior
            $stmt_ap = mysqli_prepare($conexao, "UPDATE informacao SET status = 'aprovado', id_aprovador = ?, motivo_rejeicao = NULL WHERE id_informacao = ?");
            // Vincula os dois parâmetros inteiros ("ii") à consulta preparada
            mysqli_stmt_bind_param($stmt_ap, "ii", $id_admin, $id_card);
            // Executa a atualização no banco de dados
            mysqli_stmt_execute($stmt_ap);
            // Redireciona de volta ao painel exibindo mensagem de sucesso na seção de cards pendentes
            header("Location: admin.php?msg=card_aprovado#cards-pendentes");
            // Interrompe o script para garantir o redirecionamento
            exit;
        // Caso o administrador tenha clicado em rejeitar o card
        } elseif ($acao_card === 'rejeitar') {
            // Limpa espaços extras do motivo de rejeição enviado pelo modal
            $motivo = trim($_POST['motivo_rejeicao'] ?? '');
            // Se o motivo vier vazio, define um texto padrão explicativo
            if (empty($motivo)) {
                $motivo = "Conteúdo não aprovado na revisão editorial.";
            }
            // Prepara a consulta SQL para marcar o card como rejeitado e salvar quem rejeitou e o motivo
            $stmt_rej = mysqli_prepare($conexao, "UPDATE informacao SET status = 'rejeitado', id_aprovador = ?, motivo_rejeicao = ? WHERE id_informacao = ?");
            // Vincula inteiro, string e inteiro ("isi") aos marcadores '?' da query
            mysqli_stmt_bind_param($stmt_rej, "isi", $id_admin, $motivo, $id_card);
            // Executa a atualização no banco de dados
            mysqli_stmt_execute($stmt_rej);
            // Redireciona com aviso de rejeição na âncora da tabela de pendentes
            header("Location: admin.php?msg=card_rejeitado#cards-pendentes");
            // Interrompe o script após o redirecionamento
            exit;
        }
    }
}

// Verifica se foi solicitada uma alteração rápida de status de inscrição de voluntário via GET
if (isset($_GET['acao_inscricao']) && isset($_GET['id'])) {
    // Converte o ID da inscrição para número inteiro
    $id_insc = intval($_GET['id']);
    // Garante que o status esteja dentro da lista permitida; caso contrário, usa 'pendente'
    $novo_status = in_array($_GET['acao_inscricao'], ['pendente', 'em_contato', 'aprovado', 'rejeitado']) ? $_GET['acao_inscricao'] : 'pendente';
    // Prepara a consulta SQL para atualizar o status da inscrição
    $stmt_up = mysqli_prepare($conexao, "UPDATE voluntario_inscricao SET status = ? WHERE id_inscricao = ?");
    // Vincula string e inteiro ("si") aos parâmetros da query
    mysqli_stmt_bind_param($stmt_up, "si", $novo_status, $id_insc);
    // Executa o comando no banco de dados
    mysqli_stmt_execute($stmt_up);
    // Redireciona para o painel com feedback de status atualizado
    header("Location: admin.php?msg=status_atualizado");
    // Encerra o script após o redirecionamento
    exit;
}

// Mapa de mensagens de retorno exibidas no topo do painel conforme o parâmetro ?msg= da URL
$msgs_admin = [
    'card_aprovado'     => ['tipo' => 'sucesso', 'texto' => 'Card de informação aprovado com sucesso! Já está visível no site público.'],
    'card_rejeitado'    => ['tipo' => 'alerta',  'texto' => 'Card rejeitado. O motivo informado foi registrado para a voluntária.'],
    'status_atualizado' => ['tipo' => 'sucesso', 'texto' => 'Status da inscrição de voluntária atualizado!']
];
// Seleciona a mensagem correspondente ao parâmetro 'msg' da URL ou null se não houver
$msg_feedback = $msgs_admin[$_GET['msg'] ?? ''] ?? null;

// Função auxiliar simples para executar consultas COUNT(*) e retornar o número encontrado (ou 0)
function contar_registros($conexao, $sql) {
    // Executa a consulta SQL recebida
    $resultado = mysqli_query($conexao, $sql);
    // Retorna a primeira coluna da primeira linha convertida ou 0 se falhar
    return $resultado ? (mysqli_fetch_row($resultado)[0] ?? 0) : 0;
}

// Conta o total de instituições ativas cadastradas na rede
$total_inst = contar_registros($conexao, "SELECT COUNT(*) FROM instituicao WHERE ativo = 1");
// Conta o total de municípios cadastrados
$total_cidades = contar_registros($conexao, "SELECT COUNT(*) FROM cidade");
// Conta o total de profissionais ativos e já aprovados pelo admin
$total_psi_aprovados = contar_registros($conexao, "SELECT COUNT(*) FROM profissional WHERE ativo = 1 AND aprovado = 1");
// Conta quantos profissionais ainda aguardam aprovação
$total_psi_pendentes = contar_registros($conexao, "SELECT COUNT(*) FROM profissional WHERE aprovado = 0");
// Conta o total geral de inscrições de voluntários recebidas
$total_inscricoes = contar_registros($conexao, "SELECT COUNT(*) FROM voluntario_inscricao");
// Conta quantas inscrições de voluntários estão pendentes
$total_inscricoes_pend = contar_registros($conexao, "SELECT COUNT(*) FROM voluntario_inscricao WHERE status = 'pendente'");
// Conta o total de cards informativos ativos e aprovados
$total_infos = contar_registros($conexao, "SELECT COUNT(*) FROM informacao WHERE ativo = 1 AND status = 'aprovado'");
// Conta quantos cards informativos aguardam revisão administrativa
$total_cards_pendentes = contar_registros($conexao, "SELECT COUNT(*) FROM informacao WHERE status = 'pendente'");

// Monta a query para buscar cards pendentes junto com nome e e-mail da autora
$sql_cards_pendentes = "SELECT i.*, u.nome AS autor_nome, u.email AS autor_email 
    FROM informacao i 
    LEFT JOIN usuario u ON i.id_autor = u.id_usuario 
    WHERE i.status = 'pendente' 
    ORDER BY i.data_criacao DESC";
// Executa a consulta dos cards pendentes
$res_cards_pendentes = mysqli_query($conexao, $sql_cards_pendentes);

// Monta a query para buscar as 6 últimas inscrições de voluntários com cidade e sigla do estado
$sql_inscricoes = "SELECT v.*, c.nome AS nome_cidade, e.sigla 
    FROM voluntario_inscricao v 
    LEFT JOIN cidade c ON v.id_cidade = c.id_cidade 
    LEFT JOIN estado e ON v.id_estado = e.id_estado 
    ORDER BY v.id_inscricao DESC LIMIT 6";
// Executa a consulta das últimas inscrições
$res_inscricoes = mysqli_query($conexao, $sql_inscricoes);

// Monta a query para listar até 5 profissionais pendentes com cidade e UF
$sql_prof_pendentes = "SELECT p.*, c.nome AS nome_cidade, e.sigla 
    FROM profissional p 
    LEFT JOIN cidade c ON p.id_cidade = c.id_cidade 
    LEFT JOIN estado e ON c.id_estado = e.id_estado 
    WHERE p.aprovado = 0 
    ORDER BY p.id_profissional DESC LIMIT 5";
// Executa a consulta dos profissionais pendentes
$res_prof_pendentes = mysqli_query($conexao, $sql_prof_pendentes);

// Mapa visual de classes CSS e rótulos para cada status de inscrição de voluntário
$badges_inscricao = [
    'aprovado'   => ['classe' => 'badge-active',   'texto' => 'Aprovado'],
    'em_contato' => ['classe' => 'badge-pending',  'texto' => 'Em Contato'],
    'rejeitado'  => ['classe' => 'badge-inactive', 'texto' => 'Rejeitado'],
    'pendente'   => ['classe' => 'badge-pending',  'texto' => 'Pendente']
];
?>
<!-- Declara que o documento segue o padrão HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz da página com idioma definido como português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico com metadados, fontes e folha de estilos -->
<head>
    <!-- Define a codificação de caracteres da página como UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura a responsividade para adaptar o layout em celulares e tablets -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Define o título exibido na aba do navegador -->
    <title>Painel Administrativo — Rede Valente</title>
    <!-- Pré-conecta ao servidor de fontes do Google para acelerar o carregamento -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conecta ao domínio de arquivos estáticos das fontes com CORS -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Carrega as fontes Playfair Display (títulos) e Plus Jakarta Sans (textos) -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Carrega o CSS principal com timestamp na URL para evitar cache desatualizado -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
<!-- Fecha a seção head -->
</head>
<!-- Corpo da página com classe de estilo específica do painel administrativo -->
<body class="admin-body">

    <!-- SIDEBAR DE NAVEGAÇÃO -->
    <!-- Inclui o menu lateral reutilizável do painel -->
    <?php include "includes/sidebar.php"; ?>

    <!-- ÁREA PRINCIPAL -->
    <!-- Contêiner principal que agrupa a barra superior e o conteúdo da página -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior com título da página e dados do usuário -->
        <?php include "includes/topbar.php"; ?>

        <!-- Área principal onde ficam os alertas, estatísticas e tabelas -->
        <main class="admin-content-area">

            <!-- Exibe a caixa de feedback caso exista alguma mensagem de sucesso ou alerta -->
            <?php if ($msg_feedback): ?>
                <!-- Banner colorido dinamicamente conforme o tipo de mensagem ('sucesso' ou 'alerta') -->
                <div style="background-color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fef3c7' ?>; color:<?= $msg_feedback['tipo'] === 'sucesso' ? '#155738' : '#92400e' ?>; border:1px solid <?= $msg_feedback['tipo'] === 'sucesso' ? '#a3e6cd' : '#fde68a' ?>; padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto da mensagem escapado com htmlspecialchars contra XSS -->
                    <span><?= htmlspecialchars($msg_feedback['texto']) ?></span>
                    <!-- Botão 'X' que remove o próprio alerta do DOM ao ser clicado -->
                    <button type="button" onclick="this.parentElement.remove()" style="background:none; border:none; cursor:pointer; font-size:1.2rem;">&times;</button>
                </div>
            <!-- Fim da verificação de mensagem de feedback -->
            <?php endif; ?>

            <!-- AVISO DE CARDS PENDENTES EM DESTAQUE (VISÍVEL AO ENTRAR) -->
            <!-- Mostra este banner em destaque apenas se houver cards aguardando revisão -->
            <?php if ($total_cards_pendentes > 0): ?>
                <!-- Caixa de destaque laranja chamando atenção para a fila de aprovação -->
                <div style="background-color:#fff7ed; border:2px solid #fdba74; color:#9a3412; padding:18px 24px; border-radius:14px; margin-bottom:24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; box-shadow:0 6px 18px rgba(234, 88, 12, 0.08);">
                    <!-- Bloco esquerdo com ícone e texto explicativo -->
                    <div style="display:flex; align-items:center; gap:16px;">
                        <!-- Ícone circular decorativo -->
                        <div style="width:48px; height:48px; border-radius:50%; background:#ffedd5; display:flex; align-items:center; justify-content:center; font-size:1.5rem; flex-shrink:0;">
                            📋
                        </div>
                        <!-- Bloco de texto do aviso -->
                        <div>
                            <!-- Título em negrito do aviso -->
                            <strong style="font-size:1.15rem; color:#9a3412; display:block;">Cards Aguardando Aprovação</strong>
                            <!-- Informa a quantidade exata de cards pendentes -->
                            <span style="font-size:0.92rem; color:#7c2d12;">
                                Existem <strong><?= $total_cards_pendentes ?> card(s)</strong> de informação aguardando sua conferência antes de serem exibidos no site público.
                            </span>
                        </div>
                    </div>
                    <!-- Link âncora que rola diretamente até a tabela de cards pendentes -->
                    <a href="#cards-pendentes" class="btn-pill-wine" style="font-size:0.85rem; padding:10px 20px; white-space:nowrap;">
                        Revisar Cards Abaixo &darr;
                    </a>
                </div>
            <!-- Fim do bloco condicional de cards pendentes -->
            <?php endif; ?>

            <!-- CARDS DE ESTATÍSTICAS -->
            <!-- Grade responsiva que exibe os 4 indicadores numéricos principais -->
            <div class="admin-stats-grid">
                <!-- Card 1: Total de inscrições de voluntários -->
                <div class="admin-stat-card">
                    <!-- Número total de inscrições -->
                    <span class="stat-card-val"><?= $total_inscricoes ?></span>
                    <!-- Descrição do card incluindo quantas estão pendentes -->
                    <span class="stat-card-title">Inscrições de Voluntários (<?= $total_inscricoes_pend ?> pendentes)</span>
                </div>
                <!-- Card 2: Total de instituições ativas -->
                <div class="admin-stat-card">
                    <!-- Número de instituições ativas -->
                    <span class="stat-card-val"><?= $total_inst ?></span>
                    <!-- Rótulo explicativo -->
                    <span class="stat-card-title">Instituições Ativas na Rede</span>
                </div>
                <!-- Card 3: Profissionais aprovados e em análise -->
                <div class="admin-stat-card">
                    <!-- Número de profissionais aprovados -->
                    <span class="stat-card-val"><?= $total_psi_aprovados ?></span>
                    <!-- Rótulo mostrando também os pendentes -->
                    <span class="stat-card-title">Profissionais Aprovados (<?= $total_psi_pendentes ?> em análise)</span>
                </div>
                <!-- Card 4: Municípios cadastrados -->
                <div class="admin-stat-card">
                    <!-- Número total de cidades -->
                    <span class="stat-card-val"><?= $total_cidades ?></span>
                    <!-- Rótulo explicativo -->
                    <span class="stat-card-title">Municípios Cobertos</span>
                </div>
            </div>

            <!-- ALERTAS SE HOUVER ITENS PENDENTES DE APROVAÇÃO -->
            <!-- Exibe um alerta amarelo caso existam profissionais aguardando aprovação -->
            <?php if ($total_psi_pendentes > 0): ?>
                <!-- Caixa de alerta com botão de atalho para analisar perfis -->
                <div style="background-color:#fef3c7; border:1px solid #fde68a; color:#92400e; padding:16px 20px; border-radius:14px; margin-bottom:24px; display:flex; justify-content:space-between; align-items:center;">
                    <!-- Texto informando a quantidade de perfis pendentes -->
                    <div>
                        <strong>Atenção:</strong> Existem <strong><?= $total_psi_pendentes ?></strong> perfil(is) profissional(is) aguardando conferência antes de serem exibidos publicamente.
                    </div>
                    <!-- Link direto para a página de gerenciamento de profissionais -->
                    <a href="profissional.php" class="btn-pill-cream" style="font-size:0.8rem; padding:6px 16px; background:#fff;">Analisar Perfis &rarr;</a>
                </div>
            <!-- Fim da verificação de profissionais pendentes -->
            <?php endif; ?>

            <!-- SEÇÃO DE CARDS DE INFORMAÇÃO PENDENTES DE APROVAÇÃO -->
            <!-- Painel com a tabela de conteúdos submetidos aguardando moderação -->
            <div class="admin-panel-card" id="cards-pendentes" style="margin-bottom:28px;">
                <!-- Cabeçalho do painel com título e botão para gerenciar todos os cards -->
                <div class="admin-card-header">
                    <!-- Bloco de título e subtítulo -->
                    <div>
                        <!-- Título exibindo o total de cards pendentes -->
                        <h2 class="admin-card-title">Cards de Informação Aguardando Aprovação (<?= $total_cards_pendentes ?>)</h2>
                        <!-- Subtítulo explicativo -->
                        <span style="font-size:0.75rem; color:var(--text-muted);">Conteúdos submetidos por voluntárias que necessitam de conferência antes da publicação no site</span>
                    </div>
                    <!-- Botão que leva à página completa de informações -->
                    <a href="informacao.php" class="btn-pill-cream" style="font-size:0.8rem; padding:6px 14px;">Gerenciar Todos os Cards</a>
                </div>

                <!-- Wrapper para permitir rolagem horizontal da tabela em telas pequenas -->
                <div class="table-responsive">
                    <!-- Tabela administrativa de cards pendentes -->
                    <table class="admin-table">
                        <!-- Cabeçalho das colunas da tabela -->
                        <thead>
                            <!-- Linha de títulos das colunas -->
                            <tr>
                                <!-- Coluna da data de envio -->
                                <th>Data</th>
                                <!-- Coluna com nome e e-mail da autora -->
                                <th>Autora (Voluntária)</th>
                                <!-- Coluna com título e resumo do conteúdo -->
                                <th>Título e Prévia</th>
                                <!-- Coluna da categoria do card -->
                                <th>Categoria</th>
                                <!-- Coluna da fonte informada -->
                                <th>Fonte / Link</th>
                                <!-- Coluna dos botões de aprovar ou rejeitar -->
                                <th style="text-align:right;">Decisão Administrativa</th>
                            </tr>
                        </thead>
                        <!-- Corpo da tabela preenchido dinamicamente pelo PHP -->
                        <tbody>
                            <!-- Verifica se há pelo menos um card pendente para listar -->
                            <?php if ($total_cards_pendentes > 0): ?>
                                <!-- Percorre cada registro de card pendente retornado do banco -->
                                <?php while ($cp = mysqli_fetch_assoc($res_cards_pendentes)): ?>
                                    <!-- Linha representando um card pendente -->
                                    <tr>
                                        <!-- Exibe data e hora formatadas no padrão brasileiro -->
                                        <td style="color:var(--text-muted); font-size:0.8rem; white-space:nowrap;">
                                            <?= date('d/m/Y H:i', strtotime($cp['data_criacao'])) ?>
                                        </td>
                                        <!-- Exibe o nome e o e-mail da autora -->
                                        <td>
                                            <!-- Nome da autora ou 'Voluntária' como padrão -->
                                            <strong><?= htmlspecialchars($cp['autor_nome'] ?? 'Voluntária') ?></strong>
                                            <!-- E-mail da autora em tamanho menor -->
                                            <div style="font-size:0.75rem; color:var(--text-muted);">
                                                <?= htmlspecialchars($cp['autor_email'] ?? '') ?>
                                            </div>
                                        </td>
                                        <!-- Exibe título e prévia do texto do card -->
                                        <td>
                                            <!-- Título principal do card -->
                                            <strong style="color:var(--text-primary); font-size:0.92rem;"><?= htmlspecialchars($cp['titulo']) ?></strong>
                                            <!-- Resumo ou os primeiros 100 caracteres do texto completo -->
                                            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:3px; max-width:320px; line-height:1.4;">
                                                <?= htmlspecialchars($cp['resumo'] ?? substr($cp['texto'], 0, 100) . '...') ?>
                                            </div>
                                        </td>
                                        <!-- Exibe a categoria dentro de uma etiqueta -->
                                        <td>
                                            <!-- Etiqueta estilizada com o nome da categoria -->
                                            <span style="background:#f2eae2; padding:3px 8px; border-radius:6px; font-size:0.75rem; font-weight:600; text-transform:uppercase;">
                                                <?= htmlspecialchars($cp['categoria']) ?>
                                            </span>
                                        </td>
                                        <!-- Exibe a fonte citada ou texto padrão caso não exista -->
                                        <td>
                                            <!-- Texto da fonte escapado -->
                                            <span style="font-size:0.78rem; color:var(--text-muted);">
                                                <?= htmlspecialchars($cp['fonte'] ?: 'Não informada') ?>
                                            </span>
                                        </td>
                                        <!-- Coluna de ações alinhada à direita -->
                                        <td style="text-align:right; white-space:nowrap;">
                                            <!-- Container flexível para alinhar os botões lado a lado -->
                                            <div style="display:inline-flex; gap:6px;">
                                                <!-- APROVAR (POST) -->
                                                <!-- Formulário POST para aprovar o card com confirmação em JavaScript -->
                                                <form method="POST" action="admin.php" style="display:inline;" onsubmit="return confirm('Deseja aprovar este card e disponibilizá-lo no site público?')">
                                                    <!-- Campo oculto definindo a ação como 'aprovar' -->
                                                    <input type="hidden" name="acao_card" value="aprovar">
                                                    <!-- Campo oculto enviando o ID do card atual -->
                                                    <input type="hidden" name="id_informacao" value="<?= $cp['id_informacao'] ?>">
                                                    <!-- Botão de envio para aprovar -->
                                                    <button type="submit" class="act-btn act-btn-approve" style="border:none; cursor:pointer;" title="Aprovar e publicar no site">
                                                        ✔ Aprovar
                                                    </button>
                                                </form>

                                                <!-- REJEITAR (Abre Modal com Motivo) -->
                                                <!-- Botão que abre o modal de rejeição passando ID e título do card -->
                                                <button type="button" class="act-btn act-btn-del" style="border:none; cursor:pointer;" onclick="abrirModalRejeicao(<?= $cp['id_informacao'] ?>, '<?= htmlspecialchars(addslashes($cp['titulo'])) ?>')">
                                                    ✖ Rejeitar
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <!-- Fim do loop while dos cards pendentes -->
                                <?php endwhile; ?>
                            <!-- Caso não exista nenhum card pendente -->
                            <?php else: ?>
                                <!-- Linha informando que a fila está vazia -->
                                <tr>
                                    <!-- Célula ocupando todas as 6 colunas com mensagem centralizada -->
                                    <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">
                                        Nenhum card aguardando aprovação no momento. Todos os conteúdos foram revisados!
                                    </td>
                                </tr>
                            <!-- Fim da verificação de cards pendentes -->
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ÚLTIMOS CADASTROS DE VOLUNTÁRIOS RECEBIDOS (DO FORMULÁRIO DO SITE) -->
            <!-- Painel com as 6 inscrições mais recentes enviadas pelo site público -->
            <div class="admin-panel-card">
                <!-- Cabeçalho do painel de inscrições -->
                <div class="admin-card-header">
                    <!-- Título e descrição da tabela -->
                    <div>
                        <!-- Título principal do card -->
                        <h2 class="admin-card-title">Cadastros Recebidos do Site ("Faça Parte da Rede")</h2>
                        <!-- Subtítulo explicativo -->
                        <span style="font-size:0.75rem; color:var(--text-muted);">Inscrições recentes submetidas pelo formulário público</span>
                    </div>
                    <!-- Link para visualizar a lista completa de voluntários -->
                    <a href="voluntarios_lista.php" class="btn-pill-cream" style="font-size:0.8rem; padding:6px 14px;">Ver Todas as Inscrições</a>
                </div>

                <!-- Wrapper responsivo da tabela -->
                <div class="table-responsive">
                    <!-- Tabela de inscrições recentes -->
                    <table class="admin-table">
                        <!-- Cabeçalho das colunas -->
                        <thead>
                            <!-- Linha com os nomes das colunas -->
                            <tr>
                                <!-- Data do envio -->
                                <th>Data</th>
                                <!-- Nome da pessoa interessada -->
                                <th>Nome Completo</th>
                                <!-- E-mail de contato -->
                                <th>E-mail</th>
                                <!-- Telefone de contato -->
                                <th>Telefone</th>
                                <!-- Área em que deseja atuar -->
                                <th>Área de Atuação</th>
                                <!-- Cidade e UF informadas -->
                                <th>Localização</th>
                                <!-- Status atual da triagem -->
                                <th>Status</th>
                                <!-- Botões de ação rápida -->
                                <th style="text-align:right;">Ações</th>
                            </tr>
                        </thead>
                        <!-- Corpo da tabela -->
                        <tbody>
                            <!-- Verifica se a consulta retornou ao menos uma inscrição -->
                            <?php if (mysqli_num_rows($res_inscricoes) > 0): ?>
                                <!-- Itera sobre cada inscrição retornada -->
                                <?php while ($insc = mysqli_fetch_assoc($res_inscricoes)): ?>
                                    <!-- Obtém a configuração de cor e texto do badge correspondente ao status atual -->
                                    <?php $badge = $badges_inscricao[$insc['status']] ?? $badges_inscricao['pendente']; ?>
                                    <!-- Linha da inscrição -->
                                    <tr>
                                        <!-- Data e hora em que a inscrição foi criada -->
                                        <td style="color:var(--text-muted); font-size:0.8rem;">
                                            <?= date('d/m/Y H:i', strtotime($insc['criado_em'])) ?>
                                        </td>
                                        <!-- Nome completo em destaque -->
                                        <td><strong><?= htmlspecialchars($insc['nome']) ?></strong></td>
                                        <!-- Link mailto clicável para enviar e-mail -->
                                        <td><a href="mailto:<?= htmlspecialchars($insc['email']) ?>" style="color:var(--wine-primary);"><?= htmlspecialchars($insc['email']) ?></a></td>
                                        <!-- Link tel clicável para ligar -->
                                        <td><a href="tel:<?= htmlspecialchars($insc['telefone']) ?>"><?= htmlspecialchars($insc['telefone']) ?></a></td>
                                        <!-- Área de atuação dentro de uma tag visual -->
                                        <td><span style="background:#f2eae2; padding:3px 8px; border-radius:6px; font-size:0.78rem; font-weight:600;"><?= htmlspecialchars($insc['area_atuacao']) ?></span></td>
                                        <!-- Município e sigla do estado -->
                                        <td><?= htmlspecialchars($insc['nome_cidade'] ?? 'N/D') ?>/<?= htmlspecialchars($insc['sigla'] ?? '') ?></td>
                                        <!-- Coluna do selo (badge) de status -->
                                        <td>
                                            <!-- Exibe o selo com a classe e o texto mapeados para o status -->
                                            <span class="badge-status <?= $badge['classe'] ?>"><?= $badge['texto'] ?></span>
                                        </td>
                                        <!-- Coluna de ações rápidas alinhada à direita -->
                                        <td style="text-align:right;">
                                            <!-- Container flexível para os botões -->
                                            <div style="display:inline-flex; gap:6px;">
                                                <!-- Mostra o botão 'Aprovar' apenas se ainda não estiver aprovado -->
                                                <?php if ($insc['status'] !== 'aprovado'): ?>
                                                    <!-- Link GET que aprova a inscrição -->
                                                    <a href="admin.php?acao_inscricao=aprovado&id=<?= $insc['id_inscricao'] ?>" class="act-btn act-btn-approve" title="Marcar como Aprovado">Aprovar</a>
                                                <?php endif; ?>
                                                <!-- Mostra o botão 'Contatado' apenas se ainda não estiver como 'em_contato' -->
                                                <?php if ($insc['status'] !== 'em_contato'): ?>
                                                    <!-- Link GET que marca a inscrição como 'Em Contato' -->
                                                    <a href="admin.php?acao_inscricao=em_contato&id=<?= $insc['id_inscricao'] ?>" class="act-btn act-btn-edit" title="Marcar como Em Contato">Contatado</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <!-- Fim do loop while das inscrições -->
                                <?php endwhile; ?>
                            <!-- Caso não existam inscrições no banco -->
                            <?php else: ?>
                                <!-- Linha informando ausência de registros -->
                                <tr>
                                    <!-- Célula abrangendo todas as 8 colunas -->
                                    <td colspan="8" style="text-align:center; padding:32px; color:var(--text-muted);">
                                        Nenhuma inscrição de voluntário recebida até o momento.
                                    </td>
                                </tr>
                            <!-- Fim da verificação de inscrições -->
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- PROFISSIONAIS AGUARDANDO APROVAÇÃO -->
            <!-- Renderiza este painel somente se houver profissionais pendentes -->
            <?php if (mysqli_num_rows($res_prof_pendentes) > 0): ?>
                <!-- Cartão do painel de profissionais pendentes -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho com título e botão para gerenciar profissionais -->
                    <div class="admin-card-header">
                        <!-- Bloco de título e explicação -->
                        <div>
                            <!-- Título da seção -->
                            <h2 class="admin-card-title">Profissionais Aguardando Conferência e Publicação</h2>
                            <!-- Nota explicando a regra de aprovação prévia -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">Conforme as diretrizes, perfis só são exibidos publicamente após aprovação administrativa</span>
                        </div>
                        <!-- Botão para abrir a tela completa de profissionais -->
                        <a href="profissional.php" class="btn-pill-cream" style="font-size:0.8rem; padding:6px 14px;">Gerenciar Profissionais</a>
                    </div>

                    <!-- Wrapper responsivo da tabela -->
                    <div class="table-responsive">
                        <!-- Tabela dos profissionais aguardando conferência -->
                        <table class="admin-table">
                            <!-- Cabeçalho das colunas -->
                            <thead>
                                <!-- Linha de cabeçalho -->
                                <tr>
                                    <!-- Nome do profissional -->
                                    <th>Nome</th>
                                    <!-- Área e especialidade -->
                                    <th>Tipo / Especialidade</th>
                                    <!-- Número de registro profissional -->
                                    <th>Registro (CRP/CRESS/OAB)</th>
                                    <!-- Cidade e estado -->
                                    <th>Município</th>
                                    <!-- Forma de atendimento -->
                                    <th>Modalidade</th>
                                    <!-- Botões de decisão -->
                                    <th style="text-align:right;">Decisão Administrativa</th>
                                </tr>
                            </thead>
                            <!-- Corpo da tabela -->
                            <tbody>
                                <!-- Percorre cada profissional pendente retornado -->
                                <?php while ($p = mysqli_fetch_assoc($res_prof_pendentes)): ?>
                                    <!-- Linha de um profissional pendente -->
                                    <tr>
                                        <!-- Nome do profissional -->
                                        <td><strong><?= htmlspecialchars($p['nome']) ?></strong></td>
                                        <!-- Tipo de atuação seguido da especialidade -->
                                        <td><?= htmlspecialchars($p['tipo_profissional']) ?> - <span style="font-size:0.8rem; color:var(--text-muted);"><?= htmlspecialchars($p['especialidade'] ?? '') ?></span></td>
                                        <!-- Registro profissional exibido em fonte monoespaçada -->
                                        <td><code><?= htmlspecialchars($p['crp'] ?? 'Não informado') ?></code></td>
                                        <!-- Cidade e sigla da UF -->
                                        <td><?= htmlspecialchars($p['nome_cidade'] ?? '') ?>/<?= htmlspecialchars($p['sigla'] ?? '') ?></td>
                                        <!-- Modalidade com a primeira letra maiúscula -->
                                        <td><?= ucfirst($p['modalidade']) ?></td>
                                        <!-- Ações diretas na página profissional.php -->
                                        <td style="text-align:right;">
                                            <!-- Link que aprova e publica o profissional imediatamente -->
                                            <a href="profissional.php?acao=aprovar&id=<?= $p['id_profissional'] ?>" class="act-btn act-btn-approve">Aprovar e Publicar</a>
                                            <!-- Link que abre o cadastro do profissional para edição/revisão -->
                                            <a href="profissional.php?acao=editar&id=<?= $p['id_profissional'] ?>" class="act-btn act-btn-edit">Revisar</a>
                                        </td>
                                    </tr>
                                <!-- Fim do loop while dos profissionais -->
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <!-- Fim da verificação de profissionais pendentes -->
            <?php endif; ?>

        <!-- Fim da área principal de conteúdo -->
        </main>
    <!-- Fim da viewport principal -->
    </div>

    <!-- MODAL DE REJEIÇÃO DE CARD (POST) -->
    <!-- Janela modal oculta inicialmente, aberta via JavaScript ao clicar em Rejeitar -->
    <div id="modal-rejeitar-card" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:9999; align-items:center; justify-content:center; padding:20px;">
        <!-- Caixa branca central do modal -->
        <div style="background:#ffffff; border-radius:16px; max-width:480px; width:100%; padding:28px; box-shadow:0 20px 45px rgba(0,0,0,0.25);">
            <!-- Cabeçalho do modal com título e botão fechar -->
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                <!-- Título do modal -->
                <h3 style="font-family:var(--font-serif); font-size:1.35rem; font-weight:700; color:var(--text-primary); margin:0;">
                    Rejeitar Card de Informação
                </h3>
                <!-- Botão 'X' que chama a função JS para fechar o modal -->
                <button type="button" onclick="fecharModalRejeicao()" style="background:none; border:none; font-size:1.4rem; cursor:pointer; color:var(--text-muted);">&times;</button>
            </div>
            <!-- Parágrafo que mostra dinamicamente o título do card selecionado -->
            <p style="font-size:0.86rem; color:var(--text-muted); margin-bottom:18px;">
                Card: <strong id="modal-card-titulo" style="color:var(--text-primary);"></strong>
            </p>

            <!-- Formulário POST que envia a rejeição e o motivo para admin.php -->
            <form method="POST" action="admin.php">
                <!-- Campo oculto indicando que a ação é rejeitar o card -->
                <input type="hidden" name="acao_card" value="rejeitar">
                <!-- Campo oculto preenchido via JS com o ID do card selecionado -->
                <input type="hidden" name="id_informacao" id="modal-card-id" value="">

                <!-- Grupo de campo do motivo da rejeição -->
                <div class="form-field" style="margin-bottom:20px;">
                    <!-- Rótulo associado ao textarea -->
                    <label class="form-label" for="motivo_rejeicao">
                        Motivo da Rejeição (será exibido para a voluntária autora) *
                    </label>
                    <!-- Caixa de texto obrigatória para o administrador justificar a recusa -->
                    <textarea name="motivo_rejeicao" id="motivo_rejeicao" class="form-input" rows="3" required placeholder="Ex: Ajustar o texto da lei citada, linguagem inadequada, etc..."></textarea>
                </div>

                <!-- Rodapé do modal com botões Cancelar e Confirmar -->
                <div style="display:flex; justify-content:flex-end; gap:10px;">
                    <!-- Botão que fecha o modal sem enviar o formulário -->
                    <button type="button" class="btn-pill-cream" onclick="fecharModalRejeicao()">Cancelar</button>
                    <!-- Botão submit vermelho para confirmar a rejeição -->
                    <button type="submit" class="btn-pill-wine" style="background:#b91c1c; border-color:#b91c1c;">Confirmar Rejeição</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Importa o script JavaScript global do sistema -->
    <script src="assets/js/main.js"></script>
    <!-- Script específico da página para controlar o modal de rejeição -->
    <script>
    // Abre o modal de rejeição preenchendo os dados do card escolhido
    function abrirModalRejeicao(id, titulo) {
        // Define o ID do card no campo oculto do formulário
        document.getElementById('modal-card-id').value = id;
        // Exibe o título do card no texto do modal de forma segura
        document.getElementById('modal-card-titulo').textContent = titulo;
        // Limpa o campo de motivo para evitar texto de uma rejeição anterior
        document.getElementById('motivo_rejeicao').value = '';
        // Obtém a referência ao container do modal
        var m = document.getElementById('modal-rejeitar-card');
        // Torna o modal visível usando flex para centralizá-lo na tela
        m.style.display = 'flex';
        // Coloca o foco automaticamente no textarea após 100 milissegundos
        setTimeout(() => document.getElementById('motivo_rejeicao').focus(), 100);
    }
    // Oculta o modal de rejeição
    function fecharModalRejeicao() {
        // Altera o display do modal para 'none' para escondê-lo
        document.getElementById('modal-rejeitar-card').style.display = 'none';
    }
    // Fecha o modal caso o usuário clique fora da caixa branca (no fundo escuro)
    window.addEventListener('click', function(e) {
        // Obtém o elemento do fundo do modal
        var m = document.getElementById('modal-rejeitar-card');
        // Se o alvo exato do clique for o fundo escuro, fecha o modal
        if (e.target === m) fecharModalRejeicao();
    });
    </script>
<!-- Fecha o corpo da página -->
</body>
<!-- Fecha o documento HTML -->
</html>
