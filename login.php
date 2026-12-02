<?php
// Inicia a sessão apenas se ainda não houver uma sessão ativa (necessário para login e redirecionamentos)
if (session_status() === PHP_SESSION_NONE) session_start();
// Inclui o arquivo responsável pela conexão com o banco de dados ($conexao)
require_once "conecta.php";
// Define o conjunto de caracteres da conexão para utf8mb4 (suporta acentos e emojis)
mysqli_set_charset($conexao, "utf8mb4");
// Inclui o arquivo de funções de envio de e-mail e geração de tokens de senha
require_once "includes/email.php";

// Verifica se o usuário já está logado e não está aguardando definição de senha
if (isset($_SESSION["id_usuario"]) && isset($_SESSION["tipo"]) && empty($_SESSION["aguarda_senha"])) {
    // Redireciona o administrador para admin.php ou a voluntária para voluntario.php
    header("Location: " . ($_SESSION["tipo"] === "admin" ? "admin.php" : "voluntario.php"));
    // Encerra a execução do script imediatamente após o redirecionamento
    exit;
}

// Inicializa a variável que armazenará mensagens de erro para exibir na tela
$erro          = "";
// Inicializa a variável que armazenará mensagens de sucesso ou aviso
$msg           = "";
// Controla se a caixa de reenvio de link de criação de senha deve ser exibida
$mostrar_reenvio = false;
// Guarda o e-mail que será preenchido no formulário oculto de reenvio
$email_reenvio   = "";
// Armazena o link de acesso gerado em ambiente local (quando SMTP não está ativo)
$link_dev        = "";

// Lê o parâmetro 'msg' da URL (se existir) para mostrar feedback ao usuário
$msg_get = $_GET['msg'] ?? '';
// Se acabou de criar a senha pela primeira vez, define a mensagem de sucesso
if ($msg_get === 'senha_criada') {
    $msg = "Senha criada com sucesso! Faça login abaixo.";
// Se acabou de redefinir uma senha existente, define a mensagem correspondente
} elseif ($msg_get === 'senha_redefinida') {
    $msg = "Senha redefinida com sucesso! Faça login com sua nova senha.";
// Se tentou acessar uma área restrita sem permissão de admin, define o erro
} elseif ($msg_get === 'acesso_negado') {
    $erro = "Acesso restrito. Faça login com uma conta administrativa.";
}

// ── REENVIO DE LINK DE CRIAÇÃO DE SENHA ─────────────────────────────────────
// Verifica se o formulário enviado via POST pediu o reenvio do link
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && $_POST["action"] === "reenviar") {
    // Limpa espaços extras e converte o e-mail informado para letras minúsculas
    $email_r = strtolower(trim($_POST["email_reenvio"] ?? ""));
    // Só consulta o banco se o e-mail não estiver vazio
    if ($email_r) {
        // Prepara a consulta segura (Prepared Statement) para buscar a conta pelo e-mail
        $stmt = $conexao->prepare("SELECT id_usuario, nome, tipo, ativo, senha_definida FROM usuario WHERE LOWER(TRIM(email)) = ?");
        // Associa o parâmetro de texto ("s") ao marcador '?' da consulta SQL
        $stmt->bind_param("s", $email_r);
        // Executa a consulta no banco de dados
        $stmt->execute();
        // Obtém a linha encontrada como array associativo (ou null se não encontrar)
        $u = $stmt->get_result()->fetch_assoc();
        // Fecha o statement para liberar recursos da memória
        $stmt->close();

        // Confirma se é uma voluntária ativa que ainda não definiu senha própria
        if ($u && $u['tipo'] === 'voluntario' && $u['ativo'] == 1 && $u['senha_definida'] == 0) {
            // Gera um novo token temporário e salva o hash dele no banco de dados
            $token_raw = gerarTokenSenha($conexao, (int)$u['id_usuario']);
            // Tenta enviar o e-mail com o link para a voluntária criar a senha
            $resultado = enviarLinkCriarSenha($email_r, $u['nome'], $token_raw);
            // Se retornou true, o e-mail foi enviado com sucesso via SMTP
            if ($resultado === true) {
                $msg = "Link reenviado para $email_r. Verifique sua caixa de entrada.";
            } else {
                // Em ambiente local (modo dev), guarda a URL retornada para mostrar na tela
                $link_dev = $resultado;
                // Informa ao usuário que o link foi gerado em modo de desenvolvimento
                $msg = "Modo de desenvolvimento — copie o link abaixo e envie à voluntária:";
            }
        } else {
            // Caso a conta não exista ou já tenha senha definida, exibe mensagem de erro
            $erro = "E-mail não encontrado ou conta não elegível para reenvio.";
        }
    }
}

// ── LOGIN NORMAL ────────────────────────────────────────────────────────────
// Verifica se foi enviado o formulário principal de login (sem campo 'action')
if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_POST["action"])) {
    // Normaliza o e-mail digitado removendo espaços e convertendo para minúsculas
    $email = strtolower(trim($_POST["email"] ?? ""));
    // Remove espaços nas extremidades da senha digitada
    $senha = trim($_POST["senha"] ?? "");

    // Valida se ambos os campos obrigatórios foram preenchidos
    if (empty($email) || empty($senha)) {
        $erro = "Por favor, preencha o e-mail e a senha.";
    } else {
        // Prepara consulta SQL segura para buscar o usuário pelo e-mail informado
        $stmt = $conexao->prepare("SELECT * FROM usuario WHERE LOWER(TRIM(email)) = ?");
        // Vincula o e-mail digitado ao parâmetro da consulta
        $stmt->bind_param("s", $email);
        // Executa a busca no MySQL
        $stmt->execute();
        // Recupera os dados do usuário encontrado
        $usuario = $stmt->get_result()->fetch_assoc();
        // Fecha o statement após obter o resultado
        $stmt->close();

        // Se nenhum registro foi encontrado, informa que o e-mail não existe
        if (!$usuario) {
            $erro = "E-mail não cadastrado no sistema.";
        // Se a conta estiver desativada (ativo != 1), bloqueia o acesso
        } elseif ($usuario["ativo"] != 1) {
            $erro = "Esta conta de acesso está inativa. Entre em contato com a administração.";
        } else {
            // Flag que indica se a senha digitada confere com a armazenada no banco
            $senha_valida = false;

            // Primeiro verifica o padrão seguro atual (bcrypt/argon2 via password_verify)
            if (password_verify($senha, $usuario["senha"])) {
                $senha_valida = true;
            // Caso seja uma senha legada (texto puro, MD5 ou SHA1), valida e atualiza para hash moderno
            } elseif ($senha === $usuario["senha"] || md5($senha) === $usuario["senha"] || sha1($senha) === $usuario["senha"]) {
                // Marca a senha como válida
                $senha_valida = true;
                // Gera um novo hash seguro usando password_hash
                $novo_hash = password_hash($senha, PASSWORD_DEFAULT);
                // Prepara o UPDATE para substituir a senha antiga pelo hash seguro
                $up = $conexao->prepare("UPDATE usuario SET senha=? WHERE id_usuario=?");
                // Associa o novo hash (string) e o ID do usuário (inteiro)
                $up->bind_param("si", $novo_hash, $usuario["id_usuario"]);
                // Grava a senha atualizada no banco de dados
                $up->execute();
                // Fecha o statement de atualização
                $up->close();
            }

            // Se a senha foi validada com sucesso
            if ($senha_valida) {
                // Se for voluntária com senha temporária/pendente (senha_definida == 0), obriga a definir nova senha
                if ($usuario["tipo"] === "voluntario" && ($usuario["senha_definida"] ?? 1) == 0) {
                    // Gera um token de uso único (0 horas = uso imediato conforme função) para criar a senha
                    $token_raw = gerarTokenSenha($conexao, (int)$usuario["id_usuario"], 0);
                    // Redireciona diretamente para a tela de criação de senha com o token na URL
                    header("Location: criar_senha.php?token=" . urlencode($token_raw));
                    // Interrompe a execução após o redirecionamento
                    exit;
                } else {
                    // Salva os dados essenciais do usuário autenticado na sessão do PHP
                    $_SESSION["id_usuario"] = intval($usuario["id_usuario"]);
                    $_SESSION["nome"]       = $usuario["nome"];
                    $_SESSION["email"]      = $usuario["email"];
                    $_SESSION["tipo"]       = $usuario["tipo"];

                    // Redireciona conforme o perfil: admin vai para admin.php, voluntária para voluntario.php
                    header("Location: " . ($usuario["tipo"] === "admin" ? "admin.php" : "voluntario.php"));
                    // Finaliza o script após enviar o cabeçalho de redirecionamento
                    exit;
                }
            } else {
                // Se a senha não conferir, informa o erro sem revelar detalhes técnicos
                $erro = "Senha incorreta. Verifique os caracteres e tente novamente.";
            }
        }
    }
}
?>
<!-- Declara que este documento utiliza o padrão HTML5 -->
<!DOCTYPE html>
<!-- Define o elemento raiz da página com idioma português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho técnico da página (metadados, fontes e estilos) -->
<head>
    <!-- Define a codificação de caracteres como UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura a largura da página para se adaptar a celulares e computadores -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Acesso ao Painel — Rede Valente</title>
    <!-- Pré-conecta ao servidor de fontes do Google para acelerar o carregamento -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Pré-conecta ao domínio de arquivos estáticos das fontes com CORS -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Carrega as fontes Playfair Display (títulos) e Plus Jakarta Sans (textos) -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa a folha de estilos principal do sistema -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos CSS específicos da página de login -->
    <style>
        /* Configura o corpo da página para ocupar toda a altura da tela e distribuir topo, centro e rodapé */
        body {
            background-color: var(--bg-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        /* Barra superior da tela de login com espaçamento interno e alinhamento horizontal */
        .login-topbar {
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        /* Container que centraliza o cartão de login e limita sua largura máxima */
        .login-center-container {
            max-width: 440px;
            width: 100%;
            margin: auto;
            padding: 24px;
        }
        /* Cartão branco do formulário com borda suave, cantos arredondados e sombra leve */
        .login-card-box {
            background-color: #ffffff;
            border: 1px solid var(--border-soft);
            border-radius: var(--radius-card);
            padding: 44px 38px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }
        /* Centraliza o título e subtítulo no topo do cartão */
        .login-brand-header {
            text-align: center;
            margin-bottom: 28px;
        }
        /* Wrapper relativo para posicionar o botão de "olhinho" dentro do campo de senha */
        .pw-wrap {
            position: relative;
        }
        /* Adiciona espaço à direita no input para o texto da senha não sobrepor o ícone */
        .pw-wrap .form-input {
            padding-right: 44px;
        }
        /* Botão flutuante do ícone de mostrar/ocultar senha */
        .pw-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            color: var(--text-muted);
            line-height: 1;
            display: flex;
            align-items: center;
        }
        /* Altera a cor do ícone de olho ao passar o mouse */
        .pw-toggle:hover { color: var(--wine-primary, #7b2a3b); }
        /* Caixa amarela de aviso para reenvio do link de criação de senha */
        .reenvio-box {
            background: #fff8e1;
            border: 1px solid #ffc107;
            border-radius: 10px;
            padding: 16px;
            margin-top: 16px;
            font-size: 0.85rem;
        }
        /* Caixa verde exibida em ambiente local com o link clicável de acesso */
        .link-dev-box {
            background: #e8f5e9;
            border: 1px solid #4caf50;
            border-radius: 10px;
            padding: 14px;
            margin-top: 14px;
            font-size: 0.82rem;
            word-break: break-all;
        }
    </style>
</head>
<!-- Corpo visível da página -->
<body>

    <!-- Barra superior com logotipo da Rede Valente e botões de navegação/segurança -->
    <div class="login-topbar">
        <!-- Link do logotipo que leva de volta à página inicial -->
        <a href="index.php" class="brand-wrapper">
            <!-- Ícone vetorial (escudo) que representa acolhimento e proteção -->
            <div class="brand-icon-svg">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path></svg>
            </div>
            <!-- Bloco com o nome do projeto e o lema -->
            <div class="brand-text-block">
                <span class="brand-name" style="font-size:1.2rem;">Rede Valente</span>
                <span class="brand-motto" style="font-size:0.6rem;">Acolher e Fortalecer</span>
            </div>
        </a>

        <!-- Botões à direita: voltar ao site público e botão de saída rápida de emergência -->
        <div style="display:flex; gap:10px; align-items:center;">
            <!-- Link estilizado para retornar ao site principal -->
            <a href="index.php" class="btn-pill-cream" style="font-size:0.82rem; padding:8px 16px;">&larr; Voltar ao Site</a>
            <!-- Botão de saída rápida controlado pelo JavaScript global (main.js) -->
            <button type="button" class="btn-pill-quick-exit js-quick-exit">Saída rápida</button>
        </div>
    </div>

    <!-- Área central que abriga o formulário de autenticação -->
    <div class="login-center-container">
        <!-- Cartão principal de login -->
        <div class="login-card-box">
            <!-- Título e descrição do painel -->
            <div class="login-brand-header">
                <h1 style="font-family:var(--font-serif); font-size:1.9rem; font-weight:800; color:var(--text-primary); margin-bottom:6px;">Acesso ao Sistema</h1>
                <p style="font-size:0.86rem; color:var(--text-muted);">Painel Administrativo e Área de Voluntárias</p>
            </div>

            <!-- Exibe alerta verde se houver alguma mensagem de sucesso ou orientação -->
            <?php if ($msg): ?>
                <div style="background-color:#e8f5e9; border:1px solid #a5d6a7; color:#1b5e20; padding:12px 14px; border-radius:10px; font-size:0.85rem; font-weight:600; margin-bottom:20px;">
                    <!-- htmlspecialchars protege contra XSS convertendo caracteres especiais em HTML seguro -->
                    <?= htmlspecialchars($msg) ?>
                </div>
            <?php endif; ?>

            <!-- Exibe o link gerado em modo de desenvolvimento quando disponível -->
            <?php if ($link_dev): ?>
                <div class="link-dev-box">
                    <strong>🔗 Link para criar senha:</strong><br>
                    <!-- Abre o link de criação de senha em uma nova aba de forma segura -->
                    <a href="<?= htmlspecialchars($link_dev) ?>" target="_blank"><?= htmlspecialchars($link_dev) ?></a>
                </div>
            <?php endif; ?>

            <!-- Exibe alerta vermelho se houver mensagem de erro de autenticação -->
            <?php if ($erro): ?>
                <div style="background-color:#fde8e8; border:1px solid #f8b4b4; color:#9b1c1c; padding:12px 14px; border-radius:10px; font-size:0.85rem; font-weight:600; margin-bottom:20px;">
                    <!-- Escapa o texto do erro para exibição segura no navegador -->
                    <?= htmlspecialchars($erro) ?>
                </div>
            <?php endif; ?>

            <!-- Exibe formulário de reenvio de link caso a flag $mostrar_reenvio esteja ativa -->
            <?php if ($mostrar_reenvio): ?>
                <div class="reenvio-box">
                    <p style="margin-bottom:12px; color:#5d4037;">Não recebeu o link? Clique abaixo para reenviar.</p>
                    <!-- Envia via POST os campos ocultos para acionar o bloco de reenvio no PHP -->
                    <form method="POST" action="login.php">
                        <!-- Identifica a ação de reenvio para o PHP diferenciar do login normal -->
                        <input type="hidden" name="action" value="reenviar">
                        <!-- Envia o e-mail da voluntária de forma segura -->
                        <input type="hidden" name="email_reenvio" value="<?= htmlspecialchars($email_reenvio) ?>">
                        <!-- Botão que dispara o reenvio -->
                        <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:10px; font-size:0.88rem;">
                            📧 Reenviar link de criação de senha
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Formulário principal de login (envia e-mail e senha via método POST) -->
            <form method="POST" action="login.php">
                <!-- Campo de entrada para o e-mail cadastrado -->
                <div class="form-field">
                    <label class="form-label" for="login-email">E-mail Cadastrado</label>
                    <!-- Mantém o e-mail digitado anteriormente em caso de erro de senha -->
                    <input type="email" id="login-email" name="email" class="form-input" required placeholder="seu@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <!-- Campo de entrada para a senha com atalho para recuperação -->
                <div class="form-field" style="margin-bottom:24px;">
                    <!-- Linha com o rótulo "Senha de Acesso" e o link "Esqueceu a senha?" -->
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <label class="form-label" for="login-pass" style="margin-bottom:0;">Senha de Acesso</label>
                        <!-- Direciona para a tela de recuperação de senha -->
                        <a href="esqueci_senha.php" style="font-size:0.8rem; color:var(--wine-primary, #7b2a3b); text-decoration:none; font-weight:600;">Esqueceu a senha?</a>
                    </div>
                    <!-- Container relativo para agrupar o input da senha e o botão de olho -->
                    <div class="pw-wrap">
                        <!-- Campo de senha mascarada por padrão -->
                        <input type="password" id="login-pass" name="senha" class="form-input" required placeholder="Sua senha secreta">
                        <!-- Botão que alterna entre mostrar e ocultar os caracteres da senha -->
                        <button type="button" class="pw-toggle" onclick="togglePw('login-pass', this)" aria-label="Mostrar/ocultar senha">
                            <!-- Ícone de olho aberto (visível quando a senha está oculta) -->
                            <svg class="eye-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <!-- Ícone de olho cortado (exibido quando a senha está visível) -->
                            <svg class="eye-off-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                                <line x1="1" y1="1" x2="23" y2="23"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Botão principal de envio do formulário -->
                <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:13px; font-size:0.95rem;">
                    Entrar no Painel &rarr;
                </button>
            </form>

            <!-- Nota informativa reforçando que mulheres em busca de ajuda não precisam fazer login -->
            <div style="margin-top:24px; padding-top:20px; border-top:1px solid var(--border-soft); text-align:center; font-size:0.8rem; color:var(--text-muted);">
                Acesso livre para mulheres: informações e canais de ajuda não requerem cadastro.
            </div>
        </div>
    </div>

    <!-- Rodapé simples com o ano atual dinâmico gerado pelo PHP -->
    <div style="text-align:center; padding:20px; font-size:0.75rem; color:var(--text-muted);">
        &copy; <?= date('Y') ?> Rede Valente. Projeto acadêmico de acolhimento e proteção.
    </div>

    <!-- Carrega o script principal do sistema (inclui a função do botão Saída Rápida) -->
    <script src="assets/js/main.js"></script>
    <!-- Script local para alternar a visualização da senha -->
    <script>
    // Alterna o tipo do campo entre 'password' e 'text' e troca o ícone do olho
    function togglePw(inputId, btn) {
        // Localiza o campo de senha pelo ID recebido
        var inp = document.getElementById(inputId);
        // Verifica se o campo está atualmente ocultando a senha
        var isHidden = inp.type === 'password';
        // Troca o tipo para texto se estava oculto, ou volta para password se estava visível
        inp.type = isHidden ? 'text' : 'password';
        // Oculta o ícone de olho aberto quando a senha fica visível
        btn.querySelector('.eye-icon').style.display    = isHidden ? 'none'  : '';
        // Exibe o ícone de olho cortado quando a senha fica visível
        btn.querySelector('.eye-off-icon').style.display = isHidden ? ''     : 'none';
    }
    </script>
</body>
</html>
