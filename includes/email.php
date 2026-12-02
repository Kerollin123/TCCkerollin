
<?php
// Pega o ID da voluntária que acabou de ser cadastrada
$id_usuario = $conn->insert_id;

// Gera o acesso e envia o link para criar a senha
$resultado = gerarSenhaAleatoriaEEnviarRedefinicao(
    $conn,
    $id_usuario,
    $email,
    $nome
);

// Verifica se o e-mail foi enviado
if ($resultado['enviado']) {
    echo "<script>
        alert('Acesso enviado com sucesso para a voluntária!');
        window.location.href = 'voluntarios.php';
    </script>";
} else {
    echo "<script>
        alert('Voluntária cadastrada, mas o e-mail não foi enviado.');
        window.location.href = 'voluntarios.php';
    </script>";
}
?>
