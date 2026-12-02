
<?php
session_start();

require_once "conecta.php";

// Permite acesso somente ao administrador
if (!isset($_SESSION["id_usuario"]) || $_SESSION["tipo"] !== "admin") {
    header("Location: login.php");
    exit;
}

$titulo_pagina = "Envio de Acessos";
$subtitulo_pagina = "GERENCIAMENTO DE VOLUNTÁRIAS";
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Envio de Acessos - Rede Valente</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="admin-body">

    <?php include "includes/sidebar.php"; ?>

    <div class="admin-main-viewport">

        <?php include "includes/topbar.php"; ?>

        <main class="admin-content-area">

            <div class="admin-panel-card" style="padding:30px;">

                <h2 class="admin-card-title">
                    Acesso das Voluntárias
                </h2>

                <p style="margin-top:15px; line-height:1.6;">
                    O envio de acesso é realizado automaticamente
                    após o cadastro de uma nova voluntária.
                </p>

                <p style="margin-top:10px;">
                    A voluntária recebe um link por e-mail para
                    criar sua própria senha e acessar a plataforma.
                </p>

            </div>

        </main>
    </div>

    <script src="assets/js/main.js"></script>

</body>
</html>
