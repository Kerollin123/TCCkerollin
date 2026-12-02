<?php
// Define que a resposta da requisição será no formato JSON com codificação UTF-8
header('Content-Type: application/json; charset=utf-8');
// Inclui o arquivo de conexão com o banco de dados
include "conecta.php";
// Configura o conjunto de caracteres da conexão para utf8mb4
mysqli_set_charset($conexao, "utf8mb4");

// Garante que o script aceite apenas requisições enviadas via método POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    // Retorna erro em JSON caso o método HTTP seja diferente de POST
    echo json_encode(['sucesso' => false, 'erro' => 'Método inválido']);
    // Encerra a execução imediatamente
    exit;
}

// Lê e limpa espaços extras dos campos de texto recebidos via POST
$nome         = trim($_POST['nome'] ?? '');
$email        = trim($_POST['email'] ?? '');
$telefone     = trim($_POST['telefone'] ?? '');
$area_atuacao = trim($_POST['area_atuacao'] ?? '');
// Lê os IDs numéricos de estado e cidade convertendo para inteiro (0 se ausentes)
$id_estado    = intval($_POST['id_estado'] ?? 0);
$id_cidade    = intval($_POST['id_cidade'] ?? 0);
// Verifica se a caixa de autorização foi marcada (1 se marcada, 0 se não)
$autorizacao  = isset($_POST['autorizacao']) ? 1 : 0;

// Valida se todos os campos obrigatórios foram preenchidos corretamente
if (empty($nome) || empty($email) || empty($telefone) || empty($area_atuacao) || $id_estado <= 0 || $id_cidade <= 0) {
    // Retorna erro informando que há campos obrigatórios vazios ou inválidos
    echo json_encode(['sucesso' => false, 'erro' => 'Por favor, preencha todos os campos obrigatórios.']);
    // Encerra a execução do script
    exit;
}

// Valida o formato do endereço de e-mail usando filtro nativo do PHP
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    // Retorna erro se o formato do e-mail for inválido
    echo json_encode(['sucesso' => false, 'erro' => 'Informe um endereço de e-mail válido.']);
    // Encerra a execução do script
    exit;
}

// Confirma que a pessoa marcou a autorização de contato
if ($autorizacao !== 1) {
    // Retorna erro exigindo a autorização de contato da equipe
    echo json_encode(['sucesso' => false, 'erro' => 'É necessário autorizar o contato da equipe da Rede Valente.']);
    // Encerra a execução do script
    exit;
}

// Prepara a instrução INSERT para registrar a inscrição com autorização=1 e status='pendente'
$stmt = mysqli_prepare($conexao, "INSERT INTO voluntario_inscricao (nome, email, telefone, area_atuacao, id_estado, id_cidade, autorizacao, status) VALUES (?, ?, ?, ?, ?, ?, 1, 'pendente')");
// Vincula os parâmetros: 4 strings ("ssss") e 2 inteiros ("ii")
mysqli_stmt_bind_param($stmt, "ssssii", $nome, $email, $telefone, $area_atuacao, $id_estado, $id_cidade);

// Executa o INSERT preparado e verifica se deu certo
if (mysqli_stmt_execute($stmt)) {
    // Retorna resposta JSON de sucesso para o front-end
    echo json_encode(['sucesso' => true, 'mensagem' => 'Inscrição recebida com sucesso!']);
} else {
    // Retorna resposta JSON de erro caso falhe a gravação no banco
    echo json_encode(['sucesso' => false, 'erro' => 'Erro ao registrar no banco de dados. Tente novamente mais tarde.']);
}
// Encerra a execução do script
exit;
