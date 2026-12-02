<?php
// Inicia a sessão para validar se quem acessa é o administrador
session_start();
// Carrega a conexão com o banco de dados MySQL
require_once "conecta.php";
// Garante codificação UTF-8 para acentos
mysqli_set_charset($conexao, "utf8mb4");
// Carrega as funções de geração de senha aleatória e envio por e-mail
require_once "includes/email.php";

// Bloqueia o acesso caso o usuário não esteja logado como administrador
if (!isset($_SESSION["id_usuario"]) || $_SESSION["tipo"] !== "admin") {
    header("Location: login.php");
    exit;
}

// Define título e subtítulo exibidos na barra superior (topbar.php)
$titulo_pagina    = "Criar Acesso";
$subtitulo_pagina = "GERAÇÃO DE SENHA PARA VOLUNTÁRIA";

// Lê o ID da inscrição e a ação ('criar' ou 'redefinir') vindos da URL
$id_inscricao = intval($_GET['id'] ?? 0);
$acao         = $_GET['acao'] ?? '';

// Se não veio um ID válido, volta para a lista de inscrições
if ($id_inscricao <= 0) {
    header("Location: voluntarios_lista.php");
    exit;
}

// Busca os dados completos da inscrição da voluntária junto com sua cidade e estado
$stmt = mysqli_prepare(
    $conexao,
    "SELECT v.*, c.nome AS nome_cidade, e.nome AS nome_estado, e.sigla
     FROM voluntario_inscricao v
     LEFT JOIN cidade c ON v.id_cidade = c.id_cidade
     LEFT JOIN estado e ON v.id_estado = e.id_estado
     WHERE v.id_inscricao = ?"
);
mysqli_stmt_bind_param($stmt, "i", $id_inscricao);
mysqli_stmt_execute($stmt);
$vol = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

// Se a inscrição não existir no banco, redireciona de volta à listagem
if (!$vol) {
    header("Location: voluntarios_lista.php");
    exit;
}

// Normaliza o e-mail em minúsculas para evitar duplicidades e verifica se já possui login na tabela usuario
$email_lower = strtolower(trim($vol['email']));
$stmt2 = mysqli_prepare($conexao, "SELECT id_usuario, nome, ativo FROM usuario WHERE LOWER(TRIM(email COLLATE utf8mb4_unicode_ci)) = ?");
mysqli_stmt_bind_param($stmt2, "s", $email_lower);
mysqli_stmt_execute($stmt2);
$usuario_existente = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));

// Variáveis de controle exibidas na interface após a ação
$link_dev        = "";
$erro_smtp       = "";
$conta_criada    = false;
$conta_ja_existe = ($usuario_existente !== null);
$erro            = null;

// Ação 1: Criar nova conta de voluntária e enviar senha aleatória + link por e-mail
if ($acao === 'criar' && !$conta_ja_existe) {
    // Insere o usuário com tipo 'voluntario', ativo=1 e senha_definida=0 (força definição no primeiro acesso)
    $stmt3 = mysqli_prepare($conexao, "INSERT INTO usuario (nome, email, senha, tipo, ativo, senha_definida) VALUES (?, ?, '', 'voluntario', 1, 0)");
    mysqli_stmt_bind_param($stmt3, "ss", $vol['nome'], $email_lower);

    if (mysqli_stmt_execute($stmt3)) {
        $novo_id      = mysqli_insert_id($conexao);
        $conta_criada = true;

        // Gera senha aleatória (gravada só em hash), cria token de 24h e envia apenas ao e-mail da voluntária
        $envio = gerarSenhaAleatoriaEEnviarRedefinicao($conexao, (int)$novo_id, $vol['email'], $vol['nome']);
        if (!empty($envio['link_dev'])) {
            $link_dev  = $envio['link_dev'];
            $erro_smtp = $envio['erro'] ?? '';
        }

        // Aproveita para marcar a inscrição da voluntária como 'aprovado'
        $stm_ap = mysqli_prepare($conexao, "UPDATE voluntario_inscricao SET status = 'aprovado' WHERE id_inscricao = ?");
        mysqli_stmt_bind_param($stm_ap, "i", $id_inscricao);
        mysqli_stmt_execute($stm_ap);
    } else {
        $erro = "Erro ao criar a conta: " . mysqli_error($conexao);
    }
}

// Ação 2: Conta já existe — gera nova senha aleatória e reenvia o link de redefinição ao e-mail da voluntária
if ($acao === 'redefinir' && $conta_ja_existe) {
    $envio = gerarSenhaAleatoriaEEnviarRedefinicao($conexao, (int)$usuario_existente['id_usuario'], $vol['email'], $vol['nome']);
    if (!empty($envio['link_dev'])) {
        $link_dev  = $envio['link_dev'];
        $erro_smtp = $envio['erro'] ?? '';
    }
    $conta_criada = true;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Define acentuação UTF-8 e ajuste de tela para dispositivos móveis -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Criar Acesso — Rede Valente</title>
    <!-- Carrega fontes Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Folha de estilos principal -->
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Caixa verde exibida quando a conta foi criada ou o link reenviado */
        .credentials-box { background: #f0faf5; border: 2px solid #34a76b; border-radius: 14px; padding: 28px 32px; margin: 24px 0; }
        .credentials-box h3 { font-family: var(--font-serif); color: #155738; margin-bottom: 18px; font-size: 1.3rem; }
        /* Linha com rótulo, valor e botão copiar */
        .cred-item { display: flex; align-items: center; gap: 14px; padding: 14px 18px; background: #fff; border-radius: 10px; margin-bottom: 12px; border: 1px solid #c3e6d5; }
        .cred-label { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.08em; min-width: 70px; }
        .cred-value { font-size: 1.15rem; font-weight: 700; color: var(--text-primary); font-family: 'Courier New', monospace; flex: 1; }
        /* Botão verde de copiar link */
        .btn-copy { background: var(--bg-green-dark); color: #fff; border: none; border-radius: 8px; padding: 6px 12px; font-size: 0.75rem; font-weight: 700; cursor: pointer; transition: opacity 0.2s; }
        .btn-copy:hover { opacity: 0.85; }
        /* Caixa amarela de aviso caso o SMTP ainda não esteja configurado */
        .warning-box { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 10px; padding: 14px 18px; font-size: 0.85rem; color: #78350f; line-height: 1.6; margin-top: 16px; }
        .warning-box strong { color: #92400e; }
    </style>
</head>
<body class="admin-body">

    <!-- Menu lateral administrativo -->
    <?php include "includes/sidebar.php"; ?>

    <!-- Área principal da tela -->
    <div class="admin-main-viewport">
        <!-- Barra superior com título e botão Sair -->
        <?php include "includes/topbar.php"; ?>

        <main class="admin-content-area">
            <div style="max-width: 680px;">

                <!-- Cabeçalho com botão de voltar e título -->
                <div style="display:flex; align-items:center; gap:14px; margin-bottom:28px;">
                    <a href="voluntarios_lista.php" class="btn-pill-cream" style="font-size:0.82rem; padding:8px 14px;">&larr; Voltar para Lista</a>
                    <div>
                        <h1 style="font-family:var(--font-serif); font-size:1.8rem; font-weight:800; color:var(--text-primary);">Acesso da Voluntária</h1>
                        <p style="font-size:0.85rem; color:var(--text-muted); margin-top:2px;">Geração de credenciais de acesso ao sistema</p>
                    </div>
                </div>

                <!-- Exibe erro caso ocorra falha no banco de dados -->
                <?php if ($erro): ?>
                    <div style="background:#fde8e8; border:1px solid #f8b4b4; color:#9b1c1c; padding:14px 18px; border-radius:12px; margin-bottom:20px; font-weight:600;">
                        <?= htmlspecialchars($erro) ?>
                    </div>
                <?php endif; ?>

                <!-- Card com o resumo dos dados da inscrição da voluntária -->
                <div class="admin-panel-card" style="margin-bottom:24px;">
                    <div class="admin-card-header">
                        <div>
                            <h2 class="admin-card-title">Dados da Inscrição</h2>
                            <span style="font-size:0.75rem; color:var(--text-muted);">Informações enviadas pelo formulário público</span>
                        </div>
                        <span class="badge-status <?= ($vol['status'] === 'aprovado') ? 'badge-active' : 'badge-pending' ?>">
                            <?= ($vol['status'] === 'aprovado') ? 'Aprovada' : 'Status: ' . htmlspecialchars($vol['status']) ?>
                        </span>
                    </div>
                    <div style="padding:24px; display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">Nome</div>
                            <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($vol['nome']) ?></div>
                        </div>
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">E-mail</div>
                            <div style="font-weight:600; color:var(--wine-primary);"><?= htmlspecialchars($vol['email']) ?></div>
                        </div>
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">Telefone</div>
                            <div style="font-weight:600;"><?= htmlspecialchars($vol['telefone']) ?></div>
                        </div>
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">Área de Atuação</div>
                            <div style="font-weight:600;"><?= htmlspecialchars($vol['area_atuacao']) ?></div>
                        </div>
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">Localização</div>
                            <div style="font-weight:600;"><?= htmlspecialchars($vol['nome_cidade'] ?? 'N/D') ?>/<?= htmlspecialchars($vol['sigla'] ?? '') ?></div>
                        </div>
                        <div>
                            <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; margin-bottom:3px;">Inscrição</div>
                            <div style="font-weight:600;"><?= date('d/m/Y H:i', strtotime($vol['criado_em'])) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Bloco 1: Resultado após criar conta ou reenviar link -->
                <?php if ($conta_criada): ?>
                    <div class="credentials-box">
                        <h3>✅ <?= ($acao === 'redefinir') ? 'Nova senha aleatória enviada para redefinição!' : 'Conta criada com sucesso!' ?></h3>
                        <p style="font-size:0.9rem; color:#155738; margin-bottom:20px; line-height:1.5;">
                            Uma senha aleatória temporária e um link de redefinição foram gerados para <strong><?= htmlspecialchars($vol['nome']) ?></strong>. Por segurança, o administrador não tem acesso à senha.
                            <?php if ($link_dev): ?>
                                <br><strong>Modo dev:</strong> SMTP não configurado localmente. Envie o link de redefinição abaixo para a voluntária escolher a própria senha:
                            <?php else: ?>
                                <br>As instruções foram enviadas exclusivamente para o e-mail <strong><?= htmlspecialchars($vol['email']) ?></strong> (válido por 24 horas).
                            <?php endif; ?>
                        </p>

                        <!-- Caso o envio automático ainda não esteja ativado, mostra link copiável e botão único para conectar o Gmail -->
                        <?php if ($link_dev): ?>
                            <div class="cred-item" style="flex-wrap:wrap; gap:8px;">
                                <span class="cred-label">LINK</span>
                                <span class="cred-value" id="cred-link" style="font-size:0.85rem; word-break:break-all;"><?= htmlspecialchars($link_dev) ?></span>
                                <button class="btn-copy" onclick="copiar('cred-link', this)">Copiar</button>
                            </div>
                            <?php if ($erro_smtp): ?>
                                <div class="warning-box">
                                    <strong>⚠️ Não foi possível enviar automaticamente:</strong> <?= htmlspecialchars($erro_smtp) ?>
                                </div>
                            <?php endif; ?>
                            <div style="margin-top:14px;">
                                <a href="config_email.php" class="btn-pill-wine" style="font-size:0.84rem; padding:10px 18px;">Conectar meu Gmail para envio automático</a>
                            </div>
                        <?php endif; ?>

                        <div style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap;">
                            <a href="voluntarios_lista.php" class="btn-pill-wine">&larr; Voltar para a Lista</a>
                        </div>
                    </div>

                <!-- Bloco 2: A voluntária já tem conta — permite reenviar link de redefinição -->
                <?php elseif ($conta_ja_existe): ?>
                    <div class="admin-panel-card">
                        <div style="padding:28px; text-align:center;">
                            <div style="font-size:2.5rem; margin-bottom:12px;">🔐</div>
                            <h3 style="font-family:var(--font-serif); font-size:1.3rem; color:var(--text-primary); margin-bottom:8px;">Conta já existe no sistema</h3>
                            <p style="font-size:0.9rem; color:var(--text-muted); line-height:1.6; max-width:420px; margin:0 auto 24px;">
                                Já existe uma conta ativa para o e-mail <strong><?= htmlspecialchars($vol['email']) ?></strong>.
                                <?php if ($usuario_existente['ativo'] != 1): ?>
                                    <br><span style="color:var(--wine-primary); font-weight:600;">A conta está desativada.</span>
                                <?php endif; ?>
                            </p>
                            <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
                                <a href="criar_acesso_voluntario.php?id=<?= $id_inscricao ?>&acao=redefinir"
                                   onclick="return confirm('Isso vai gerar um novo link de acesso para <?= htmlspecialchars(addslashes($vol['nome'])) ?>. Continuar?')"
                                   class="btn-pill-wine">
                                     Reenviar Link de Acesso
                                </a>
                                <a href="voluntarios_lista.php" class="btn-pill-cream">&larr; Voltar</a>
                            </div>
                        </div>
                    </div>

                <!-- Bloco 3: Ainda não tem conta — botão para criar login e enviar e-mail -->
                <?php else: ?>
                    <div class="admin-panel-card">
                        <div class="admin-card-header">
                            <div>
                                <h2 class="admin-card-title">Criar Acesso ao Sistema</h2>
                                <span style="font-size:0.75rem; color:var(--text-muted);">Uma senha aleatória e o link de redefinição serão enviados para o e-mail da voluntária (sem exibição ao administrador)</span>
                            </div>
                        </div>
                        <div style="padding:28px;">
                            <div style="background:#fcf9f5; border:1px solid var(--border-soft); border-radius:10px; padding:16px; margin-bottom:24px; font-size:0.86rem; color:var(--text-body); line-height:1.6;">
                                <strong>O que vai acontecer:</strong><br>
                                1. Uma conta do tipo <strong>voluntária</strong> será criada com o e-mail <strong><?= htmlspecialchars($vol['email']) ?></strong><br>
                                2. Um link seguro será gerado (válido por 24 horas)<br>
                                3. O link será enviado ao e-mail da voluntária para ela criar a própria senha<br>
                                4. A voluntária poderá acessar a área restrita em <code>login.php</code>
                            </div>

                            <a href="criar_acesso_voluntario.php?id=<?= $id_inscricao ?>&acao=criar"
                               class="btn-pill-wine"
                               style="display:inline-flex; padding:13px 28px; font-size:0.95rem;"
                               onclick="return confirm('Deseja criar uma conta de acesso para <?= htmlspecialchars(addslashes($vol['nome'])) ?>?')">
                                 Criar Conta e Enviar Link
                            </a>
                            <a href="voluntarios_lista.php" class="btn-pill-cream" style="margin-left:12px; padding:13px 20px;">Cancelar</a>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </main>
    </div>

    <script>
    // Copia o texto de um elemento (ex.: link de redefinição) para a área de transferência
    function copiar(elementId, btn) {
        const texto = document.getElementById(elementId).textContent.trim();
        navigator.clipboard.writeText(texto).then(() => {
            const original = btn.textContent;
            btn.textContent = 'Copiado!';
            btn.style.background = '#34a76b';
            setTimeout(() => {
                btn.textContent = original;
                btn.style.background = '';
            }, 2000);
        });
    }
    </script>
    <!-- Script geral da plataforma -->
    <script src="assets/js/main.js"></script>
</body>
</html>
