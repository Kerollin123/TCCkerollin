<?php
// Faz o MySQLi lançar exceções em erros para podermos tratá-los com try/catch
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Lista de endereços de servidor a testar (localhost padrão e IP local 127.0.0.1)
$db_host_list = ["localhost", "127.0.0.1"];
// Usuário padrão do banco MySQL no WAMP
$db_user      = "root";
// Senha padrão do usuário root no WAMP (vazia localmente)
$db_pass      = "";
// Nome do banco de dados da plataforma Rede Valente
$db_name      = "rede_valente";

// Variável que guardará a conexão ativa com o MySQL
$conexao     = null;
// Guarda a mensagem do último erro caso nenhum host consiga conectar
$ultimo_erro = "";

// Função auxiliar que importa as tabelas e dados iniciais do arquivo SQL caso o banco esteja vazio
if (!function_exists('rv_importar_sql_inicial')) {
    function rv_importar_sql_inicial(mysqli $conn): void {
        // Monta o caminho completo para o arquivo .sql na mesma pasta do conecta.php
        $sql_file = __DIR__ . "/rede_valente (1).sql";
        // Se o arquivo SQL não existir, não há nada para importar
        if (!is_file($sql_file)) {
            return;
        }
        // Lê todo o conteúdo do arquivo SQL para uma string
        $sql_dump = file_get_contents($sql_file);
        // Executa todos os comandos SQL do arquivo em lote (multi_query)
        if ($sql_dump !== false && mysqli_multi_query($conn, $sql_dump)) {
            // Percorre e libera cada resultado gerado pelos vários comandos do SQL
            do {
                if ($res = mysqli_store_result($conn)) {
                    mysqli_free_result($res);
                }
            } while (mysqli_more_results($conn) && mysqli_next_result($conn));
        }
    }
}

// Tenta conectar usando cada endereço da lista até conseguir
foreach ($db_host_list as $host) {
    try {
        // Tenta abrir a conexão diretamente no banco 'rede_valente'
        $conexao = mysqli_connect($host, $db_user, $db_pass, $db_name);
        // Se conectou sem erro, sai do laço
        break;
    } catch (mysqli_sql_exception $e) {
        // Código 1049 significa "Unknown database" (o banco ainda não foi criado nesta máquina)
        if ($e->getCode() === 1049) {
            try {
                // Conecta no servidor MySQL sem escolher um banco ainda
                $conn_init = mysqli_connect($host, $db_user, $db_pass);
                // Define codificação UTF-8 completa (aceita acentos e emojis)
                mysqli_set_charset($conn_init, "utf8mb4");
                // Cria o banco de dados se ele ainda não existir
                mysqli_query($conn_init, "CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                // Seleciona o banco recém-criado como banco ativo
                mysqli_select_db($conn_init, $db_name);
                // Importa todas as tabelas e registros iniciais do arquivo .sql
                rv_importar_sql_inicial($conn_init);
                // Salva essa conexão como a conexão principal do sistema
                $conexao = $conn_init;
                // Sai do laço pois já está conectado e pronto
                break;
            } catch (mysqli_sql_exception $e_init) {
                // Registra o erro caso também falhe ao criar o banco
                $ultimo_erro = $e_init->getMessage();
            }
        } else {
            // Para outros erros de conexão (ex.: MySQL desligado), guarda a mensagem
            $ultimo_erro = $e->getMessage();
        }
    }
}

// Se não foi possível conectar em nenhum servidor, encerra exibindo o erro
if (!$conexao) {
    die("Erro de conexão com o banco de dados: " . ($ultimo_erro ?: mysqli_connect_error()));
}

// Garante que toda comunicação entre PHP e MySQL use utf8mb4
mysqli_set_charset($conexao, "utf8mb4");

// Função que garante que todas as tabelas e colunas novas existam mesmo em bancos antigos
if (!function_exists('rv_garantir_estrutura_banco')) {
    function rv_garantir_estrutura_banco(mysqli $conn): void {
        // Variável estática evita repetir essa verificação várias vezes na mesma requisição
        static $verificado = false;
        if ($verificado) {
            return;
        }
        $verificado = true;

        // Verifica se a tabela principal 'informacao' já existe; se não existir, importa o SQL inicial
        $res_tab = mysqli_query($conn, "SHOW TABLES LIKE 'informacao'");
        if (!$res_tab || mysqli_num_rows($res_tab) === 0) {
            rv_importar_sql_inicial($conn);
        }

        // Mapa de colunas obrigatórias em tabelas que evoluíram no projeto
        $necessarias = [
            'informacao' => [
                'status'          => "ADD COLUMN `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente' AFTER `ativo`",
                'id_autor'        => "ADD COLUMN `id_autor` int DEFAULT NULL AFTER `id_usuario`",
                'id_aprovador'    => "ADD COLUMN `id_aprovador` int DEFAULT NULL AFTER `id_autor`",
                'motivo_rejeicao' => "ADD COLUMN `motivo_rejeicao` text DEFAULT NULL AFTER `id_aprovador`",
                'data_criacao'    => "ADD COLUMN `data_criacao` datetime DEFAULT CURRENT_TIMESTAMP AFTER `data_publicacao`"
            ],
            'usuario' => [
                'senha_definida' => "ADD COLUMN `senha_definida` tinyint(1) NOT NULL DEFAULT 1 AFTER `tipo`",
                'token_senha'    => "ADD COLUMN `token_senha` varchar(64) DEFAULT NULL AFTER `senha_definida`",
                'token_expira'   => "ADD COLUMN `token_expira` datetime DEFAULT NULL AFTER `token_senha`"
            ]
        ];

        // Consulta o dicionário do MySQL para descobrir quais colunas já existem hoje
        $res_cols = mysqli_query(
            $conn,
            "SELECT TABLE_NAME, COLUMN_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('informacao', 'usuario')"
        );

        // Organiza as colunas encontradas em um array associativo para busca rápida
        $existentes = [];
        if ($res_cols) {
            while ($row = mysqli_fetch_assoc($res_cols)) {
                $existentes[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
            }
        }

        // Marca se a coluna 'status' precisou ser criada agora na tabela 'informacao'
        $adicionou_status_info = false;
        // Percorre cada tabela verificando se falta alguma coluna da lista
        foreach ($necessarias as $tabela => $colunas) {
            // Se a tabela não existir, pula para a próxima
            if (!isset($existentes[$tabela])) {
                continue;
            }
            // Lista de comandos ADD COLUMN necessários para esta tabela
            $alters = [];
            foreach ($colunas as $col => $ddl) {
                // Se a coluna não existir no banco atual, agenda sua criação
                if (!isset($existentes[$tabela][$col])) {
                    $alters[] = $ddl;
                    if ($tabela === 'informacao' && $col === 'status') {
                        $adicionou_status_info = true;
                    }
                }
            }
            // Executa um único ALTER TABLE caso exista alguma coluna faltando
            if ($alters) {
                mysqli_query($conn, "ALTER TABLE `$tabela` " . implode(", ", $alters));
            }
        }

        // Se acabou de criar a coluna 'status', marca cards antigos como aprovados para não sumirem do site
        if ($adicionou_status_info) {
            mysqli_query(
                $conn,
                "UPDATE `informacao`
                 SET `status` = 'aprovado',
                     `id_autor` = COALESCE(`id_autor`, `id_usuario`),
                     `id_aprovador` = COALESCE(`id_aprovador`, `id_usuario`),
                     `data_criacao` = COALESCE(`data_criacao`, `data_publicacao`, NOW())"
            );
        }

        // Cria a tabela que armazena a configuração de envio de e-mail SMTP do painel admin
        mysqli_query(
            $conn,
            "CREATE TABLE IF NOT EXISTS `config_email` (
              `id` int NOT NULL DEFAULT 1,
              `mail_mode` varchar(10) NOT NULL DEFAULT 'smtp',
              `smtp_host` varchar(150) NOT NULL DEFAULT 'smtp.gmail.com',
              `smtp_port` int NOT NULL DEFAULT 587,
              `smtp_user` varchar(150) NOT NULL DEFAULT '',
              `smtp_pass` varchar(255) NOT NULL DEFAULT '',
              `mail_from` varchar(150) NOT NULL DEFAULT '',
              `mail_from_name` varchar(150) NOT NULL DEFAULT 'Rede Valente',
              `atualizado_em` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
}

// Executa a verificação automática de estrutura assim que o conecta.php é carregado
rv_garantir_estrutura_banco($conexao);
