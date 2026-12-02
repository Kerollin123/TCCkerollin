<?php
// Inicia ou retoma a sessão do usuário no servidor
session_start();
// Inclui o arquivo de conexão com o banco de dados apenas uma vez
require_once "conecta.php";
// Configura a conexão MySQL para suportar acentuação completa (utf8mb4)
mysqli_set_charset($conexao, "utf8mb4");

// Inicializa a variável que guardará a mensagem de retorno para o formulário
$mensagem = "";
// Inicializa o tipo da mensagem ("sucesso" ou "erro") para estilização visual
$tipo_msg = "";

// Verifica se o formulário foi enviado usando o método HTTP POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Obtém o nome completo enviado no formulário removendo espaços nas pontas
    $nome = trim($_POST["nome"] ?? "");
    // Obtém o e-mail enviado no formulário removendo espaços nas pontas
    $email = trim($_POST["email"] ?? "");
    // Obtém a senha digitada (mantendo eventuais espaços intencionais)
    $senha = $_POST["senha"] ?? "";
    // Obtém a confirmação da senha digitada pelo usuário
    $confirmar = $_POST["confirmar_senha"] ?? "";

    // Valida se algum dos campos obrigatórios ficou vazio
    if (empty($nome) || empty($email) || empty($senha)) {
        // Define a mensagem e o tipo de erro para exibição na tela
        $mensagem = "Preencha todos os campos obrigatórios!";
        $tipo_msg = "erro";
    // Valida se a senha e a confirmação são idênticas
    } elseif ($senha !== $confirmar) {
        // Informa ao usuário que as senhas digitadas não conferem
        $mensagem = "As senhas informadas não coincidem!";
        $tipo_msg = "erro";
    } else {
        // Prepara uma consulta para verificar se o e-mail já está cadastrado no banco
        $stmt_check = mysqli_prepare($conexao, "SELECT id_usuario FROM usuario WHERE email=?");
        // Vincula o e-mail como string ("s") ao marcador "?" da consulta
        mysqli_stmt_bind_param($stmt_check, "s", $email);
        // Executa a consulta de verificação no banco de dados
        mysqli_stmt_execute($stmt_check);
        // Obtém o resultado da busca pelo e-mail
        $existe = mysqli_stmt_get_result($stmt_check);

        // Se encontrou algum registro, significa que o e-mail já existe
        if (mysqli_num_rows($existe) > 0) {
            // Define a mensagem avisando sobre a duplicidade de e-mail
            $mensagem = "Este e-mail já está cadastrado no sistema!";
            $tipo_msg = "erro";
        } else {
            // Gera um hash seguro da senha usando o algoritmo padrão atual do PHP
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            // Prepara o comando INSERT para criar o usuário voluntário já ativo (ativo = 1)
            $stmt_ins = mysqli_prepare($conexao, "INSERT INTO usuario (nome, email, senha, tipo, ativo) VALUES (?, ?, ?, 'voluntario', 1)");
            // Vincula nome, e-mail e hash da senha como strings ("sss")
            mysqli_stmt_bind_param($stmt_ins, "sss", $nome, $email, $hash);

            // Executa a inserção e verifica se o cadastro foi salvo com sucesso
            if (mysqli_stmt_execute($stmt_ins)) {
                // Define a mensagem positiva confirmando o cadastro
                $mensagem = "Cadastro realizado com sucesso! Você já pode fazer login na Rede Valente.";
                $tipo_msg = "sucesso";
            } else {
                // Define mensagem genérica caso ocorra falha ao gravar no banco
                $mensagem = "Erro ao cadastrar. Tente novamente.";
                $tipo_msg = "erro";
            }
        }
    }
}
?>
<!-- Define o tipo do documento como HTML5 -->
<!DOCTYPE html>
<!-- Abre o elemento raiz HTML definindo o idioma como português do Brasil -->
<html lang="pt-BR">
<!-- Cabeçalho da página com metadados, fontes e estilos -->
<head>
    <!-- Define a codificação de caracteres como UTF-8 -->
    <meta charset="UTF-8">
    <!-- Configura a responsividade da página para dispositivos móveis -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Cadastro de Acesso — Rede Valente</title>
    <!-- Pré-conexão com os servidores do Google Fonts para carregar fontes mais rápido -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa as fontes Playfair Display e Plus Jakarta Sans -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Importa a folha de estilos principal do projeto -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Estilos específicos da página de cadastro -->
    <style>
        /* Faz o corpo ocupar toda a altura da tela organizando topo, card e rodapé em coluna */
        body {
            background-color: var(--bg-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        /* Barra superior com logotipo à esquerda e botões à direita */
        .signup-topbar {
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        /* Contêiner centralizado com largura máxima para o cartão de cadastro */
        .signup-center-container {
            max-width: 480px;
            width: 100%;
            margin: auto;
            padding: 24px;
        }
        /* Cartão branco com borda suave e sombra para destacar o formulário */
        .signup-card-box {
            background-color: #ffffff;
            border: 1px solid var(--border-soft);
            border-radius: var(--radius-card);
            padding: 44px 38px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }
        /* Centraliza o título e subtítulo no topo do cartão */
        .signup-brand-header {
            text-align: center;
            margin-bottom: 28px;
        }
    </style>
</head>
<!-- Corpo visível da página -->
<body>

    <!-- Barra superior de navegação e botão de saída rápida -->
    <div class="signup-topbar">
        <!-- Link da marca levando de volta à página inicial -->
        <a href="index.php" class="brand-wrapper">
            <!-- Ícone vetorial em forma de escudo representando proteção -->
            <div class="brand-icon-svg">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path></svg>
            </div>
            <!-- Bloco de texto com o nome e lema do projeto -->
            <div class="brand-text-block">
                <span class="brand-name" style="font-size:1.2rem;">Rede Valente</span>
                <span class="brand-motto" style="font-size:0.6rem;">Acolher e Fortalecer</span>
            </div>
        </a>

        <!-- Grupo de ações rápidas no canto direito da barra -->
        <div style="display:flex; gap:10px; align-items:center;">
            <!-- Botão para retornar ao site principal -->
            <a href="index.php" class="btn-pill-cream" style="font-size:0.82rem; padding:8px 16px;">&larr; Voltar ao Site</a>
            <!-- Botão de saída rápida controlado pelo JavaScript em main.js -->
            <button type="button" class="btn-pill-quick-exit js-quick-exit">Saída rápida</button>
        </div>
    </div>

    <!-- Área central que envolve o cartão do formulário -->
    <div class="signup-center-container">
        <!-- Cartão principal do cadastro -->
        <div class="signup-card-box">
            <!-- Cabeçalho interno do cartão -->
            <div class="signup-brand-header">
                <h1 style="font-family:var(--font-serif); font-size:1.8rem; font-weight:800; color:var(--text-primary); margin-bottom:6px;">Criar Conta de Acesso</h1>
                <p style="font-size:0.86rem; color:var(--text-muted);">Acesso à área interna da comunidade de voluntárias</p>
            </div>

            <?php // Exibe a caixa de aviso caso exista alguma mensagem de sucesso ou erro ?>
            <?php if ($mensagem): ?>
                <!-- Caixa de alerta com cores verdes para sucesso e vermelhas para erro -->
                <div style="background-color:<?= $tipo_msg === 'sucesso' ? '#d7f0e3' : '#fde8e8' ?>; color:<?= $tipo_msg === 'sucesso' ? '#155738' : '#9b1c1c' ?>; padding:12px 14px; border-radius:10px; font-size:0.85rem; font-weight:600; margin-bottom:20px;">
                    <?= // Escapa caracteres HTML da mensagem para evitar XSS
                        htmlspecialchars($mensagem) ?>
                </div>
            <?php endif; ?>

            <!-- Formulário enviado via POST para o próprio arquivo cadastro.php -->
            <form method="POST" action="cadastro.php">
                <!-- Campo para o nome completo da usuária -->
                <div class="form-field">
                    <label class="form-label">Nome Completo</label>
                    <input type="text" name="nome" class="form-input" required placeholder="Seu nome" value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>">
                </div>

                <!-- Campo para o endereço de e-mail -->
                <div class="form-field">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" class="form-input" required placeholder="seu@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <!-- Grade de duas colunas para senha e confirmação -->
                <div class="form-grid-2col">
                    <!-- Campo de senha -->
                    <div class="form-field">
                        <label class="form-label">Senha</label>
                        <input type="password" name="senha" class="form-input" required placeholder="Mínimo 6 dígitos">
                    </div>
                    <!-- Campo de confirmação da senha -->
                    <div class="form-field">
                        <label class="form-label">Confirmar Senha</label>
                        <input type="password" name="confirmar_senha" class="form-input" required placeholder="Repita a senha">
                    </div>
                </div>

                <!-- Botão de envio do formulário -->
                <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:13px; font-size:0.95rem; margin-top:8px;">
                    Concluir Cadastro &rarr;
                </button>
            </form>

            <!-- Rodapé do cartão com link para quem já tem conta -->
            <div style="margin-top:24px; padding-top:20px; border-top:1px solid var(--border-soft); text-align:center; font-size:0.85rem; color:var(--text-muted);">
                Já possui uma conta cadastrada? <a href="login.php" style="color:var(--wine-primary); font-weight:700;">Acessar o Login</a>
            </div>
        </div>
    </div>

    <!-- Rodapé da página com o ano atual dinâmico -->
    <div style="text-align:center; padding:20px; font-size:0.75rem; color:var(--text-muted);">
        &copy; <?= date('Y') ?> Rede Valente. Projeto acadêmico de acolhimento e proteção.
    </div>

    <!-- Script principal com comportamentos globais (como o botão de saída rápida) -->
    <script src="assets/js/main.js"></script>
</body>
</html>
