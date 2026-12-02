<?php
// Define o cabeçalho HTTP indicando que o retorno será um JSON em UTF-8
header('Content-Type: application/json; charset=utf-8');
// Inclui o arquivo de conexão com o banco de dados apenas uma vez
require_once "conecta.php";
// Configura a conexão MySQL para usar a codificação utf8mb4 (suporte completo a acentos)
mysqli_set_charset($conexao, "utf8mb4");

// Obtém o ID da cidade via parâmetro GET e converte para inteiro (0 se ausente)
$id_cidade = intval($_GET['id_cidade'] ?? 0);
// Obtém o termo de busca via parâmetro GET e remove espaços extras
$termo     = trim($_GET['q'] ?? '');

// Inicia o filtro obrigatório: apenas voluntários aprovados que autorizaram exibição/contato
$where = ["v.status = 'aprovado'", "v.autorizacao = 1"];
// Inicializa a lista de parâmetros da consulta preparada
$params = [];
// Inicializa a string com os tipos dos parâmetros
$types = "";

// Se uma cidade específica foi selecionada pelo usuário
if ($id_cidade > 0) {
    // Adiciona filtro para retornar apenas voluntários dessa cidade
    $where[] = "v.id_cidade = ?";
    // Adiciona "i" (inteiro) aos tipos dos parâmetros
    $types .= "i";
    // Adiciona o ID da cidade ao array de parâmetros
    $params[] = $id_cidade;
}

// Se um termo de pesquisa por texto foi informado
if ($termo !== '') {
    // Filtra voluntários cujo nome, área de atuação ou nome da cidade contenham o termo
    $where[] = "(v.nome LIKE ? OR v.area_atuacao LIKE ? OR c.nome LIKE ?)";
    // Adiciona três tipos "s" (string) correspondentes aos três marcadores "?"
    $types .= "sss";
    // Monta o padrão de busca com curingas (%) antes e depois do termo
    $p = "%$termo%";
    // Adiciona o mesmo padrão de busca três vezes para os três campos comparados
    array_push($params, $p, $p, $p);
}

// Une todas as condições com AND para formar a cláusula WHERE final
$where_clause = "WHERE " . implode(" AND ", $where);

// Monta a consulta SQL buscando voluntários e os dados da cidade e estado relacionados
$sql = "SELECT v.id_inscricao, v.nome, v.email, v.telefone, v.area_atuacao, 
               v.id_cidade, c.nome AS nome_cidade, c.lat AS cidade_lat, c.lng AS cidade_lng, 
               e.id_estado, e.sigla 
        FROM voluntario_inscricao v 
        INNER JOIN cidade c ON v.id_cidade = c.id_cidade 
        INNER JOIN estado e ON v.id_estado = e.id_estado 
        $where_clause 
        ORDER BY v.nome ASC";

// Prepara a consulta SQL no banco de dados para prevenir SQL Injection
$stmt = mysqli_prepare($conexao, $sql);
// Se existirem parâmetros dinâmicos, vincula seus tipos e valores à consulta
if ($types) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
// Executa a consulta preparada no banco de dados
mysqli_stmt_execute($stmt);
// Obtém o resultado da consulta executada
$res = mysqli_stmt_get_result($stmt);

// Inicializa o array que guardará a lista de voluntários para o JSON
$voluntarios = [];
// Percorre cada voluntário encontrado no resultado da consulta
while ($row = mysqli_fetch_assoc($res)) {
    // Monta o registro do voluntário com tipos ajustados e adiciona ao array final
    $voluntarios[] = [
        'id_inscricao' => intval($row['id_inscricao']),
        'nome'         => $row['nome'],
        'email'        => $row['email'],
        'telefone'     => $row['telefone'],
        'area_atuacao' => $row['area_atuacao'],
        'id_cidade'    => intval($row['id_cidade']),
        'nome_cidade'  => $row['nome_cidade'],
        'sigla'        => $row['sigla'],
        'lat'          => $row['cidade_lat'] !== null ? floatval($row['cidade_lat']) : null,
        'lng'          => $row['cidade_lng'] !== null ? floatval($row['cidade_lng']) : null
    ];
}

// Converte o array de voluntários em JSON preservando caracteres especiais e imprime na resposta
echo json_encode($voluntarios, JSON_UNESCAPED_UNICODE);
// Encerra a execução do script
exit;
