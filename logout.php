<?php
// Inicia a sessão atual para poder manipulá-la e encerrá-la
session_start();

// Limpa todas as variáveis guardadas na sessão
$_SESSION = [];

// Verifica se o PHP usa cookies para guardar o ID da sessão
if (ini_get("session.use_cookies")) {
    // Lê as configurações atuais do cookie de sessão (caminho, domínio, segurança)
    $params = session_get_cookie_params();
    // Define o cookie de sessão com data no passado para o navegador apagá-lo
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destrói definitivamente a sessão no servidor
session_destroy();

// Redireciona o usuário de volta para a página inicial pública
header("Location: index.php");

// Interrompe a execução do script após o redirecionamento
exit;
