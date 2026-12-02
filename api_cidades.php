<?php
// Define que a resposta da API será em formato JSON com codificação UTF-8
header('Content-Type: application/json; charset=utf-8');
// Inclui o arquivo de conexão com o banco de dados apenas uma vez
require_once "conecta.php";
// Garante que a comunicação com o MySQL use o padrão utf8mb4 para acentos
mysqli_set_charset($conexao, "utf8mb4");

// Obtém o termo de busca enviado via GET e remove espaços extras do início e fim
$q = trim($_GET['q'] ?? '');
// Obtém o filtro de estado (ID ou sigla) enviado via GET e remove espaços extras
$param_estado = trim($_GET['estado'] ?? '');

// Inicializa o array que guardará as condições dinâmicas da cláusula WHERE
$where = [];
// Inicializa o array que guardará os valores dos parâmetros da consulta
$params = [];
// Inicializa a string com os tipos dos parâmetros ("i" para inteiro, "s" para string)
$types = "";
// Define a ordenação padrão das cidades em ordem alfabética pelo nome
$order_clause = "ORDER BY c.nome ASC";

// Se houver um termo de busca informado pelo usuário
if ($q !== '') {
    // Filtra cidades que começam com o termo ou que tenham "Cidade (UF)" correspondente
    $where[] = "(c.nome LIKE ? OR CONCAT(c.nome, ' (', e.sigla, ')') LIKE ?)";
    // Adiciona dois tipos "s" (string) para os dois marcadores "?" da condição acima
    $types .= "ss";
    // Adiciona o padrão que busca nomes iniciados pelo termo digitado
    $params[] = "$q%";
    // Adiciona o padrão que busca o termo em qualquer posição de "Cidade (UF)"
    $params[] = "%$q%";
    // Prioriza na ordenação as cidades cujo nome começa exatamente com o termo buscado
    $order_clause = "ORDER BY (CASE WHEN c.nome LIKE '" . mysqli_real_escape_string($conexao, $q) . "%' THEN 0 ELSE 1 END), c.nome ASC";
}

// Se foi informado algum filtro de estado
if ($param_estado !== '') {
    // Verifica se o parâmetro recebido é numérico (indica busca por id_estado)
    if (is_numeric($param_estado)) {
        // Adiciona filtro pelo ID numérico do estado
        $where[] = "c.id_estado = ?";
        // Registra o tipo "i" (inteiro) para o parâmetro
        $types .= "i";
        // Converte o valor para inteiro e adiciona à lista de parâmetros
        $params[] = intval($param_estado);
    } else {
        // Caso contrário, trata o valor como a sigla do estado (ex: SP, RJ)
        $where[] = "e.sigla = ?";
        // Registra o tipo "s" (string) para o parâmetro
        $types .= "s";
        // Adiciona a sigla do estado à lista de parâmetros
        $params[] = $param_estado;
    }
}

// Se existirem condições de filtro, monta a cláusula WHERE unindo-as com AND; senão, deixa vazio
$where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";

// Monta a consulta SQL juntando a tabela cidade com a tabela estado
$sql = "SELECT c.id_cidade, c.nome, c.lat, c.lng, e.id_estado, e.sigla, e.nome AS nome_estado 
        FROM cidade c 
        INNER JOIN estado e ON c.id_estado = e.id_estado 
        $where_clause 
        $order_clause";

// Prepara a instrução SQL no MySQL para execução segura
$stmt = mysqli_prepare($conexao, $sql);
// Se houver parâmetros definidos, vincula os valores à consulta preparada
if ($types) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
// Executa a consulta no banco de dados
mysqli_stmt_execute($stmt);
// Recupera o resultado da consulta executada
$res = mysqli_stmt_get_result($stmt);

// Inicializa o array que armazenará as cidades formatadas para o retorno JSON
$cidades = [];
// Percorre cada registro retornado pelo banco de dados
while ($row = mysqli_fetch_assoc($res)) {
    // Monta o objeto de cada cidade convertendo IDs para inteiro e coordenadas para float (ou null)
    $cidades[] = [
        'id_cidade'      => intval($row['id_cidade']),
        'nome'           => $row['nome'],
        'sigla'          => $row['sigla'],
        'id_estado'      => intval($row['id_estado']),
        'nome_estado'    => $row['nome_estado'],
        'nome_completo'  => "{$row['nome']} ({$row['sigla']})",
        'lat'            => $row['lat'] !== null ? floatval($row['lat']) : null,
        'lng'            => $row['lng'] !== null ? floatval($row['lng']) : null
    ];
}

// Converte a lista de cidades para JSON sem escapar acentos e envia ao cliente
echo json_encode($cidades, JSON_UNESCAPED_UNICODE);
// Finaliza a execução do script
exit;
