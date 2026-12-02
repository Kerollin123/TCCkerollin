<?php
// Define que a resposta desta página será no formato JSON com codificação UTF-8
header('Content-Type: application/json; charset=utf-8');
// Inclui o arquivo de conexão com o banco de dados apenas uma vez
require_once "conecta.php";
// Configura o conjunto de caracteres da conexão para suportar acentos e emojis (utf8mb4)
mysqli_set_charset($conexao, "utf8mb4");

// Lê o ID da cidade enviado na URL (GET) e converte para número inteiro (0 se não enviado)
$id_cidade = intval($_GET['id_cidade'] ?? 0);
// Lê o termo de busca enviado na URL (GET) e remove espaços extras nas pontas
$q = trim($_GET['q'] ?? '');

// Verifica se o ID da cidade é inválido ou não foi informado
if ($id_cidade <= 0) {
    // Retorna um array JSON vazio para não misturar bairros de cidades diferentes
    echo json_encode([]);
    // Encerra a execução do script imediatamente
    exit;
}

// Inicia a lista de condições WHERE filtrando obrigatoriamente pela cidade informada
$where = ["b.id_cidade = ?"];
// Inicia o array de parâmetros que serão vinculados à consulta preparada
$params = [$id_cidade];
// Define os tipos dos parâmetros ("i" = inteiro para o id_cidade)
$types = "i";
// Define a ordenação padrão dos bairros em ordem alfabética crescente
$order_clause = "ORDER BY b.nome ASC";

// Se o usuário digitou algum termo de busca para filtrar os bairros
if ($q !== '') {
    // Adiciona o filtro para buscar bairros cujo nome contenha o texto digitado
    $where[] = "b.nome LIKE ?";
    // Concatena "s" (string) nos tipos dos parâmetros
    $types .= "s";
    // Adiciona o termo com curingas (%) para buscar em qualquer parte do nome
    $params[] = "%$q%";
    // Atualiza a ordenação para mostrar primeiro os bairros que começam com o termo buscado
    $order_clause = "ORDER BY (CASE WHEN b.nome LIKE '" . mysqli_real_escape_string($conexao, $q) . "%' THEN 0 ELSE 1 END), b.nome ASC";
}

// Monta a cláusula WHERE unindo todas as condições com o operador lógico AND
$where_clause = "WHERE " . implode(" AND ", $where);

// Monta a consulta SQL final selecionando os dados do bairro com filtros e ordenação
$sql = "SELECT b.id_bairro, b.nome, b.id_cidade 
        FROM bairro b 
        $where_clause 
        $order_clause";

// Prepara a consulta SQL no banco de dados para evitar injeção de SQL
$stmt = mysqli_prepare($conexao, $sql);
// Associa os tipos e os valores dos parâmetros aos marcadores "?" da consulta
mysqli_stmt_bind_param($stmt, $types, ...$params);
// Executa a consulta preparada no banco de dados
mysqli_stmt_execute($stmt);
// Obtém o conjunto de resultados retornado pela execução da consulta
$res = mysqli_stmt_get_result($stmt);

// Inicializa o array que armazenará todos os bairros encontrados
$bairros = [];
// Percorre cada linha retornada pelo banco como um array associativo
while ($row = mysqli_fetch_assoc($res)) {
    // Formata os dados do bairro garantindo tipos numéricos corretos e adiciona à lista
    $bairros[] = [
        'id_bairro' => intval($row['id_bairro']),
        'nome'      => $row['nome'],
        'id_cidade' => intval($row['id_cidade'])
    ];
}

// Converte o array de bairros para JSON preservando caracteres acentuados e imprime na resposta
echo json_encode($bairros, JSON_UNESCAPED_UNICODE);
// Encerra a execução do script
exit;
