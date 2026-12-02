<?php
// Inicia a sessão PHP apenas se ainda não houver uma sessão ativa
if (session_status() === PHP_SESSION_NONE) session_start();
// Importa a conexão com o banco de dados MySQL
require_once "conecta.php";
// Garante codificação UTF-8 para acentos na comunicação com o banco
mysqli_set_charset($conexao, "utf8mb4");

// Função auxiliar para validar um token puro buscando seu hash SHA-256 ainda dentro do prazo
function buscarUsuarioPorToken(mysqli $conn, string $token_puro): ?array {
    // Se o token vier vazio, já retorna nulo sem consultar o banco
    if ($token_puro === '') return null;
    // Gera o hash SHA-256 do token (no banco não guardamos o token puro por segurança)
    $token_hash = hash('sha256', $token_puro);
    // Busca o usuário cujo token bata e cuja data de expiração ainda seja futura
    $stmt = $conn->prepare("SELECT id_usuario, nome, email, tipo, senha_definida FROM usuario WHERE token_senha = ? AND token_expira > NOW() LIMIT 1");
    // Vincula o hash do token como string ('s')
    $stmt->bind_param('s', $token_hash);
    // Executa a consulta preparada
    $stmt->execute();
    // Obtém o registro encontrado (ou null se inválido/expirado)
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    // Fecha a consulta preparada
    $stmt->close();
    return $user;
}

// Inicializa variáveis de erro e lê o token enviado pela URL (?token=...)
$erro    = "";
$token   = trim($_GET['token'] ?? '');
// Valida o token recebido na URL
$usuario = buscarUsuarioPorToken($conexao, $token);

// Se o token não existir ou tiver expirado, prepara mensagem fatal para esconder o formulário
if (!$usuario) {
    $erro_fatal = "Link inválido ou expirado. Solicite um novo link de acesso ou redefinição de senha.";
}

// Processa o envio da nova senha quando o formulário é submetido via POST
if (!isset($erro_fatal) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Lê os campos digitados pela pessoa
    $nova_senha   = $_POST['nova_senha']      ?? '';
    $confirmar    = $_POST['confirmar_senha'] ?? '';
    $token_post   = trim($_POST['token']      ?? '');
    // Revalida o token enviado no POST para evitar fraudes ou tokens já usados
    $usuario_post = buscarUsuarioPorToken($conexao, $token_post);

    // Verifica validade do token e regras mínimas da nova senha
    if (!$usuario_post) {
        $erro = "Token expirado ou já utilizado. Solicite um novo link.";
    } elseif (strlen($nova_senha) < 8 || !preg_match('/[A-Z]/', $nova_senha)) {
        $erro = "A senha deve ter no mínimo 8 caracteres e 1 letra maiúscula.";
    } elseif ($nova_senha !== $confirmar) {
        $erro = "As senhas não coincidem.";
    } else {
        // Criptografa a senha com algoritmo seguro bcrypt (PASSWORD_DEFAULT)
        $hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        // Salva a nova senha, marca senha_definida=1 e apaga o token usado (uso único)
        $up = $conexao->prepare("UPDATE usuario SET senha=?, senha_definida=1, token_senha=NULL, token_expira=NULL WHERE id_usuario=?");
        $up->bind_param('si', $hash, $usuario_post['id_usuario']);
        // Se salvou com sucesso, redireciona para o login com aviso apropriado
        if ($up->execute()) {
            $up->close();
            $redirect_msg = (!empty($usuario_post['senha_definida'])) ? 'senha_redefinida' : 'senha_criada';
            header("Location: login.php?msg=" . $redirect_msg);
            exit;
        }
        // Caso dê erro no banco, guarda mensagem amigável e fecha a query
        $erro = "Erro ao salvar senha: " . $conexao->error;
        $up->close();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Define codificação UTF-8 e responsividade mobile -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título muda dinamicamente entre "Redefinir Senha" e "Criar Senha" -->
    <title><?= (!empty($usuario['senha_definida'])) ? 'Redefinir Senha' : 'Criar Senha' ?> — Rede Valente</title>
    <!-- Carrega fontes Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Folha de estilos global do sistema -->
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Centraliza verticalmente o cartão de criação/redefinição de senha na tela */
        body { background-color: var(--bg-main); min-height: 100vh; display: flex; flex-direction: column; justify-content: space-between; }
        /* Barra superior com logotipo e botão de saída rápida */
        .login-topbar { padding: 20px 40px; display: flex; justify-content: space-between; align-items: center; }
        /* Container central com largura máxima de 440px */
        .login-center-container { max-width: 440px; width: 100%; margin: auto; padding: 24px; }
        /* Cartão branco com borda suave e sombra discreta */
        .login-card-box { background-color: #ffffff; border: 1px solid var(--border-soft); border-radius: var(--radius-card); padding: 44px 38px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05); }
        /* Cabeçalho centralizado do formulário */
        .login-brand-header { text-align: center; margin-bottom: 28px; }
        /* Wrapper relativo para posicionar o botão de olhinho dentro do input de senha */
        .pw-wrap { position: relative; }
        .pw-wrap .form-input { padding-right: 44px; }
        /* Botão do olhinho para mostrar/ocultar a senha */
        .pw-toggle { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; padding: 4px; color: var(--text-muted); line-height: 1; display: flex; align-items: center; }
        .pw-toggle:hover { color: var(--wine-primary, #7b2a3b); }
        /* Lista interativa com os requisitos da senha */
        .pw-rules { list-style: none; padding: 0; margin: 6px 0 20px 2px; font-size: 0.8rem; line-height: 1.9; }
        .pw-rules li { display: flex; align-items: center; gap: 7px; color: var(--text-muted); transition: color .2s; }
        .pw-rules li.ok  { color: #15803d; font-weight: 600; }
        .pw-rules li.bad { color: #9b1c1c; }
    </style>
</head>
<body>

    <!-- Cabeçalho superior com marca Rede Valente e botão de emergência -->
    <div class="login-topbar">
        <div class="brand-wrapper">
            <div class="brand-icon-svg">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path></svg>
            </div>
            <div class="brand-text-block">
                <span class="brand-name" style="font-size:1.2rem;">Rede Valente</span>
                <span class="brand-motto" style="font-size:0.6rem;">Acolher e Fortalecer</span>
            </div>
        </div>
        <!-- Botão de Saída Rápida para proteção da usuária -->
        <button type="button" class="btn-pill-quick-exit js-quick-exit">Saída rápida</button>
    </div>

    <!-- Área central com o cartão do formulário -->
    <div class="login-center-container">
        <div class="login-card-box">
            <div class="login-brand-header">
                <!-- Título principal conforme o estado da conta -->
                <h1 style="font-family:var(--font-serif); font-size:1.75rem; font-weight:800; color:var(--text-primary); margin-bottom:6px;">
                    <?= (!empty($usuario['senha_definida'])) ? 'Redefinir sua Senha' : 'Criar sua Senha' ?>
                </h1>
                <!-- Saudação personalizada com o nome da voluntária -->
                <p style="font-size:0.86rem; color:var(--text-muted);">
                    <?php if (isset($erro_fatal)): ?>
                        Acesso inválido
                    <?php else: ?>
                        Olá, <strong><?= htmlspecialchars($usuario['nome']) ?></strong>!
                    <?php endif; ?>
                </p>
            </div>

            <!-- Caso o link seja inválido ou expirado, exibe aviso e link para solicitar novo -->
            <?php if (isset($erro_fatal)): ?>
                <div style="background:#fde8e8; border:1px solid #f8b4b4; color:#9b1c1c; padding:14px; border-radius:10px; font-size:0.88rem; font-weight:600; text-align:center;">
                    <?= htmlspecialchars($erro_fatal) ?>
                    <div style="margin-top:14px;">
                        <a href="esqueci_senha.php" class="btn-pill-wine" style="font-size:0.85rem; padding:8px 16px; display:inline-flex;">Solicitar novo link</a>
                    </div>
                </div>

            <?php else: ?>
                <!-- Exibe erro de validação se as senhas não baterem ou forem fracas -->
                <?php if ($erro): ?>
                    <div style="background:#fde8e8; border:1px solid #f8b4b4; color:#9b1c1c; padding:12px 14px; border-radius:10px; font-size:0.85rem; font-weight:600; margin-bottom:20px;">
                        <?= htmlspecialchars($erro) ?>
                    </div>
                <?php endif; ?>

                <!-- Formulário de cadastro da nova senha pessoal -->
                <form method="POST" action="criar_senha.php?token=<?= urlencode($token) ?>">
                    <!-- Envia o token de forma oculta para revalidação no servidor -->
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <!-- Campo da nova senha com botão de olhinho -->
                    <div class="form-field">
                        <label class="form-label" for="nova_senha">Nova Senha</label>
                        <div class="pw-wrap">
                            <input type="password" id="nova_senha" name="nova_senha" class="form-input" required placeholder="Mínimo 8 caracteres e 1 maiúscula" autocomplete="new-password">
                            <button type="button" class="pw-toggle" onclick="togglePw('nova_senha', this)" aria-label="Mostrar/ocultar senha">
                                <svg class="eye-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="eye-off-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Checklist visual em tempo real dos requisitos da senha -->
                    <ul class="pw-rules" id="pw-rules">
                        <li id="rule-len">○ Mínimo de 8 caracteres</li>
                        <li id="rule-upper">○ Pelo menos 1 letra maiúscula</li>
                    </ul>

                    <!-- Campo de confirmação para evitar erro de digitação -->
                    <div class="form-field" style="margin-bottom:8px;">
                        <label class="form-label" for="confirmar_senha">Confirmar Nova Senha</label>
                        <div class="pw-wrap">
                            <input type="password" id="confirmar_senha" name="confirmar_senha" class="form-input" required placeholder="Repita a senha" autocomplete="new-password">
                            <button type="button" class="pw-toggle" onclick="togglePw('confirmar_senha', this)" aria-label="Mostrar/ocultar senha">
                                <svg class="eye-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="eye-off-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Botão de envio para gravar a nova senha -->
                    <button type="submit" class="btn-pill-wine" style="width:100%; justify-content:center; padding:13px; font-size:0.95rem; margin-top:4px;">
                        <?= (!empty($usuario['senha_definida'])) ? 'Redefinir Senha e Acessar &rarr;' : 'Salvar Senha e Acessar &rarr;' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Rodapé discreto da página -->
    <div style="text-align:center; padding:20px; font-size:0.75rem; color:var(--text-muted);">
        &copy; <?= date('Y') ?> Rede Valente. Projeto acadêmico de acolhimento e proteção.
    </div>

    <!-- Script principal (ativa o botão Saída Rápida e atalho ESC) -->
    <script src="assets/js/main.js"></script>
    <script>
    // Alterna visibilidade da senha entre pontinhos (password) e texto visível (text)
    function togglePw(inputId, btn) {
        var inp = document.getElementById(inputId);
        var isHidden = inp.type === 'password';
        inp.type = isHidden ? 'text' : 'password';
        btn.querySelector('.eye-icon').style.display     = isHidden ? 'none' : '';
        btn.querySelector('.eye-off-icon').style.display = isHidden ? ''     : 'none';
    }

    // Atualiza o checklist visual cada vez que a pessoa digita uma letra na nova senha
    var inp = document.getElementById('nova_senha');
    if (inp) {
        inp.addEventListener('input', function () {
            var v = this.value;
            setRule('rule-len',   v.length >= 8);
            setRule('rule-upper', /[A-Z]/.test(v));
        });
    }

    // Muda cor e ícone (✔ ou ○) de um item do checklist
    function setRule(id, ok) {
        var li = document.getElementById(id);
        if (!li) return;
        li.classList.toggle('ok', ok);
        li.classList.toggle('bad', !ok && document.getElementById('nova_senha').value.length > 0);
        li.textContent = (ok ? '✔ ' : '○ ') + li.textContent.replace(/^[✔○] /, '');
    }

    // Impede envio do formulário no navegador se a senha não cumprir os requisitos mínimos
    var form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function (e) {
            var v = document.getElementById('nova_senha').value;
            if (v.length < 8 || !/[A-Z]/.test(v)) {
                e.preventDefault();
                alert('A senha deve ter no mínimo 8 caracteres e 1 letra maiúscula.');
                document.getElementById('nova_senha').focus();
            }
        });
    }
    </script>
</body>
</html>
