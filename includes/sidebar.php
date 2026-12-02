<?php
// Garante que a sessão PHP esteja iniciada para ler os dados do usuário logado
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Descobre o nome do arquivo da página atual (ex.: "admin.php") para destacar o item ativo no menu
$pagina_atual = basename($_SERVER['PHP_SELF']);
// Lê o tipo de usuário na sessão ("admin" ou "voluntario")
$tipo_user_sess = $_SESSION['tipo'] ?? '';
// Define um booleano indicando se o usuário atual é administrador
$is_admin = ($tipo_user_sess === 'admin');

// Inicializa os contadores numéricos usados nas bolinhas (badges) do menu lateral
$total_inscricoes_pendentes = 0;
$total_prof_pendentes = 0;
$total_cards_pendentes = 0;
// Só consulta os contadores no banco se houver conexão ativa e o usuário for administrador
if (isset($conexao) && $conexao && $is_admin) {
    // Função rápida local para contar registros sem repetir mysqli_query + mysqli_fetch_row
    $contar = function (string $sql) use ($conexao): int {
        $q = mysqli_query($conexao, $sql);
        return $q ? (int)(mysqli_fetch_row($q)[0] ?? 0) : 0;
    };
    // Conta quantas inscrições de voluntárias estão pendentes de análise
    $total_inscricoes_pendentes = $contar("SELECT COUNT(*) FROM voluntario_inscricao WHERE status = 'pendente'");
    // Conta quantos profissionais ainda aguardam aprovação do admin
    $total_prof_pendentes = $contar("SELECT COUNT(*) FROM profissional WHERE aprovado = 0");
    // Conta quantos cards informativos enviados por voluntárias aguardam aprovação
    $total_cards_pendentes = $contar("SELECT COUNT(*) FROM informacao WHERE status = 'pendente'");
}

// Verifica se o envio real de e-mail (SMTP) já foi configurado para exibir aviso no menu caso falte
$email_smtp_ok = true;
if ($is_admin) {
    // Carrega o helper de e-mail apenas uma vez
    require_once __DIR__ . '/email.php';
    // Checa se o SMTP tem e-mail e senha de app configurados
    $email_smtp_ok = rv_smtp_configurado($conexao ?? null);
}
?>
<!-- Barra lateral fixa de navegação do painel -->
<aside class="admin-sidebar">
    <!-- Cabeçalho com o logotipo e o nome da plataforma -->
    <div class="sidebar-brand">
        <!-- Ícone vetorial em forma de escudo representando proteção -->
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#f4dcd6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path>
            <path d="M12 8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"></path>
        </svg>
        <!-- Bloco de texto ao lado do ícone -->
        <div>
            <div style="font-family:var(--font-serif); font-size:1.15rem; font-weight:800; color:#ffffff; line-height:1.1;">Rede Valente</div>
            <div style="font-size:0.65rem; font-weight:700; letter-spacing:0.1em; color:#a8d5be; text-transform:uppercase;">Painel de Gestão</div>
        </div>
    </div>

    <!-- Lista principal de links do menu -->
    <ul class="sidebar-menu">
        <?php if ($is_admin): ?>
            <!-- Seção exibida apenas para administradores -->
            <li style="padding:10px 14px 2px; font-size:0.62rem; font-weight:700; letter-spacing:0.1em; color:rgba(255,255,255,0.4); text-transform:uppercase;">GESTÃO PRINCIPAL</li>

            <!-- Link para a página inicial do painel admin -->
            <li>
                <a href="admin.php" class="sidebar-link <?= ($pagina_atual === 'admin.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                    <span>Visão Geral</span>
                </a>
            </li>

            <!-- Link para gerenciar inscrições de voluntários -->
            <li>
                <a href="voluntarios_lista.php" class="sidebar-link <?= in_array($pagina_atual, ['voluntarios_lista.php','editar_voluntario.php','criar_acesso_voluntario.php']) ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    <span>Inscrições de Voluntários</span>
                    <?php if ($total_inscricoes_pendentes > 0): ?>
                        <!-- Badge com a quantidade de inscrições pendentes -->
                        <span class="sidebar-badge"><?= $total_inscricoes_pendentes ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- Link para cadastro/edição de instituições de apoio -->
            <li>
                <a href="instituicao.php" class="sidebar-link <?= ($pagina_atual === 'instituicao.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"></path><path d="M5 21V7l8-4v18"></path><path d="M19 21V11l-6-4"></path></svg>
                    <span>Instituições</span>
                </a>
            </li>

            <!-- Link para cadastro de municípios e coordenadas -->
            <li>
                <a href="cidade.php" class="sidebar-link <?= ($pagina_atual === 'cidade.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                    <span>Municípios e Estados</span>
                </a>
            </li>

            <!-- Link para gerenciar profissionais de apoio -->
            <li>
                <a href="profissional.php" class="sidebar-link <?= ($pagina_atual === 'profissional.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    <span>Profissionais de Apoio</span>
                    <?php if ($total_prof_pendentes > 0): ?>
                        <!-- Badge com quantidade de profissionais pendentes -->
                        <span class="sidebar-badge"><?= $total_prof_pendentes ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- Link para aprovar/cadastrar cards informativos de direitos -->
            <li>
                <a href="informacao.php" class="sidebar-link <?= ($pagina_atual === 'informacao.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    <span>Direitos e Conteúdos</span>
                    <?php if ($total_cards_pendentes > 0): ?>
                        <!-- Badge com quantidade de cards pendentes -->
                        <span class="sidebar-badge"><?= $total_cards_pendentes ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- Título da seção inferior do menu admin -->
            <li style="padding:14px 14px 2px; font-size:0.62rem; font-weight:700; letter-spacing:0.1em; color:rgba(255,255,255,0.4); text-transform:uppercase;">SITE &amp; ACESSO</li>

            <!-- Link para a tela de configuração do e-mail remetente real (SMTP) -->
            <li>
                <a href="config_email.php" class="sidebar-link <?= ($pagina_atual === 'config_email.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                    <span>Configurar E-mail</span>
                    <?php if (!$email_smtp_ok): ?>
                        <!-- Alerta visual quando o SMTP ainda não foi configurado -->
                        <span class="sidebar-badge" title="SMTP pendente">!</span>
                    <?php endif; ?>
                </a>
            </li>
        <?php else: ?>
            <!-- Seção exibida quando quem está logado é uma voluntária -->
            <li style="padding:10px 14px 2px; font-size:0.62rem; font-weight:700; letter-spacing:0.1em; color:rgba(255,255,255,0.4); text-transform:uppercase;">ÁREA DA VOLUNTÁRIA</li>

            <!-- Link para o painel inicial da voluntária -->
            <li>
                <a href="voluntario.php" class="sidebar-link <?= ($pagina_atual === 'voluntario.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                    <span>Espaço da Voluntária</span>
                </a>
            </li>

            <!-- Link para a voluntária gerenciar os cards enviados por ela -->
            <li>
                <a href="meus_cards.php" class="sidebar-link <?= ($pagina_atual === 'meus_cards.php') ? 'active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    <span>Meus Cards</span>
                </a>
            </li>

            <!-- Título da seção inferior para voluntárias -->
            <li style="padding:14px 14px 2px; font-size:0.62rem; font-weight:700; letter-spacing:0.1em; color:rgba(255,255,255,0.4); text-transform:uppercase;">SITE &amp; ACESSO</li>
        <?php endif; ?>

        <!-- Link comum para abrir o site público em nova aba -->
        <li>
            <a href="index.php" target="_blank" class="sidebar-link">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                <span>Ver Site Público</span>
            </a>
        </li>

        <!-- Link comum para encerrar a sessão -->
        <li>
            <a href="logout.php" class="sidebar-link">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                <span>Sair do Sistema</span>
            </a>
        </li>
    </ul>

    <!-- Rodapé da barra lateral mostrando o nome e perfil do usuário conectado -->
    <div class="sidebar-footer">
        <div>
            <!-- Nome do usuário logado -->
            <div style="font-size:0.8rem; font-weight:700; color:#ffffff;"><?= htmlspecialchars($_SESSION['nome'] ?? 'Usuário') ?></div>
            <!-- Tipo de acesso ("admin" ou "voluntario") -->
            <div style="font-size:0.7rem; color:#a8d5be; text-transform:uppercase;"><?= htmlspecialchars($_SESSION['tipo'] ?? 'acesso') ?></div>
        </div>
        <!-- Botão de ícone para logout rápido -->
        <a href="logout.php" title="Encerrar Sessão" style="color:#ffffff; opacity:0.7; padding:6px; display:flex; align-items:center;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
        </a>
    </div>
</aside>
