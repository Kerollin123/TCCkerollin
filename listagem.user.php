<?php
// Inicia ou retoma a sessão do usuário autenticado
session_start();
// Inclui o arquivo responsável pela conexão com o banco de dados
include("conecta.php");

// Verifica se o usuário está logado na sessão atual
if (!isset($_SESSION['id_usuario'])) {
    // Exibe aviso caso não haja usuário autenticado
    echo "Usuário não logado!";
    // Interrompe a execução do restante da página
    exit;
}

// Armazena o ID do usuário/voluntário logado a partir da sessão
$id_voluntario = $_SESSION['id_usuario'];

// Monta a consulta SQL para buscar os registros vinculados ao voluntário logado
$sql = "SELECT crianca.*, usuario.nome AS nome_responsavel
        FROM usuario
        INNER JOIN usuario ON usuario.id_usuario = usuario.id_voluntario /*Junta a tabela usuário a tabela voluntario*/
        WHERE usuario.id_voluntario = '$id_voluntario'";
// Executa a consulta SQL no banco de dados e guarda o resultado
$resultado = mysqli_query($conexao, $sql);
?>
<!-- Declaração do documento em HTML5 -->
<!DOCTYPE html>
<!-- Elemento raiz da página em português -->
<html lang="pt-br">
<!-- Metadados e título da página -->
<head>
    <!-- Define a codificação UTF-8 para exibir acentos corretamente -->
    <meta charset="UTF-8">
    <!-- Título mostrado na aba do navegador -->
    <title>Listagem de usuarios</title>
</head>
<!-- Corpo da página -->
<body>

<!-- Título principal da listagem -->
<h1>usuarios</h1>
<!-- Linha horizontal separadora -->
<hr>

<?php
// Verifica se a consulta retornou pelo menos um registro
if (mysqli_num_rows($resultado) > 0) {
    // Abre a tabela HTML com borda e espaçamento interno simples
    echo "<table border='1' cellpadding='5'>";
    // Imprime a linha de cabeçalho com as colunas da tabela
    echo "<tr>
        <th>ID</th>
        <th>Nome</th>
        <th>Início</th>
        <th>Gênero</th>
        <th>Observação</th>
    </tr>";

    // Percorre cada linha retornada pelo banco de dados como array associativo
    while ($dados = mysqli_fetch_assoc($resultado)) {
        // Verifica uma única vez se o status do registro é "inativo"
        $inativo = ($dados['status'] == "inativo");

        // Inicia a linha da tabela para o registro atual
        echo "<tr>";
        // Exibe o ID do usuário
        echo "<td>" . $dados['id_usuario'] . "</td>";
        // Exibe o nome do usuário
        echo "<td>" . $dados['nome_usuario'] . "</td>";
        // Exibe o gênero
        echo "<td>" . $dados['genero'] . "</td>";
        // Exibe a observação
        echo "<td>" . $dados['observacao'] . "</td>";
        // Exibe o texto de status conforme a verificação anterior
        echo "<td>" . ($inativo ? "Inativo" : "Ativo") . "</td>";

        // Abre a célula de ações (Editar e Ativar/Inativar)
        echo "<td>";
        // Link para editar os dados do usuário selecionado
        echo "<a href='editar_usuario.php?id=" . $dados['id_usuario'] . "'>Editar</a> | ";

        // Se estiver inativo, mostra o link para ativar; caso contrário, mostra o link para inativar com confirmação
        if ($inativo) {
            echo "<a href='alterar_status.php?id=" . $dados['id_usuario'] . "&status=ativo'>Ativar</a>";
        } else {
            echo "<a href='alterar_status.php?id=" . $dados['id_usuario'] . "&status=inativo'
            onclick=\"return confirm('Deseja realmente inativar este usuario? Os dados dele não serão atualizados, mas também não serão perdidos.')\">Inativar</a>";
        }

        // Fecha a célula de ações e a linha da tabela
        echo "</td>";
        echo "</tr>";
    }

    // Fecha a tabela HTML após listar todos os registros
    echo "</table>";
} else {
    // Mensagem exibida quando não há nenhum usuário retornado pela consulta
    echo "Nenhum usuario cadastrado.";
}
?>

<!-- Linha horizontal separadora antes do link de retorno -->
<hr>
<!-- Link para voltar à página anterior do usuário -->
<a href="usuario.php">Voltar</a>
</body>
</html>
