<?php
// Inicia ou retoma a sessão PHP para verificar quem está logado
session_start();
// Inclui o arquivo de conexão com o banco de dados MySQL (variável $conexao)
require_once "conecta.php";
// Define o conjunto de caracteres da conexão como utf8mb4 para suportar acentos e emojis
mysqli_set_charset($conexao, "utf8mb4");
// Inclui as funções de envio de e-mail, geração de senha aleatória e links manuais
require_once "includes/email.php";

// Verifica se o usuário está logado e se o tipo dele é estritamente 'admin'
if (!isset($_SESSION["id_usuario"]) || $_SESSION["tipo"] !== "admin") {
    // Redireciona usuários não autorizados para a tela de login
    header("Location: login.php");
    // Interrompe a execução do script imediatamente após o redirecionamento
    exit;
}

// Define o título exibido na barra superior (topbar.php)
$titulo_pagina    = "Editar Voluntária";
// Define o subtítulo institucional exibido na barra superior
$subtitulo_pagina = "GESTÃO DE VOLUNTÁRIOS";

// Lê o ID da inscrição pela URL (?id_inscricao=... ou ?id=...) convertendo para inteiro
$id_param = intval($_GET['id_inscricao'] ?? $_GET['id'] ?? 0);
// Lê um possível ID de usuário passado diretamente na URL (?id_usuario=...)
$id_usuario_param = intval($_GET['id_usuario'] ?? 0);

// Inicializa a variável de mensagem de retorno (sucesso ou erro) como nula
$feedback = null;

// Função auxiliar para buscar os dados completos da inscrição pelo id_inscricao
function buscarInscricaoPorId($conexao, $id_inscricao) {
    // Prepara a consulta SQL unindo voluntario_inscricao com cidade e estado
    $stmt = mysqli_prepare($conexao, "SELECT v.*, c.nome AS nome_cidade, e.sigla AS sigla_estado, e.nome AS nome_estado 
                                      FROM voluntario_inscricao v 
                                      LEFT JOIN cidade c ON v.id_cidade = c.id_cidade 
                                      LEFT JOIN estado e ON v.id_estado = e.id_estado 
                                      WHERE v.id_inscricao = ?");
    // Associa o parâmetro inteiro ($id_inscricao) ao marcador '?' da consulta
    mysqli_stmt_bind_param($stmt, "i", $id_inscricao);
    // Executa a consulta preparada no banco de dados
    mysqli_stmt_execute($stmt);
    // Retorna o registro encontrado como array associativo (ou null se não existir)
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// Função auxiliar para localizar uma conta na tabela usuario usando o e-mail
function buscarUsuarioPorEmail($conexao, $email) {
    // Prepara a consulta buscando um único usuário cujo e-mail (sem espaços e em minúsculas) coincida
    $stmt = mysqli_prepare($conexao, "SELECT id_usuario, nome, email, ativo, tipo FROM usuario WHERE LOWER(TRIM(email)) = ? LIMIT 1");
    // Associa a string do e-mail ao marcador '?' da consulta
    mysqli_stmt_bind_param($stmt, "s", $email);
    // Executa a consulta preparada no banco de dados
    mysqli_stmt_execute($stmt);
    // Retorna os dados do usuário encontrado ou null caso não exista conta vinculada
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// Função auxiliar para montar a estrutura padronizada de feedback ao gerar/redefinir senha
function montarFeedbackEnvio($envio, $texto_enviado, $texto_pendente) {
    // Retorna o array usado na interface para exibir sucesso, link de apoio ou erro SMTP
    return [
        // Define o estilo visual da caixa de aviso como sucesso
        'tipo'      => 'sucesso',
        // Escolhe a mensagem conforme o e-mail automático tenha sido enviado ou não
        'texto'     => $envio['enviado'] ? $texto_enviado : $texto_pendente,
        // Guarda o link de redefinição gerado caso o SMTP ainda não esteja configurado
        'link_dev'  => $envio['link_dev'],
        // Guarda eventual mensagem técnica de erro do SMTP, se existir
        'erro_smtp' => $envio['erro'] ?? ''
    ];
}

// ── 1. LOCALIZAÇÃO DA INSCRIÇÃO / VOLUNTÁRIO ──────────────────────────────────
// Inicializa a variável que armazenará os dados da inscrição encontrada
$inscricao = null;

// Se foi informado um ID positivo na URL, tenta buscar primeiro na tabela voluntario_inscricao
if ($id_param > 0) {
    // Busca os dados da inscrição pelo ID informado
    $inscricao = buscarInscricaoPorId($conexao, $id_param);
}

// Caso não tenha encontrado por id_inscricao, verifica se o parâmetro corresponde a um id_usuario
if (!$inscricao) {
    // Define qual ID usar na busca: prioriza id_usuario_param e usa id_param como alternativa
    $uid_search = ($id_usuario_param > 0) ? $id_usuario_param : $id_param;
    // Só consulta o banco se houver um ID válido maior que zero
    if ($uid_search > 0) {
        // Prepara consulta para buscar o usuário do tipo 'voluntario' pelo id_usuario
        $stmt_u = mysqli_prepare($conexao, "SELECT * FROM usuario WHERE id_usuario = ? AND tipo = 'voluntario'");
        // Vincula o ID do usuário como inteiro ao comando SQL
        mysqli_stmt_bind_param($stmt_u, "i", $uid_search);
        // Executa a busca do usuário no MySQL
        mysqli_stmt_execute($stmt_u);
        // Obtém o resultado da consulta preparada
        $res_u = mysqli_stmt_get_result($stmt_u);
        // Extrai a linha do usuário encontrado em formato associativo
        $user_found = mysqli_fetch_assoc($res_u);

        // Se existir um usuário voluntário com esse ID
        if ($user_found) {
            // Normaliza o e-mail do usuário (remove espaços e converte para minúsculas)
            $email_u = strtolower(trim($user_found['email']));
            // Prepara consulta para buscar a inscrição mais recente ligada a esse e-mail
            $stmt_in = mysqli_prepare($conexao, "SELECT v.*, c.nome AS nome_cidade, e.sigla AS sigla_estado, e.nome AS nome_estado 
                                                 FROM voluntario_inscricao v 
                                                 LEFT JOIN cidade c ON v.id_cidade = c.id_cidade 
                                                 LEFT JOIN estado e ON v.id_estado = e.id_estado 
                                                 WHERE LOWER(TRIM(v.email)) = ? 
                                                 ORDER BY v.id_inscricao DESC LIMIT 1");
            // Vincula o e-mail normalizado como string ao comando SQL
            mysqli_stmt_bind_param($stmt_in, "s", $email_u);
            // Executa a consulta no banco
            mysqli_stmt_execute($stmt_in);
            // Armazena os dados da inscrição localizada
            $inscricao = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_in));

            // Se o usuário tiver login mas ainda não possuir registro em voluntario_inscricao
            if (!$inscricao) {
                // Monta um registro padrão em memória para permitir a edição e posterior criação no banco
                $inscricao = [
                    'id_inscricao'  => 0,
                    'nome'          => $user_found['nome'],
                    'email'         => $user_found['email'],
                    'telefone'      => '',
                    'area_atuacao'  => 'Apoio Comunitário',
                    'id_estado'     => 21, // Estado padrão: Rio Grande do Sul
                    'id_cidade'     => 49, // Cidade padrão: Uruguaiana
                    'status'        => 'aprovado',
                    'observacoes'   => '',
                    'criado_em'     => date('Y-m-d H:i:s'),
                    'nome_cidade'   => 'Uruguaiana',
                    'sigla_estado'  => 'RS',
                    'nome_estado'   => 'Rio Grande do Sul'
                ];
            }
        }
    }
}

// Se após todas as tentativas nenhuma inscrição ou voluntário válido foi encontrado
if (!$inscricao) {
    // Redireciona de volta para a listagem de voluntários
    header("Location: voluntarios_lista.php");
    // Encerra o script para evitar renderização indevida
    exit;
}

// ── 2. LOCALIZA CONTA DE USUÁRIO VINCULADA (SE HOUVER) ─────────────────────────
// Normaliza o e-mail da inscrição para fazer a comparação padronizada
$email_inscricao = strtolower(trim($inscricao['email']));
// Busca se já existe uma conta de acesso na tabela usuario para este e-mail
$vol_user = buscarUsuarioPorEmail($conexao, $email_inscricao);

// ── 3. PROCESSAMENTO DE REQUISIÇÕES POST ──────────────────────────────────────
// Verifica se a página recebeu o envio de algum formulário via método POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Identifica qual ação o formulário solicitou ('salvar_dados', 'criar_acesso' ou 'redefinir_senha')
    $acao = $_POST['acao'] ?? '';

    // Ação 1: Salvar ou atualizar os dados cadastrais da inscrição e da conta vinculada
    if ($acao === 'salvar_dados') {
        // Captura e limpa o nome completo informado no formulário
        $nome          = trim($_POST['nome'] ?? '');
        // Captura, limpa e converte o e-mail para minúsculas
        $email         = strtolower(trim($_POST['email'] ?? ''));
        // Captura e limpa o telefone informado
        $telefone      = trim($_POST['telefone'] ?? '');
        // Captura e limpa a área de atuação informada
        $area_atuacao  = trim($_POST['area_atuacao'] ?? '');
        // Converte o ID do estado selecionado para inteiro
        $id_estado     = intval($_POST['id_estado'] ?? 0);
        // Converte o ID da cidade selecionada para inteiro
        $id_cidade     = intval($_POST['id_cidade'] ?? 0);
        // Captura o nome de cidade digitado manualmente, se houver
        $cidade_manual = trim($_POST['cidade_manual'] ?? '');
        // Valida o status contra a lista permitida, usando 'pendente' como padrão seguro
        $status        = in_array($_POST['status'] ?? '', ['pendente', 'em_contato', 'aprovado', 'rejeitado']) ? $_POST['status'] : 'pendente';
        // Captura e limpa as observações internas da coordenação
        $observacoes   = trim($_POST['observacoes'] ?? '');

        // Garante que os campos obrigatórios (nome e e-mail) estejam preenchidos
        if ($nome && $email) {
            // Verifica se o administrador digitou uma cidade no campo manual
            if ($cidade_manual !== '') {
                // Procura se essa cidade já existe cadastrada no estado selecionado
                $st_chk = mysqli_prepare($conexao, "SELECT id_cidade FROM cidade WHERE LOWER(TRIM(nome)) = LOWER(?) AND id_estado = ? LIMIT 1");
                // Associa o nome digitado e o ID do estado aos parâmetros da busca
                mysqli_stmt_bind_param($st_chk, "si", $cidade_manual, $id_estado);
                // Executa a verificação no banco
                mysqli_stmt_execute($st_chk);
                // Obtém o resultado da busca da cidade
                $res_chk = mysqli_stmt_get_result($st_chk);
                // Extrai os dados da cidade caso já exista
                $cidade_existente = mysqli_fetch_assoc($res_chk);

                // Se a cidade já existir no banco, reaproveita o id_cidade dela
                if ($cidade_existente) {
                    // Atualiza $id_cidade com o ID encontrado
                    $id_cidade = intval($cidade_existente['id_cidade']);
                } else {
                    // Caso contrário, insere a nova cidade automaticamente com coordenadas padrão iniciais
                    $st_ins_cid = mysqli_prepare($conexao, "INSERT INTO cidade (nome, id_estado, lat, lng) VALUES (?, ?, -29.7547, -57.0883)");
                    // Associa o nome da nova cidade e o ID do estado
                    mysqli_stmt_bind_param($st_ins_cid, "si", $cidade_manual, $id_estado);
                    // Executa o INSERT e, se tiver sucesso, captura o ID recém-gerado
                    if (mysqli_stmt_execute($st_ins_cid)) {
                        // Define o ID da cidade recém-criada para vincular à voluntária
                        $id_cidade = mysqli_insert_id($conexao);
                    }
                }
            }

            // Se a inscrição já existe no banco (id_inscricao > 0), realiza UPDATE
            if ($inscricao['id_inscricao'] > 0) {
                // Prepara o comando SQL de atualização dos dados da inscrição
                $st_up_v = mysqli_prepare($conexao, "UPDATE voluntario_inscricao 
                                                     SET nome = ?, email = ?, telefone = ?, area_atuacao = ?, id_estado = ?, id_cidade = ?, status = ?, observacoes = ? 
                                                     WHERE id_inscricao = ?");
                // Vincula os 9 valores (strings e inteiros) aos marcadores '?' na ordem exata
                mysqli_stmt_bind_param($st_up_v, "ssssiissi", $nome, $email, $telefone, $area_atuacao, $id_estado, $id_cidade, $status, $observacoes, $inscricao['id_inscricao']);
                // Executa a atualização da inscrição no banco
                mysqli_stmt_execute($st_up_v);
            } else {
                // Caso fosse apenas um usuário sem inscrição, cria agora o registro em voluntario_inscricao
                $st_in_v = mysqli_prepare($conexao, "INSERT INTO voluntario_inscricao (nome, email, telefone, area_atuacao, id_estado, id_cidade, status, observacoes, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                // Vincula os 8 parâmetros do novo registro
                mysqli_stmt_bind_param($st_in_v, "ssssiiss", $nome, $email, $telefone, $area_atuacao, $id_estado, $id_cidade, $status, $observacoes);
                // Executa a inserção da nova inscrição
                mysqli_stmt_execute($st_in_v);
                // Armazena o ID gerado para recarregar os dados atualizados em seguida
                $inscricao['id_inscricao'] = mysqli_insert_id($conexao);
            }

            // Se a voluntária já possuir conta na tabela usuario, sincroniza nome, e-mail e status ativo
            if ($vol_user) {
                // Verifica se o novo e-mail não pertence a outro usuário diferente
                $ck_u = mysqli_prepare($conexao, "SELECT id_usuario FROM usuario WHERE LOWER(TRIM(email)) = ? AND id_usuario != ?");
                // Vincula o e-mail e o ID atual do usuário
                mysqli_stmt_bind_param($ck_u, "si", $email, $vol_user['id_usuario']);
                // Executa a checagem de duplicidade
                mysqli_stmt_execute($ck_u);
                // Obtém eventual registro duplicado
                $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($ck_u));

                // Só atualiza a tabela usuario se não houver conflito de e-mail
                if (!$dup) {
                    // Verifica se o checkbox 'usuario_ativo' foi marcado (1 = ativo, 0 = inativo)
                    $ativo_status = isset($_POST['usuario_ativo']) ? 1 : 0;
                    // Prepara o UPDATE na tabela usuario
                    $st_up_u = mysqli_prepare($conexao, "UPDATE usuario SET nome = ?, email = ?, ativo = ? WHERE id_usuario = ?");
                    // Vincula nome, e-mail, status ativo e id_usuario
                    mysqli_stmt_bind_param($st_up_u, "ssii", $nome, $email, $ativo_status, $vol_user['id_usuario']);
                    // Executa a atualização da conta de usuário
                    mysqli_stmt_execute($st_up_u);
                }
            }

            // Define a mensagem de confirmação para exibir no topo da página
            $feedback = ['tipo' => 'sucesso', 'texto' => 'Dados do voluntário atualizados com sucesso!'];

            // Recarrega os dados atualizados da inscrição diretamente do banco
            $stmt_reload = mysqli_prepare($conexao, "SELECT v.*, c.nome AS nome_cidade, e.sigla AS sigla_estado, e.nome AS nome_estado 
                                                     FROM voluntario_inscricao v 
                                                     LEFT JOIN cidade c ON v.id_cidade = c.id_cidade 
                                                     LEFT JOIN estado e ON v.id_estado = e.id_estado 
                                                     WHERE v.id_inscricao = ?");
            // Vincula o id_inscricao atualizado
            mysqli_stmt_bind_param($stmt_reload, "i", $inscricao['id_inscricao']);
            // Executa a consulta de recarga
            mysqli_stmt_execute($stmt_reload);
            // Atualiza o array $inscricao com os valores salvos
            $inscricao = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_reload));

            // Recarrega também os dados atualizados da conta de usuário pelo novo e-mail
            $vol_user = buscarUsuarioPorEmail($conexao, $email);
        } else {
            // Retorna mensagem de erro se nome ou e-mail estiverem vazios
            $feedback = ['tipo' => 'erro', 'texto' => 'Nome e e-mail são campos obrigatórios.'];
        }
    }

    // Ação 2: Criar conta de acesso ao sistema (gera senha aleatória e envia apenas ao e-mail da voluntária)
    if ($acao === 'criar_acesso' && !$vol_user) {
        // Define o perfil da nova conta como 'voluntario'
        $tipo_v       = 'voluntario';
        // Define que a conta já nasce ativa (1)
        $ativo_padrao = 1;

        // Prepara a inserção da conta sem senha fixa (senha_definida = 0 obriga redefinição)
        $st_create = mysqli_prepare($conexao, "INSERT INTO usuario (nome, email, senha, ativo, tipo, senha_definida) VALUES (?, ?, '', ?, ?, 0)");
        // Vincula nome, e-mail, flag ativo e tipo do usuário
        mysqli_stmt_bind_param($st_create, "ssis", $inscricao['nome'], $email_inscricao, $ativo_padrao, $tipo_v);

        // Executa a criação do usuário no banco
        if (mysqli_stmt_execute($st_create)) {
            // Obtém o ID do usuário recém-cadastrado
            $novo_id = mysqli_insert_id($conexao);

            // Atualiza o status da inscrição para 'aprovado' ao liberar o acesso
            mysqli_query($conexao, "UPDATE voluntario_inscricao SET status = 'aprovado' WHERE id_inscricao = " . intval($inscricao['id_inscricao']));
            // Atualiza o status também na variável em memória para refletir na tela imediatamente
            $inscricao['status'] = 'aprovado';

            // Gera senha temporária aleatória (nunca exibida ao admin) e envia link de redefinição ao e-mail da voluntária
            $envio = gerarSenhaAleatoriaEEnviarRedefinicao($conexao, (int)$novo_id, $email_inscricao, $inscricao['nome']);

            // Monta o aviso de feedback com eventual link alternativo caso o envio automático ainda não esteja ativado
            $feedback = montarFeedbackEnvio(
                $envio,
                'Acesso criado! O e-mail com a senha temporária e o link de redefinição foi enviado automaticamente para ' . $email_inscricao . '.',
                'Acesso criado! Para que os próximos envios vão automaticamente por e-mail, conecte seu Gmail em Configurar E-mail. Por enquanto, você pode copiar o link abaixo:'
            );

            // Carrega os dados da conta recém-criada para atualizar a interface
            $vol_user = buscarUsuarioPorEmail($conexao, $email_inscricao);
        } else {
            // Exibe mensagem de erro caso ocorra falha ao inserir o usuário
            $feedback = ['tipo' => 'erro', 'texto' => 'Erro ao criar conta de usuário: ' . mysqli_error($conexao)];
        }
    }

    // Ação 3: Gerar nova senha aleatória e enviar para o e-mail da voluntária (sem exibir a senha ao admin)
    if ($acao === 'redefinir_senha' && $vol_user) {
        // Chama a função segura que gera senha temporária aleatória e envia o token de redefinição por e-mail
        $envio = gerarSenhaAleatoriaEEnviarRedefinicao(
            $conexao,
            (int)$vol_user['id_usuario'],
            $vol_user['email'],
            $vol_user['nome']
        );

        // Monta o aviso informando o envio automático ou oferecendo ativação do e-mail automático
        $feedback = montarFeedbackEnvio(
            $envio,
            'E-mail de redefinição enviado automaticamente para ' . $vol_user['email'] . '! A voluntária já pode abrir a caixa de entrada para cadastrar a nova senha.',
            'Link de redefinição gerado! Como seu e-mail remetente ainda não foi conectado, copie o link abaixo ou conecte seu Gmail para enviar no automático:'
        );
    }
}

// Consulta todos os estados brasileiros em ordem alfabética para preencher o campo <select>
$res_estados = mysqli_query($conexao, "SELECT id_estado, nome, sigla FROM estado ORDER BY nome ASC");
// Inicializa o array que guardará a lista de estados
$estados = [];
// Percorre cada linha retornada e adiciona ao array $estados
while ($est = mysqli_fetch_assoc($res_estados)) {
    // Armazena o estado atual na lista
    $estados[] = $est;
}

// Determina o ID do estado atualmente vinculado à inscrição (padrão 21 = RS)
$estado_ativo = intval($inscricao['id_estado'] ?? 21);
// Prepara consulta para buscar apenas as cidades pertencentes ao estado ativo
$st_cid = mysqli_prepare($conexao, "SELECT id_cidade, nome FROM cidade WHERE id_estado = ? ORDER BY nome ASC");
// Vincula o ID do estado ativo ao parâmetro '?'
mysqli_stmt_bind_param($st_cid, "i", $estado_ativo);
// Executa a consulta de cidades
mysqli_stmt_execute($st_cid);
// Obtém o conjunto de resultados das cidades
$res_cidades = mysqli_stmt_get_result($st_cid);
// Inicializa o array que guardará as cidades desse estado
$cidades = [];
// Percorre as cidades retornadas e armazena em $cidades
while ($cid = mysqli_fetch_assoc($res_cidades)) {
    // Adiciona a cidade atual ao array
    $cidades[] = $cid;
}
?>
<!-- Declara que o documento segue o padrão HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz da página com idioma definido como português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico da página (metadados, fontes e estilos) -->
<head>
    <!-- Define a codificação de caracteres UTF-8 -->
    <meta charset="UTF-8">
    <!-- Garante layout responsivo em celulares e tablets -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Editar Voluntária — Rede Valente</title>
    <!-- Pré-conecta aos servidores do Google Fonts para acelerar o carregamento -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conecta ao servidor de arquivos estáticos de fontes com CORS -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes Playfair Display (títulos) e Plus Jakarta Sans (textos) -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Carrega o CSS principal com parâmetro de timestamp para evitar cache antigo -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
    <!-- Estilos locais específicos desta página de edição -->
    <style>
        /* Grade principal com coluna larga do formulário à esquerda e coluna lateral de 380px à direita */
        .page-grid {
            /* Ativa o layout CSS Grid */
            display: grid;
            /* Define duas colunas: 1fr flexível e 380px fixa */
            grid-template-columns: 1fr 380px;
            /* Define espaçamento de 24px entre as colunas */
            gap: 24px;
            /* Alinha os cartões pelo topo */
            align-items: start;
        }
        /* Regra responsiva para telas de até 1024px */
        @media (max-width: 1024px) {
            /* Empilha as duas colunas em apenas uma coluna */
            .page-grid { grid-template-columns: 1fr; }
        }
        /* Linha que exibe e-mail ou link de redefinição com botão de copiar */
        .cred-row {
            /* Alinha rótulo, valor e botão na mesma linha */
            display: flex;
            /* Centraliza verticalmente os itens da linha */
            align-items: center;
            /* Espaçamento horizontal entre os itens */
            gap: 12px;
            /* Fundo branco para destacar dentro do bloco verde claro */
            background: #fff;
            /* Borda verde suave */
            border: 1px solid #c3e6d5;
            /* Cantos arredondados */
            border-radius: 10px;
            /* Espaçamento interno */
            padding: 12px 16px;
            /* Margem inferior entre linhas */
            margin-bottom: 10px;
        }
        /* Rótulo curto da linha de credencial/link */
        .cred-label {
            /* Tamanho pequeno para o rótulo */
            font-size: 0.7rem;
            /* Texto em negrito */
            font-weight: 700;
            /* Letras em maiúsculas */
            text-transform: uppercase;
            /* Cor cinza suave do tema */
            color: var(--text-muted);
            /* Largura mínima para alinhar as linhas */
            min-width: 60px;
        }
        /* Texto monoespaçado do e-mail ou link exibido */
        .cred-value {
            /* Fonte monoespaçada para facilitar leitura de links e e-mails */
            font-family: 'Courier New', monospace;
            /* Tamanho legível */
            font-size: 1rem;
            /* Peso em negrito */
            font-weight: 700;
            /* Cor principal do texto */
            color: var(--text-primary);
            /* Ocupa todo o espaço restante da linha */
            flex: 1;
            /* Quebra URLs longas caso ultrapassem a largura */
            word-break: break-all;
        }
        /* Botão verde escuro para copiar o conteúdo da linha */
        .btn-copy {
            /* Fundo verde escuro definido nas variáveis do tema */
            background: var(--bg-green-dark);
            /* Texto branco */
            color: #fff;
            /* Remove borda padrão */
            border: none;
            /* Cantos arredondados */
            border-radius: 8px;
            /* Espaçamento interno compacto */
            padding: 5px 10px;
            /* Tamanho da fonte do botão */
            font-size: 0.72rem;
            /* Negrito */
            font-weight: 700;
            /* Cursor de mãozinha ao passar o mouse */
            cursor: pointer;
        }
        /* Classe utilitária para links estilizados como texto clicável */
        .toggle-link {
            /* Tamanho de fonte discreto */
            font-size: 0.82rem;
            /* Cor vinho principal da identidade visual */
            color: var(--wine-primary);
            /* Peso seminegrito */
            font-weight: 600;
            /* Cursor interativo */
            cursor: pointer;
            /* Sublinhado indicando ação */
            text-decoration: underline;
            /* Sem fundo */
            background: none;
            /* Sem borda */
            border: none;
            /* Sem espaçamento interno */
            padding: 0;
        }
        /* Grade de duas colunas iguais usada dentro do formulário */
        .grid-2col {
            /* Ativa o CSS Grid */
            display: grid;
            /* Divide em duas colunas iguais */
            grid-template-columns: 1fr 1fr;
            /* Espaçamento de 16px entre os campos */
            gap: 16px;
        }
        /* Adaptação da grade de 2 colunas para celulares */
        @media (max-width: 640px) {
            /* Em telas estreitas, exibe um campo por linha */
            .grid-2col { grid-template-columns: 1fr; }
        }
        /* Caixa informativa com dica sobre o preenchimento manual de cidade */
        .hint-box {
            /* Fundo creme claro */
            background: #fbf5ef;
            /* Borda rosada suave */
            border: 1px solid #ebd3cd;
            /* Cantos arredondados */
            border-radius: 10px;
            /* Espaçamento interno confortável */
            padding: 12px 14px;
            /* Fonte reduzida para texto de apoio */
            font-size: 0.8rem;
            /* Cor padrão do corpo de texto */
            color: var(--text-body);
            /* Pequena margem superior */
            margin-top: 6px;
            /* Altura de linha para leitura agradável */
            line-height: 1.45;
        }
    </style>
</head>
<!-- Corpo da área administrativa com classe padrão de layout do painel -->
<body class="admin-body">

    <!-- Inclui o menu lateral de navegação do painel -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Container principal à direita da barra lateral -->
    <div class="admin-main-viewport">
        <!-- Inclui a barra superior com título da página e dados do usuário logado -->
        <?php include "includes/topbar.php"; ?>

        <!-- Área principal de conteúdo da página -->
        <main class="admin-content-area">

            <!-- CABEÇALHO DA PÁGINA COM BOTÃO VOLTAR, TÍTULO E AÇÃO RÁPIDA -->
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; flex-wrap:wrap; gap:16px;">
                <!-- Bloco esquerdo do cabeçalho com botão de retorno e identificação da voluntária -->
                <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
                    <!-- Link para retornar à lista geral de voluntários -->
                    <a href="voluntarios_lista.php" class="btn-pill-cream" style="font-size:0.82rem; padding:8px 14px;">
                        ← Voltar para Lista
                    </a>
                    <!-- Agrupador do título principal e subtítulo com status da conta -->
                    <div>
                        <!-- Título principal da página -->
                        <h1 style="font-family:var(--font-serif); font-size:1.9rem; font-weight:800; color:var(--text-primary);">
                            Editar Voluntário(a)
                        </h1>
                        <!-- Linha informativa com número da inscrição, nome e selo de status do login -->
                        <p style="font-size:0.85rem; color:var(--text-muted); margin-top:2px;">
                            <!-- Exibe o ID da inscrição protegido contra caracteres inválidos -->
                            Inscrição #<?= $inscricao['id_inscricao'] ?> &bull; 
                            <!-- Exibe o nome da voluntária protegido com htmlspecialchars contra XSS -->
                            <strong><?= htmlspecialchars($inscricao['nome']) ?></strong> &bull;
                            <!-- Verifica se a voluntária já possui conta de login vinculada -->
                            <?php if ($vol_user): ?>
                                <!-- Exibe selo verde se a conta estiver ativa ou vermelho/inativo se estiver desativada -->
                                <span class="badge-status <?= $vol_user['ativo'] ? 'badge-active' : 'badge-inactive' ?>">
                                    <!-- Texto dinâmico indicando o estado atual da conta -->
                                    <?= $vol_user['ativo'] ? 'Conta de Usuário Ativa' : 'Conta Desativada' ?>
                                </span>
                            <!-- Caso não exista conta na tabela usuario -->
                            <?php else: ?>
                                <!-- Exibe selo pendente informando que ainda não há login -->
                                <span class="badge-status badge-pending">Sem login criado</span>
                            <!-- Fim da verificação da conta -->
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <!-- Bloco direito do cabeçalho para ações rápidas -->
                <div style="display:flex; gap:10px;">
                    <!-- Só exibe o botão de atalho para criar login se a voluntária ainda não tiver conta -->
                    <?php if (!$vol_user): ?>
                        <!-- Formulário POST que dispara a ação criar_acesso -->
                        <form method="POST" action="editar_voluntario.php?id_inscricao=<?= $inscricao['id_inscricao'] ?>">
                            <!-- Campo oculto informando ao PHP qual operação executar -->
                            <input type="hidden" name="acao" value="criar_acesso">
                            <!-- Botão verde de ação rápida para criar o login da voluntária -->
                            <button type="submit" class="btn-pill-green" style="font-size:0.82rem; padding:8px 16px;">
                                <!-- Rótulo com o nome da voluntária escapado -->
                                + Criar Login para <?= htmlspecialchars($inscricao['nome']) ?>
                            </button>
                        </form>
                    <!-- Fim do bloco condicional do botão de atalho -->
                    <?php endif; ?>
                </div>
            </div>

            <!-- BLOCO DE FEEDBACK PARA EXIBIR MENSAGENS DE SUCESSO, ERRO OU LINKS DE ENVIO -->
            <?php if ($feedback): ?>
                <!-- Caixa colorida de acordo com o tipo de feedback ('sucesso' ou 'erro') -->
                <div style="background:<?= $feedback['tipo'] === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>;
                            color:<?= $feedback['tipo'] === 'sucesso' ? '#155738' : '#9b1c1c' ?>;
                            border:1px solid <?= $feedback['tipo'] === 'sucesso' ? '#a3d9b8' : '#f8b4b4' ?>;
                            padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600;">
                    <!-- Exibe o texto principal da mensagem de retorno escapado -->
                    <?= htmlspecialchars($feedback['texto']) ?>

                    <!-- Quando o envio automático ainda não está configurado, exibe o link copiável e o atalho único para conectar o e-mail -->
                    <?php if (!empty($feedback['link_dev'])): ?>
                        <!-- Painel auxiliar simples com e-mail, link de redefinição e botão único de configuração -->
                        <div style="margin-top:16px; background:#f0faf5; border-radius:12px; padding:18px;">
                            <!-- Linha exibindo o e-mail da voluntária com botão de cópia -->
                            <div class="cred-row">
                                <!-- Rótulo do campo -->
                                <span class="cred-label">E-mail</span>
                                <!-- Endereço de e-mail da voluntária -->
                                <span class="cred-value" id="cred-em"><?= htmlspecialchars($inscricao['email']) ?></span>
                                <!-- Botão que chama a função JS copiar() -->
                                <button type="button" class="btn-copy" onclick="copiar('cred-em',this)">Copiar</button>
                            </div>
                            <!-- Linha exibindo o link seguro de redefinição de senha -->
                            <div class="cred-row">
                                <!-- Rótulo do link -->
                                <span class="cred-label">Link</span>
                                <!-- URL de redefinição com token único -->
                                <span class="cred-value" id="cred-link" style="font-size:0.84rem;"><?= htmlspecialchars($feedback['link_dev']) ?></span>
                                <!-- Botão que copia o link para a área de transferência -->
                                <button type="button" class="btn-copy" onclick="copiar('cred-link',this)">Copiar</button>
                            </div>
                            <!-- Exibe eventual erro técnico apenas se houve falha ao tentar enviar -->
                            <?php if (!empty($feedback['erro_smtp'])): ?>
                                <p style="font-size:0.8rem; color:#9b1c1c; background:#fde8e8; border:1px solid #f8b4b4; border-radius:8px; padding:10px 14px; margin-top:10px; line-height:1.5;">
                                    <strong>Não foi possível enviar:</strong> <?= htmlspecialchars($feedback['erro_smtp']) ?>
                                </p>
                            <?php endif; ?>
                            <!-- Botão único e direto para conectar o Gmail e ativar envio automático -->
                            <div style="margin-top:12px;">
                                <a href="config_email.php" class="btn-pill-wine" style="font-size:0.82rem; padding:9px 16px;">
                                    Conectar meu Gmail para envio automático
                                </a>
                            </div>
                        </div>
                    <!-- Fim do bloco de link alternativo -->
                    <?php endif; ?>
                </div>
            <!-- Fim do bloco de feedback -->
            <?php endif; ?>

            <!-- Grade com duas colunas: formulário à esquerda e conta/foto à direita -->
            <div class="page-grid">

                <!-- COLUNA ESQUERDA: FORMULÁRIO DE EDIÇÃO GERAL -->
                <div class="admin-panel-card">
                    <!-- Cabeçalho do cartão do formulário -->
                    <div class="admin-card-header">
                        <!-- Container de título e descrição do cartão -->
                        <div>
                            <!-- Título da seção -->
                            <h2 class="admin-card-title">Informações do Voluntário</h2>
                            <!-- Texto explicativo sobre os campos editáveis -->
                            <span style="font-size:0.75rem; color:var(--text-muted);">Edite o nome, contatos, localidade manual e área de atuação</span>
                        </div>
                    </div>

                    <!-- Corpo do cartão contendo o formulário -->
                    <div style="padding:24px;">
                        <!-- Formulário enviado via POST para salvar os dados da inscrição -->
                        <form method="POST" action="editar_voluntario.php?id_inscricao=<?= $inscricao['id_inscricao'] ?>">
                            <!-- Campo oculto que identifica a ação salvar_dados no backend -->
                            <input type="hidden" name="acao" value="salvar_dados">

                            <!-- CAMPO: NOME COMPLETO -->
                            <div class="form-field">
                                <!-- Rótulo do campo nome -->
                                <label class="form-label">Nome Completo *</label>
                                <!-- Input de texto obrigatório preenchido com o nome atual -->
                                <input type="text" name="nome" class="form-input" required
                                       value="<?= htmlspecialchars($inscricao['nome']) ?>"
                                       placeholder="Digite o nome completo do voluntário">
                            </div>

                            <!-- Linha com 2 colunas: E-mail e Telefone -->
                            <div class="grid-2col">
                                <!-- CAMPO: E-MAIL -->
                                <div class="form-field">
                                    <!-- Rótulo do campo e-mail -->
                                    <label class="form-label">E-mail *</label>
                                    <!-- Input do tipo email obrigatório -->
                                    <input type="email" name="email" class="form-input" required
                                           value="<?= htmlspecialchars($inscricao['email']) ?>"
                                           placeholder="email@exemplo.com">
                                </div>

                                <!-- CAMPO: TELEFONE / WHATSAPP -->
                                <div class="form-field">
                                    <!-- Rótulo do campo telefone -->
                                    <label class="form-label">Telefone / WhatsApp</label>
                                    <!-- Input de telefone preenchido com o valor atual ou vazio -->
                                    <input type="tel" name="telefone" class="form-input"
                                           value="<?= htmlspecialchars($inscricao['telefone'] ?? '') ?>"
                                           placeholder="(00) 00000-0000">
                                </div>
                            </div>

                            <!-- CAMPO: ÁREA DE ATUAÇÃO COM SUGESTÕES (DATALIST) -->
                            <div class="form-field">
                                <!-- Rótulo da área de atuação -->
                                <label class="form-label">Área de Atuação</label>
                                <!-- Campo de texto conectado à lista de sugestões areas_sugestoes -->
                                <input type="text" name="area_atuacao" list="areas_sugestoes" class="form-input"
                                       value="<?= htmlspecialchars($inscricao['area_atuacao'] ?? '') ?>"
                                       placeholder="Ex: Apoio Jurídico, Psicologia, Assistência Social...">
                                <!-- Lista nativa HTML de sugestões preenchida para agilizar a digitação -->
                                <datalist id="areas_sugestoes">
                                    <!-- Opção sugerida: Apoio Psicológico -->
                                    <option value="Apoio Psicológico">
                                    <!-- Opção sugerida: Apoio Jurídico -->
                                    <option value="Apoio Jurídico">
                                    <!-- Opção sugerida: Assistência Social -->
                                    <option value="Assistência Social">
                                    <!-- Opção sugerida: Acolhimento Comunitário -->
                                    <option value="Acolhimento Comunitário">
                                    <!-- Opção sugerida: Apoio Médico / Saúde -->
                                    <option value="Apoio Médico / Saúde">
                                    <!-- Opção sugerida: Divulgação e Redes -->
                                    <option value="Divulgação e Redes">
                                    <!-- Opção sugerida: Administração e Logística -->
                                    <option value="Administração e Logística">
                                </datalist>
                            </div>

                            <!-- BLOCO DE LOCALIZAÇÃO: ESTADO (UF) E CIDADE -->
                            <div class="grid-2col">
                                <!-- Campo de seleção do Estado -->
                                <div class="form-field">
                                    <!-- Rótulo do estado -->
                                    <label class="form-label">Estado (UF) *</label>
                                    <!-- Select obrigatório que chama carregarCidades() via JS sempre que o estado mudar -->
                                    <select name="id_estado" id="sel_estado" class="form-select" required onchange="carregarCidades(this.value)">
                                        <!-- Percorre todos os estados carregados do banco -->
                                        <?php foreach ($estados as $est): ?>
                                            <!-- Opção de estado; marca como 'selected' se coincidir com o estado da inscrição -->
                                            <option value="<?= $est['id_estado'] ?>" <?= ($est['id_estado'] == $inscricao['id_estado']) ? 'selected' : '' ?>>
                                                <!-- Exibe sigla e nome do estado -->
                                                <?= htmlspecialchars($est['sigla'] . ' - ' . $est['nome']) ?>
                                            </option>
                                        <!-- Fim do laço de estados -->
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Campo de seleção da Cidade já cadastrada -->
                                <div class="form-field">
                                    <!-- Rótulo da cidade -->
                                    <label class="form-label">Cidade Cadastrada</label>
                                    <!-- Select atualizado dinamicamente por JavaScript ao trocar o estado -->
                                    <select name="id_cidade" id="sel_cidade" class="form-select">
                                        <!-- Opção neutra inicial -->
                                        <option value="">Selecione ou use o campo abaixo...</option>
                                        <!-- Percorre as cidades do estado atualmente selecionado -->
                                        <?php foreach ($cidades as $c): ?>
                                            <!-- Opção da cidade; marca como 'selected' se for a cidade atual da voluntária -->
                                            <option value="<?= $c['id_cidade'] ?>" <?= ($c['id_cidade'] == $inscricao['id_cidade']) ? 'selected' : '' ?>>
                                                <!-- Nome da cidade escapado -->
                                                <?= htmlspecialchars($c['nome']) ?>
                                            </option>
                                        <!-- Fim do laço de cidades -->
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- CAMPO PARA DIGITAÇÃO MANUAL DE UMA NOVA CIDADE -->
                            <div class="form-field">
                                <!-- Rótulo explicativo -->
                                <label class="form-label">Ou digite o Nome da Cidade Manualmente:</label>
                                <!-- Input de texto livre; se preenchido, cadastra ou localiza a cidade automaticamente -->
                                <input type="text" name="cidade_manual" id="cidade_manual" class="form-input"
                                       placeholder="Digite o nome da cidade se não constar na lista...">
                                <!-- Caixa de dica visual explicando o comportamento automático -->
                                <div class="hint-box">
                                    ✍️ <strong>Escrever manualmente:</strong> Você pode digitar diretamente o nome de qualquer cidade. Se ela ainda não existir no cadastro, o sistema irá adicioná-la e associá-la a este voluntário automaticamente.
                                </div>
                            </div>

                            <!-- LINHA COM STATUS DA INSCRIÇÃO E ATIVAÇÃO DO LOGIN -->
                            <div class="grid-2col">
                                <!-- Campo de seleção do status da inscrição -->
                                <div class="form-field">
                                    <!-- Rótulo do status -->
                                    <label class="form-label">Status da Inscrição *</label>
                                    <!-- Select obrigatório com os 4 estados possíveis da triagem -->
                                    <select name="status" class="form-select" required>
                                        <!-- Opção Pendente -->
                                        <option value="pendente" <?= ($inscricao['status'] === 'pendente') ? 'selected' : '' ?>>Pendente</option>
                                        <!-- Opção Em Contato -->
                                        <option value="em_contato" <?= ($inscricao['status'] === 'em_contato') ? 'selected' : '' ?>>Em Contato</option>
                                        <!-- Opção Aprovado -->
                                        <option value="aprovado" <?= ($inscricao['status'] === 'aprovado') ? 'selected' : '' ?>>Aprovado</option>
                                        <!-- Opção Rejeitado -->
                                        <option value="rejeitado" <?= ($inscricao['status'] === 'rejeitado') ? 'selected' : '' ?>>Rejeitado</option>
                                    </select>
                                </div>

                                <!-- Se a voluntária possuir conta de usuário, exibe o checkbox para ativar/desativar o login -->
                                <?php if ($vol_user): ?>
                                    <!-- Container alinhado à base da linha -->
                                    <div class="form-field" style="display:flex; flex-direction:column; justify-content:flex-end;">
                                        <!-- Rótulo clicável envolvendo o checkbox -->
                                        <label class="checkbox-wrapper" style="margin-bottom:10px;">
                                            <!-- Checkbox marcado se $vol_user['ativo'] for verdadeiro -->
                                            <input type="checkbox" name="usuario_ativo" value="1" <?= $vol_user['ativo'] ? 'checked' : '' ?>>
                                            <!-- Texto do checkbox -->
                                            <span style="font-weight:600; font-size:0.85rem; color:var(--text-primary);">Acesso ao Login Ativo</span>
                                        </label>
                                    </div>
                                <!-- Fim do bloco condicional da conta de usuário -->
                                <?php endif; ?>
                            </div>

                            <!-- CAMPO DE OBSERVAÇÕES INTERNAS DA EQUIPE -->
                            <div class="form-field">
                                <!-- Rótulo do campo observações -->
                                <label class="form-label">Observações Internas</label>
                                <!-- Área de texto para anotações administrativas -->
                                <textarea name="observacoes" class="form-textarea" rows="3"
                                          placeholder="Anotações internas sobre contatos realizados, disponibilidade, horários..."><?= htmlspecialchars($inscricao['observacoes'] ?? '') ?></textarea>
                            </div>

                            <!-- Área do botão principal de envio -->
                            <div style="margin-top:28px;">
                                <!-- Botão que submete o formulário e executa a ação salvar_dados -->
                                <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:14px; font-size:0.95rem;">
                                    Salvar Alterações
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- COLUNA DIREITA: GESTÃO DE ACESSO, SENHAS E DATA DE INSCRIÇÃO -->
                <div style="display:flex; flex-direction:column; gap:24px;">

                    <!-- CARTÃO DE STATUS E GERENCIAMENTO DA CONTA NO SISTEMA -->
                    <div class="admin-panel-card">
                        <!-- Cabeçalho do cartão -->
                        <div class="admin-card-header">
                            <!-- Título e descrição do bloco -->
                            <div>
                                <!-- Título do cartão -->
                                <h3 class="admin-card-title">Conta no Sistema</h3>
                                <!-- Subtítulo explicativo -->
                                <span style="font-size:0.75rem; color:var(--text-muted);">Credenciais para login na Área da Voluntária</span>
                            </div>
                        </div>
                        <!-- Conteúdo do cartão de conta -->
                        <div style="padding:20px;">
                            <!-- Exibe resumo da conta e opção de redefinição caso o usuário exista -->
                            <?php if ($vol_user): ?>
                                <!-- Linha com avatar inicial, nome e e-mail da conta -->
                                <div style="display:flex; align-items:center; gap:12px; margin-bottom:18px;">
                                    <!-- Círculo com a primeira letra do nome da voluntária -->
                                    <div style="width:40px; height:40px; border-radius:50%; background:var(--wine-soft); color:var(--wine-primary); display:flex; align-items:center; justify-content:center; font-weight:800; font-size:1.1rem;">
                                        <!-- Extrai a primeira letra do nome e converte para maiúscula -->
                                        <?= strtoupper(substr($vol_user['nome'], 0, 1)) ?>
                                    </div>
                                    <!-- Nome e e-mail do usuário -->
                                    <div>
                                        <!-- Nome escapado -->
                                        <div style="font-weight:700; color:var(--text-primary); font-size:0.95rem;"><?= htmlspecialchars($vol_user['nome']) ?></div>
                                        <!-- E-mail escapado -->
                                        <div style="font-size:0.8rem; color:var(--text-muted);"><?= htmlspecialchars($vol_user['email']) ?></div>
                                    </div>
                                </div>

                                <!-- Selo indicando se a conta está ativa ou inativa -->
                                <div style="margin-bottom:18px;">
                                    <!-- Badge visual conforme o campo ativo -->
                                    <span class="badge-status <?= $vol_user['ativo'] ? 'badge-active' : 'badge-inactive' ?>">
                                        <!-- Texto dinâmico do selo -->
                                        <?= $vol_user['ativo'] ? 'Conta Ativa' : 'Conta Inativa' ?>
                                    </span>
                                </div>

                                <!-- Linha divisória horizontal -->
                                <hr style="border:none; border-top:1px solid var(--border-soft); margin:18px 0;">

                                <!-- BLOCO DE GERAÇÃO DE NOVA SENHA ALEATÓRIA ENVIADA APENAS POR E-MAIL -->
                                <div style="background:#f9f4ef; border:1px solid var(--border-soft); border-radius:12px; padding:16px;">
                                    <!-- Título do bloco de segurança -->
                                    <h4 style="font-size:0.9rem; font-weight:700; color:var(--text-primary); margin-bottom:4px;">
                                        Gerar Senha Aleatória e Enviar ao E-mail
                                    </h4>
                                    <!-- Explicação da política de privacidade: admin nunca visualiza a senha -->
                                    <p style="font-size:0.78rem; color:var(--text-muted); margin-bottom:12px; line-height:1.45;">
                                        Gera uma senha aleatória temporária e envia o link de redefinição diretamente para o e-mail cadastrado da voluntária. Por segurança, o administrador não visualiza nem define a senha.
                                    </p>
                                    <!-- Formulário POST para disparar a ação redefinir_senha -->
                                    <form method="POST" action="editar_voluntario.php?id_inscricao=<?= $inscricao['id_inscricao'] ?>">
                                        <!-- Campo oculto definindo a ação redefinir_senha -->
                                        <input type="hidden" name="acao" value="redefinir_senha">
                                        <!-- Botão com caixa de confirmação JavaScript antes de enviar -->
                                        <button type="submit" class="btn-pill-wine"
                                                onclick="return confirm('Deseja gerar uma nova senha aleatória e enviar para o e-mail de <?= htmlspecialchars(addslashes($vol_user['nome'])) ?>?')"
                                                style="width:100%; justify-content:center; padding:10px; font-size:0.82rem;">
                                            Gerar Senha Aleatória e Enviar
                                        </button>
                                    </form>
                                </div>

                            <!-- Caso a voluntária ainda não tenha conta criada na tabela usuario -->
                            <?php else: ?>
                                <!-- Bloco centralizado convidando o admin a criar o acesso -->
                                <div style="text-align:center; padding:16px 8px;">
                                    <!-- Ícone ilustrativo de cadeado -->
                                    <div style="font-size:1.8rem; margin-bottom:8px;">🔒</div>
                                    <!-- Título informando ausência de acesso -->
                                    <h4 style="font-size:0.95rem; font-weight:700; color:var(--text-primary); margin-bottom:6px;">
                                        Acesso ainda não configurado
                                    </h4>
                                    <!-- Descrição orientativa -->
                                    <p style="font-size:0.8rem; color:var(--text-muted); line-height:1.5; margin-bottom:16px;">
                                        Este voluntário ainda não possui usuário e senha para acessar o painel restrito.
                                    </p>
                                    <!-- Formulário POST que executa a ação criar_acesso -->
                                    <form method="POST" action="editar_voluntario.php?id_inscricao=<?= $inscricao['id_inscricao'] ?>">
                                        <!-- Campo oculto informando criar_acesso -->
                                        <input type="hidden" name="acao" value="criar_acesso">
                                        <!-- Botão que cria a conta e envia o link de redefinição por e-mail -->
                                        <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:11px; font-size:0.85rem;">
                                            Criar Acesso e Senha
                                        </button>
                                    </form>
                                </div>
                            <!-- Fim da verificação de conta existente -->
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- CARTÃO LATERAL COM IMAGEM INSTITUCIONAL E DATA DA INSCRIÇÃO -->
                    <div class="admin-panel-card" style="overflow:hidden;">
                        <!-- Imagem decorativa do projeto Rede Valente -->
                        <img src="assets/img/mulheres-rede.jpg" alt="Rede Valente" style="width:100%; height:160px; object-fit:cover; display:block;">
                        <!-- Container com a data formatada -->
                        <div style="padding:16px;">
                            <!-- Rótulo superior -->
                            <div style="font-size:0.75rem; font-weight:700; text-transform:uppercase; color:var(--wine-primary); margin-bottom:4px;">
                                Data de Inscrição
                            </div>
                            <!-- Converte o timestamp do banco para o formato brasileiro dd/mm/aaaa às hh:mm -->
                            <div style="font-size:0.9rem; font-weight:600; color:var(--text-primary);">
                                <!-- Formata a data com date() e strtotime() -->
                                <?= date('d/m/Y \à\s H:i', strtotime($inscricao['criado_em'])) ?>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

        </main>
    </div>

    <!-- Scripts locais específicos desta página -->
    <script>
    // Função chamada ao trocar o estado (UF) para carregar as cidades correspondentes via API
    function carregarCidades(idEstado) {
        // Obtém a referência do elemento <select> de cidades pelo ID
        const selCidade = document.getElementById('sel_cidade');
        // Interrompe a função caso o elemento não seja encontrado na página
        if (!selCidade) return;

        // Exibe mensagem temporária de carregamento enquanto aguarda a resposta do servidor
        selCidade.innerHTML = '<option value="">Carregando cidades...</option>';

        // Faz uma requisição HTTP GET assíncrona para api_cidades.php passando o estado escolhido
        fetch('api_cidades.php?estado=' + encodeURIComponent(idEstado))
            // Converte o corpo da resposta HTTP para objeto JSON
            .then(res => res.json())
            // Processa a lista de cidades recebida do servidor
            .then(data => {
                // Reinicia o conteúdo do select com a opção padrão inicial
                selCidade.innerHTML = '<option value="">Selecione a cidade...</option>';
                // Percorre cada objeto de cidade retornado pelo JSON
                data.forEach(cid => {
                    // Cria um novo elemento HTML <option>
                    const opt = document.createElement('option');
                    // Define o valor da opção com o id_cidade do banco
                    opt.value = cid.id_cidade;
                    // Define o texto visível da opção com o nome da cidade
                    opt.textContent = cid.nome;
                    // Insere a nova opção dentro do <select> de cidades
                    selCidade.appendChild(opt);
                });
            })
            // Trata possíveis falhas de rede ou resposta inválida da API
            .catch(err => {
                // Orienta o usuário a utilizar o campo manual caso a busca automática falhe
                selCidade.innerHTML = '<option value="">Erro ao carregar (use o campo manual abaixo)</option>';
            });
    }

    // Função auxiliar para copiar o texto de um elemento (e-mail ou link) para a área de transferência
    function copiar(id, btn) {
        // Lê o texto do elemento alvo e remove espaços extras das pontas
        const txt = document.getElementById(id).textContent.trim();
        // Usa a API moderna do navegador para copiar o texto para o clipboard
        navigator.clipboard.writeText(txt).then(() => {
            // Guarda o texto original do botão ('Copiar')
            const orig = btn.textContent;
            // Altera o texto do botão para dar retorno visual imediato
            btn.textContent = 'Copiado!';
            // Muda a cor do botão para verde de confirmação
            btn.style.background = '#27ae60';
            // Após 2 segundos (2000 ms), restaura o texto e a cor originais do botão
            setTimeout(() => { btn.textContent = orig; btn.style.background = ''; }, 2000);
        });
    }
    </script>
    <!-- Carrega o script JavaScript global do sistema -->
    <script src="assets/js/main.js"></script>
</body>
</html>
