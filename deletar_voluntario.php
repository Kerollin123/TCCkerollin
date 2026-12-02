<?php
// Inicia ou retoma a sessão do usuário logado
session_start();

// Carrega o arquivo de conexão com o banco de dados MySQL
require_once "conecta.php";

// Bloqueia o acesso caso o usuário não esteja logado como administrador
if (($_SESSION["tipo"] ?? "") !== "admin") {
    // Redireciona usuários sem permissão para a tela de login
    header("Location: login.php");
    // Interrompe o script por segurança
    exit;
}

// Lê o parâmetro 'id' vindo da URL e converte para número inteiro seguro
$id = intval($_GET['id'] ?? 0);

// Só executa a exclusão se o ID informado for válido (maior que zero)
if ($id > 0) {
    // Prepara o comando SQL para excluir apenas contas do tipo 'voluntario' (protege contas admin)
    $stmt = mysqli_prepare($conexao, "DELETE FROM usuario WHERE id_usuario = ? AND tipo = 'voluntario'");
    // Vincula o número inteiro do ID ao marcador '?' da consulta preparada
    mysqli_stmt_bind_param($stmt, "i", $id);
    // Executa a exclusão no banco de dados
    mysqli_stmt_execute($stmt);
    // Fecha a consulta preparada para liberar memória
    mysqli_stmt_close($stmt);
}

// Retorna para a página principal do painel administrativo
header("Location: admin.php");

// Finaliza a execução do script
exit;
