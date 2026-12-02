<?php
// Inicia a sessão caso ainda não esteja iniciada
if (session_status() === PHP_SESSION_NONE) session_start();
// Conecta ao banco de dados MySQL ($conexao)
require_once "conecta.php";
// Configura a codificação da conexão para utf8mb4
mysqli_set_charset($conexao, "utf8mb4");
// Carrega as funções de geração de token e envio de e-mail
require_once "includes/email.php";

// Se o usuário já estiver autenticado, redireciona direto para o seu painel
if (isset($_SESSION["id_usuario"]) && isset($_SESSION["tipo"])) {
    // Envia administradores para admin.php e voluntárias para voluntario.php
    header("Location: " . ($_SESSION["tipo"] === "admin" ? "admin.php" : "voluntario.php"));
    // Encerra a execução após o redirecionamento
    exit;
}

// Inicializa variáveis de controle de mensagens e estado da tela
$erro     = "";
$msg      = "";
$link_dev = "";
$sucesso  = false;

// Processa o pedido de recuperação quando o formulário é enviado via POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Normaliza o e-mail informado removendo espaços e convertendo para minúsculas
    $email = strtolower(trim($_POST["email"] ?? ""));

    // Verifica se o campo de e-mail foi preenchido
    if (empty($email)) {
        $erro = "Por favor, informe o seu e-mail cadastrado.";
    } else {
        // Prepara consulta segura para localizar o usuário pelo e-mail
        $stmt = $conexao->prepare("SELECT id_usuario, nome, email, ativo, tipo FROM usuario WHERE LOWER(TRIM(email)) = ?");
        // Vincula o e-mail (string) ao parâmetro '?' da consulta
        $stmt->bind_param("s", $email);
        // Executa a consulta SQL
        $stmt->execute();
        // Extrai os dados do usuário encontrado
        $usuario = $stmt->get_result()->fetch_assoc();
        // Fecha o statement para liberar recursos
        $stmt->close();

        // Se o e-mail não existir no banco de dados, informa o erro
        if (!$usuario) {
            $erro = "E-mail não encontrado em nosso cadastro.";
        // Se a conta estiver desativada, impede a recuperação de senha
        } elseif ($usuario["ativo"] != 1) {
            $erro = "Esta conta de acesso está inativa. Entre em contato com a administração.";
        } else {
            // Gera um token aleatório seguro e grava seu hash SHA-256 com validade no banco
            $token_raw = gerarTokenSenha($conexao, (int)$usuario["id_usuario"]);
            // Tenta enviar o e-mail de recuperação com o link contendo o token
            $resultado = enviarLinkRecuperacao($usuario["email"], $usuario["nome"], $token_raw);

            // Se o envio via SMTP funcionou (retornou true)
            if ($resultado === true) {
                // Marca o envio como concluído para ocultar o formulário
                $sucesso = true;
                // Monta a mensagem de confirmação escapando o e-mail com htmlspecialchars
                $msg = "Enviamos o link de redefinição para <strong>" . htmlspecialchars($usuario["email"]) . "</strong>.<br>Verifique sua caixa de entrada e pasta de spam (válido por 24 horas).";
            } else {
                // Em ambiente local sem SMTP, guarda a URL gerada para exibição direta na tela
                $link_dev = $resultado;
                // Marca como sucesso e orienta o uso do link local
                $sucesso = true;
                $msg = "Link de redefinição gerado com sucesso! Em ambiente local (sem servidor de e-mail), use o link abaixo:";
            }
        }
    }
}
?>
<!-- Define o documento como HTML5 -->
<!DOCTYPE html>
<!-- Raiz da página em português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho da página com metadados e estilos -->
<head>
    <!-- Define o padrão de caracteres UTF-8 -->
    <meta charset="UTF-8">
    <!-- Garante responsividade em dispositivos móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Recuperar Senha — Rede Valente</title>
    <!-- Pré-conexão com o Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes tipográficas do projeto -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa o CSS global da aplicação -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos específicos da tela de recuperação de senha -->
    <style>
        /* Faz o corpo ocupar 100% da altura da janela e alinha topo, conteúdo e rodapé */
        body {
            background-color: var(--bg-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        /* Barra superior com espaçamento interno e alinhamento entre os elementos */
        .login-topbar {
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        /* Container que centraliza o card na tela */
        .login-center-container {
            max-width: 440px;
            width: 100%;
            margin: auto;
            padding: 24px;
        }
        /* Cartão branco com borda sutil e sombra suave */
        .login-card-box {
            background-color: #ffffff;
            border: 1px solid var(--border-soft);
            border-radius: var(--radius-card);
            padding: 44px 38px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }
        /* Centraliza o cabeçalho do formulário */
        .login-brand-header {
            text-align: center;
            margin-bottom: 24px;
        }
        /* Caixa verde que mostra o link direto em ambiente de desenvolvimento local */
        .link-dev-box {
            background: #e8f5e9;
            border: 1px solid #4caf50;
            border-radius: 10px;
            padding: 14px;
            margin-top: 14px;
            margin-bottom: 20px;
            font-size: 0.82rem;
            word-break: break-all;
        }
    </style>
</head>
<!-- Corpo da página -->
<body>

    <!-- Barra superior com marca e botões de retorno e saída rápida -->
    <div class="login-topbar">
        <!-- Logotipo clicável que leva à página inicial -->
        <a href="index.php" class="brand-wrapper">
            <!-- Escudo vetorial da Rede Valente -->
            <div class="brand-icon-svg">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path></svg>
            </div>
            <!-- Nome e slogan da marca -->
            <div class="brand-text-block">
                <span class="brand-name" style="font-size:1.2rem;">Rede Valente</span>
                <span class="brand-motto" style="font-size:0.6rem;">Acolher e Fortalecer</span>
            </div>
        </a>

        <!-- Botões de navegação no canto direito -->
        <div style="display:flex; gap:10px; align-items:center;">
            <!-- Link para retornar ao login -->
            <a href="login.php" class="btn-pill-cream" style="font-size:0.82rem; padding:8px 16px;">&larr; Voltar ao Login</a>
            <!-- Botão de saída rápida de emergência -->
            <button type="button" class="btn-pill-quick-exit js-quick-exit">Saída rápida</button>
        </div>
    </div>

    <!-- Container central com o cartão de recuperação -->
    <div class="login-center-container">
        <div class="login-card-box">
            <!-- Título e instruções para o usuário -->
            <div class="login-brand-header">
                <h1 style="font-family:var(--font-serif); font-size:1.85rem; font-weight:800; color:var(--text-primary); margin-bottom:6px;">Recuperar Senha</h1>
                <p style="font-size:0.86rem; color:var(--text-muted);">
                    Digite seu e-mail cadastrado (voluntária ou administradora) para receber as instruções de redefinição.
                </p>
            </div>

            <!-- Exibe mensagem verde de confirmação quando o link é gerado ou enviado -->
            <?php if ($msg): ?>
                <div style="background-color:#e8f5e9; border:1px solid #a5d6a7; color:#1b5e20; padding:14px; border-radius:10px; font-size:0.86rem; font-weight:500; line-height:1.5; margin-bottom:20px;">
                    <!-- O conteúdo de $msg já teve o e-mail escapado com htmlspecialchars no PHP -->
                    <?= $msg ?>
                </div>
            <?php endif; ?>

            <!-- Exibe o link direto na tela apenas quando está em modo de desenvolvimento local -->
            <?php if ($link_dev): ?>
                <div class="link-dev-box">
                    <strong style="color:#1b5e20;">🔗 Link direto de redefinição:</strong><br>
                    <a href="<?= htmlspecialchars($link_dev) ?>" style="color:#1b5e20; font-weight:600;"><?= htmlspecialchars($link_dev) ?></a>
                </div>
            <?php endif; ?>

            <!-- Exibe alerta vermelho caso o e-mail não exista, esteja vazio ou inativo -->
            <?php if ($erro): ?>
                <div style="background-color:#fde8e8; border:1px solid #f8b4b4; color:#9b1c1c; padding:12px 14px; border-radius:10px; font-size:0.85rem; font-weight:600; margin-bottom:20px;">
                    <?= htmlspecialchars($erro) ?>
                </div>
            <?php endif; ?>

            <!-- Mostra o formulário antes do envio ou mantém visível em modo dev -->
            <?php if (!$sucesso || !empty($link_dev)): ?>
                <!-- Envia o e-mail para o próprio arquivo esqueci_senha.php via POST -->
                <form method="POST" action="esqueci_senha.php">
                    <!-- Campo de e-mail cadastrado -->
                    <div class="form-field" style="margin-bottom:22px;">
                        <label class="form-label" for="recup-email">E-mail Cadastrado</label>
                        <input type="email" id="recup-email" name="email" class="form-input" required placeholder="seu@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>

                    <!-- Botão de envio para gerar o link de redefinição -->
                    <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:13px; font-size:0.95rem;">
                        Enviar Link de Redefinição &rarr;
                    </button>
                </form>
            <?php endif; ?>

            <!-- Rodapé interno do cartão com link de volta ao login -->
            <div style="margin-top:24px; padding-top:20px; border-top:1px solid var(--border-soft); text-align:center; font-size:0.85rem;">
                <a href="login.php" style="color:var(--wine-primary, #7b2a3b); font-weight:600; text-decoration:none;">
                    &larr; Lembrou da senha? Fazer Login
                </a>
            </div>
        </div>
    </div>

    <!-- Rodapé institucional com ano dinâmico -->
    <div style="text-align:center; padding:20px; font-size:0.75rem; color:var(--text-muted);">
        &copy; <?= date('Y') ?> Rede Valente. Projeto acadêmico de acolhimento e proteção.
    </div>

    <!-- Importa o script global do site -->
    <script src="assets/js/main.js"></script>
</body>
</html>
