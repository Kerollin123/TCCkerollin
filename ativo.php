<?php
// Inicia a sessão apenas se ainda não houver uma sessão ativa no PHP
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Inclui o arquivo de conexão com o banco de dados
include "conecta.php";

// Verifica se o usuário não está autenticado e não é administrador
if (!isset($_SESSION["id_usuario"]) && (!isset($_SESSION["tipo"]) || $_SESSION["tipo"] != "admin")) {
    // Redireciona o acesso não autorizado para a tela de login
    header("Location: login.php");
    // Encerra a execução para impedir o carregamento do restante do script
    exit;
}

// Verifica se o parâmetro "id" do voluntário foi enviado na URL e não está vazio
if (!isset($_GET['id']) || empty($_GET['id'])) {
    // Se faltar o ID, redireciona de volta ao painel administrativo
    header("Location: admin.php");
    // Encerra a execução do script
    exit;
}

// Converte o ID recebido via GET para número inteiro por segurança
$id = intval($_GET['id']);

// Verifica se um status específico foi informado na URL (ex: ?status=ativo ou ?status=0)
if (isset($_GET['status'])) {
    // Normaliza o valor do parâmetro removendo espaços e convertendo para minúsculas
    $status_param = strtolower(trim($_GET['status']));
    // Define 0 para '0' ou 'inativo'; qualquer outro valor (incluindo '1' e 'ativo') define 1
    $novo_status = ($status_param === '0' || $status_param === 'inativo') ? 0 : 1;

    // Prepara a atualização do campo "ativo" para o voluntário específico
    $stmt = mysqli_prepare($conexao, "UPDATE usuario SET ativo = ? WHERE id_usuario = ? AND tipo = 'voluntario'");
    // Vincula os dois parâmetros inteiros (novo status e ID do usuário)
    mysqli_stmt_bind_param($stmt, "ii", $novo_status, $id);
} else {
    // Se nenhum status foi passado, alterna automaticamente (se era 1 vira 0, se era 0 vira 1)
    $stmt = mysqli_prepare($conexao, "UPDATE usuario SET ativo = IF(ativo = 1, 0, 1) WHERE id_usuario = ? AND tipo = 'voluntario'");
    // Vincula o parâmetro inteiro (ID do usuário) à consulta preparada
    mysqli_stmt_bind_param($stmt, "i", $id);
}

// Executa a instrução SQL preparada no banco de dados
mysqli_stmt_execute($stmt);
// Fecha o statement liberando os recursos da consulta
mysqli_stmt_close($stmt);

// Redireciona de volta para a página principal do painel administrativo
header("Location: admin.php");
// Encerra a execução do script após o redirecionamento
exit;
