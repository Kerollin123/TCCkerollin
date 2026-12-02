<?php
// Inicia a sessão para manter consistência com o sistema (ex.: botão de saída ou painel)
session_start();
// Carrega a conexão com o banco de dados MySQL (também cria/atualiza tabelas se necessário)
require_once "conecta.php";
// Garante codificação UTF-8 para suportar acentos e caracteres especiais
mysqli_set_charset($conexao, "utf8mb4");

// Função auxiliar para executar um SELECT e retornar todas as linhas já formatadas em array
function rv_listar(mysqli $conn, string $sql, ?callable $formatar = null): array {
    // Executa a consulta SQL no banco
    $res = mysqli_query($conn, $sql);
    // Inicializa a lista de retorno vazia
    $itens = [];
    // Se a consulta falhar ou vier vazia, retorna o array vazio
    if (!$res) return $itens;
    // Percorre cada linha retornada pelo banco
    while ($row = mysqli_fetch_assoc($res)) {
        // Aplica a função de formatação caso tenha sido informada, ou usa a linha direta
        $itens[] = $formatar ? $formatar($row) : $row;
    }
    return $itens;
}

// 1. Busca todos os estados em ordem alfabética para preencher o select do formulário de voluntários
$estados_lista = rv_listar($conexao, "SELECT id_estado, nome, sigla FROM estado ORDER BY nome ASC");

// 2. Busca todas as cidades com suas coordenadas (lat/lng) e sigla do estado para o autocomplete do mapa
$todas_cidades = rv_listar(
    $conexao,
    "SELECT c.id_cidade, c.nome, c.lat, c.lng, e.sigla, e.id_estado,
            CONCAT(c.nome, ' (', e.sigla, ')') AS nome_completo
     FROM cidade c
     INNER JOIN estado e ON c.id_estado = e.id_estado
     ORDER BY c.nome ASC",
    // Converte IDs para inteiro e coordenadas para número decimal (float) para o JSON do JavaScript
    fn($cid) => [
        'id_cidade'     => intval($cid['id_cidade']),
        'nome'          => $cid['nome'],
        'sigla'         => $cid['sigla'],
        'id_estado'     => intval($cid['id_estado']),
        'nome_completo' => $cid['nome_completo'],
        'lat'           => $cid['lat'] !== null ? floatval($cid['lat']) : null,
        'lng'           => $cid['lng'] !== null ? floatval($cid['lng']) : null,
    ]
);

// 3. Busca instituições ativas e verificadas com cidade, estado e coordenadas para o mapa e lista
$instituicoes = rv_listar(
    $conexao,
    "SELECT i.id_instituicao, i.nome, i.tipo, i.descricao, i.telefone, i.email,
            i.endereco, i.bairro, i.id_bairro, i.cep, i.horario_funcionamento, i.lat, i.lng,
            c.id_cidade, c.nome AS nome_cidade, c.lat AS cidade_lat, c.lng AS cidade_lng,
            e.id_estado, e.sigla
     FROM instituicao i
     INNER JOIN cidade c ON i.id_cidade = c.id_cidade
     INNER JOIN estado e ON c.id_estado = e.id_estado
     WHERE i.ativo = 1 AND i.verificado = 1
     ORDER BY i.id_instituicao DESC",
    // Padroniza tipos numéricos e campos opcionais antes de enviar para o JavaScript
    fn($row) => [
        'id_instituicao'        => intval($row['id_instituicao']),
        'nome'                  => $row['nome'],
        'tipo'                  => $row['tipo'],
        'descricao'             => $row['descricao'],
        'telefone'              => $row['telefone'],
        'email'                 => $row['email'],
        'endereco'              => $row['endereco'],
        'bairro'                => $row['bairro'] ?? '',
        'id_bairro'             => $row['id_bairro'] ? intval($row['id_bairro']) : null,
        'cep'                   => $row['cep'] ?? '',
        'horario_funcionamento' => $row['horario_funcionamento'],
        'lat'                   => $row['lat'] !== null ? floatval($row['lat']) : null,
        'lng'                   => $row['lng'] !== null ? floatval($row['lng']) : null,
        'id_cidade'             => intval($row['id_cidade']),
        'nome_cidade'           => $row['nome_cidade'],
        'cidade_lat'            => $row['cidade_lat'] !== null ? floatval($row['cidade_lat']) : null,
        'cidade_lng'            => $row['cidade_lng'] !== null ? floatval($row['cidade_lng']) : null,
        'id_estado'             => intval($row['id_estado']),
        'sigla'                 => $row['sigla'],
    ]
);

// 4. Busca voluntárias aprovadas e que autorizaram exibição para aparecerem no mapa por cidade
$voluntarios = rv_listar(
    $conexao,
    "SELECT v.id_inscricao, v.nome, v.email, v.telefone, v.area_atuacao,
            v.id_cidade, c.nome AS nome_cidade, c.lat AS cidade_lat, c.lng AS cidade_lng,
            e.id_estado, e.sigla
     FROM voluntario_inscricao v
     INNER JOIN cidade c ON v.id_cidade = c.id_cidade
     INNER JOIN estado e ON v.id_estado = e.id_estado
     WHERE v.status = 'aprovado' AND v.autorizacao = 1
     ORDER BY v.nome ASC",
    // Usa as coordenadas da cidade (no JS é aplicado leve deslocamento para proteger a privacidade)
    fn($v) => [
        'id_inscricao' => intval($v['id_inscricao']),
        'nome'         => $v['nome'],
        'email'        => $v['email'],
        'telefone'     => $v['telefone'],
        'area_atuacao' => $v['area_atuacao'],
        'id_cidade'    => intval($v['id_cidade']),
        'nome_cidade'  => $v['nome_cidade'],
        'sigla'        => $v['sigla'],
        'lat'          => $v['cidade_lat'] !== null ? floatval($v['cidade_lat']) : null,
        'lng'          => $v['cidade_lng'] !== null ? floatval($v['cidade_lng']) : null,
    ]
);

// 5. Busca os cards informativos da seção "Direitos e benefícios" já aprovados pela moderação
$informacoes = rv_listar($conexao, "SELECT * FROM informacao WHERE ativo = 1 AND status = 'aprovado' ORDER BY codigo ASC");

// 6. Busca profissionais de apoio psicológico/jurídico aprovados para exibir na seção de psicologia
$profissionais_aprovados = rv_listar(
    $conexao,
    "SELECT p.id_profissional, p.id_cidade, p.nome, p.tipo_profissional, p.crp, p.especialidade,
            p.descricao, p.telefone, p.email, p.modalidade, c.nome AS nome_cidade, e.sigla,
            c.lat AS cidade_lat, c.lng AS cidade_lng
     FROM profissional p
     INNER JOIN cidade c ON p.id_cidade = c.id_cidade
     INNER JOIN estado e ON c.id_estado = e.id_estado
     WHERE p.ativo = 1 AND p.aprovado = 1
     ORDER BY p.id_profissional DESC"
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Codificação UTF-8 e ajuste de escala para celulares e tablets -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título e descrição exibidos na aba do navegador e buscadores -->
    <title>Rede Valente — Acolher e Fortalecer | Informação, Proteção e Apoio</title>
    <meta name="description" content="A Rede Valente conecta mulheres a informações, serviços e redes de apoio para que possam encontrar orientação e buscar ajuda com segurança, respeito e dignidade.">

    <!-- Carrega as fontes Playfair Display (títulos) e Plus Jakarta Sans (textos) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Folha de estilo da biblioteca Leaflet para renderizar o mapa interativo -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>

    <!-- Folha de estilo principal do projeto -->
    <link rel="stylesheet" href="assets/css/style.css">

    <!-- Exporta os dados vindos do MySQL para variáveis globais acessadas pelo main.js -->
    <script>
        // Lista de instituições verificadas para pinos e listagem do mapa
        window.REDE_VALENTE_INSTITUICOES = <?= json_encode($instituicoes, JSON_UNESCAPED_UNICODE) ?>;
        // Lista de voluntárias aprovadas para exibição no mapa e cards da cidade
        window.REDE_VALENTE_VOLUNTARIOS = <?= json_encode($voluntarios, JSON_UNESCAPED_UNICODE) ?>;
        // Lista completa de cidades para o campo de busca automática (autocomplete)
        window.REDE_VALENTE_CIDADES = <?= json_encode($todas_cidades, JSON_UNESCAPED_UNICODE) ?>;
        // Textos completos dos cards de direitos para abrir no modal de leitura
        window.REDE_VALENTE_INFOS = <?= json_encode($informacoes, JSON_UNESCAPED_UNICODE) ?>;
        // Profissionais aprovados para exibição contextualizada
        window.REDE_VALENTE_PROFISSIONAIS = <?= json_encode($profissionais_aprovados, JSON_UNESCAPED_UNICODE) ?>;
    </script>
</head>
<body id="inicio">

    <!-- ======================================================================
         CABEÇALHO E MENU DE NAVEGAÇÃO PRINCIPAL
         ====================================================================== -->
    <header class="site-header">
        <div class="navbar-container">
            <!-- Logotipo clicável que retorna ao topo -->
            <a href="index.php" class="brand-wrapper">
                <div class="brand-icon-svg">
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path>
                        <path d="M12 8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"></path>
                    </svg>
                </div>
                <div class="brand-text-block">
                    <span class="brand-name">Rede Valente</span>
                    <span class="brand-motto">Acolher e Fortalecer</span>
                </div>
            </a>

            <!-- Links âncora que levam suavemente para cada seção da página -->
            <nav>
                <ul class="nav-links-list">
                    <li><a href="#inicio" class="nav-link-item">Início</a></li>
                    <li><a href="#direitos" class="nav-link-item">Direitos e benefícios</a></li>
                    <li><a href="#como-ajudamos" class="nav-link-item">Como ajudamos</a></li>
                    <li><a href="#contatos" class="nav-link-item">Contatos</a></li>
                    <li><a href="#voluntario" class="nav-link-item">Quero ser voluntário</a></li>
                </ul>
            </nav>

            <!-- Botões de ação rápida no canto direito do cabeçalho -->
            <div class="header-actions">
                <!-- Rola até o mapa interativo -->
                <a href="#instituicoes" class="btn-pill-wine">Instituições próximas</a>
                <!-- Botão de emergência para fechar/redirecionar imediatamente (ou ESC 2x) -->
                <button type="button" class="btn-pill-quick-exit js-quick-exit" title="Sair imediatamente por segurança (ESC 2x)">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    Saída rápida
                </button>
                <!-- Botão hambúrguer exibido somente em telas pequenas (celular) -->
                <button type="button" class="mobile-menu-toggle" aria-label="Abrir menu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                </button>
            </div>
        </div>
    </header>

    <!-- ======================================================================
         SEÇÃO INICIAL (HERO) DE BOAS-VINDAS E SEGURANÇA
         ====================================================================== -->
    <section class="hero-section">
        <div class="hero-grid">
            <!-- Coluna esquerda: título, texto de apoio, botões e dica de navegação anônima -->
            <div class="hero-content">
                <span class="section-tag">INFORMAÇÃO, PROTEÇÃO E AUTONOMIA</span>
                <h1 class="hero-title">Você não<br>está<br>sozinha.</h1>
                <p class="hero-description">
                    A Rede Valente conecta mulheres a informações, serviços e redes de apoio para que possam encontrar orientação e buscar ajuda com segurança, respeito e dignidade.
                </p>

                <!-- Botões principais de atalho -->
                <div class="hero-actions-row">
                    <a href="#contatos" class="btn-pill-wine">Contatos &rarr;</a>
                    <a href="#como-ajudamos" class="btn-pill-cream">Conheça a Rede Valente</a>
                </div>

                <!-- Alerta de segurança digital em dispositivos compartilhados -->
                <div class="hero-safety-pill">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <p>Em um dispositivo compartilhado, considere usar uma janela anônima e apagar o histórico de navegação quando isso for seguro para você.</p>
                </div>
            </div>

            <!-- Coluna direita: imagem em arco e selo motivacional -->
            <div class="hero-illustration-wrapper">
                <div class="hero-arch-card">
                    <img src="assets/img/mulheres-rede.jpg" alt="Mulheres unidas e fortalecidas — Rede Valente">
                </div>
                <div class="hero-badge-corner">Coragem também é <strong>pedir apoio</strong></div>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO SOBRE O PROJETO ("COMO AJUDAMOS")
         ====================================================================== -->
    <section class="about-section" id="como-ajudamos">
        <div class="about-container">
            <div>
                <span class="section-tag">SOBRE O PROJETO</span>
                <h2 class="about-title">Acolhimento começa com informação segura.</h2>
            </div>
            <div class="about-text">
                <p>A Rede Valente é uma plataforma de apoio psicológico e social que organiza direitos, serviços e caminhos de proteção em um só lugar.</p>
                <p>Respeitamos o tempo, a privacidade e as decisões de cada mulher. O acesso a todas as informações e contatos é completamente livre, sem exigência de cadastro ou fornecimento de dados pessoais.</p>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO DE DIREITOS E BENEFÍCIOS (CARDS CARREGADOS DO BANCO)
         ====================================================================== -->
    <section class="rights-section" id="direitos">
        <div class="rights-container">
            <div class="rights-header">
                <div>
                    <span class="section-tag">DIREITOS E BENEFÍCIOS</span>
                    <h2 class="rights-title">Informação clara para escolhas mais seguras.</h2>
                </div>
                <div class="rights-subtitle">Conteúdo em linguagem acessível, sempre acompanhado de uma fonte para consulta.</div>
            </div>

            <!-- Grade com os cards informativos aprovados -->
            <div class="rights-grid">
                <?php if (!empty($informacoes)): ?>
                    <?php foreach ($informacoes as $info): ?>
                        <!-- Card individual clicável para abrir o texto completo no modal -->
                        <div class="rights-card">
                            <div>
                                <div class="rights-card-top">
                                    <div class="rights-icon-box">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                                    </div>
                                    <span class="rights-number"><?= htmlspecialchars($info['codigo'] ?? '01') ?></span>
                                </div>
                                <h3 class="rights-card-title"><?= htmlspecialchars($info['titulo']) ?></h3>
                                <p class="rights-card-desc"><?= htmlspecialchars($info['resumo'] ?? substr($info['texto'], 0, 120) . '...') ?></p>
                            </div>
                            <div>
                                <!-- Botão que dispara a abertura do modal com os detalhes deste card -->
                                <button type="button" class="rights-card-link js-abrir-info" data-id="<?= $info['id_informacao'] ?>">
                                    Consultar informações &rarr;
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:var(--text-muted); grid-column:span 3; text-align:center;">Carregando informações oficiais...</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO DO MAPA INTERATIVO DE INSTITUIÇÕES E VOLUNTÁRIAS
         ====================================================================== -->
    <section class="map-section" id="instituicoes">
        <div class="map-header">
            <span class="section-tag">LOCALIZAÇÃO DE SERVIÇOS</span>
            <h2 class="map-title">Encontre apoio perto de você.</h2>
            <p class="map-description">Pesquise instituições cadastradas e verificadas por cidade, bairro ou endereço.</p>
        </div>

        <!-- Faixa dinâmica indicando o status da pesquisa atual (atualizada pelo main.js) -->
        <div id="map-search-indicator" class="map-status-banner status-idle">
            <div class="status-icon-wrapper">
                <span class="spinner-dot"></span>
                <svg class="status-static-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
            </div>
            <div class="status-text-content">
                <strong id="status-main-text">Instituições verificadas</strong>
                <span id="status-sub-text">Selecione uma cidade ou digite um bairro/endereço/CEP para localizar pontos de acolhimento.</span>
            </div>
        </div>

        <!-- Grade principal do mapa em 3 colunas: Filtros | Mapa Leaflet | Lista lateral -->
        <div class="map-layout-grid">
            <!-- Coluna 1: Painel de filtros por GPS, Cidade, Bairro ou Endereço/CEP -->
            <div class="map-filters-card">
                <!-- Botão para capturar localização atual via GPS do navegador -->
                <button type="button" id="btn-usar-gps" class="btn-use-gps" title="Buscar automaticamente pontos de acolhimento perto de você">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path d="M12 2v3m0 14v3M2 12h3m14 0h3"></path>
                    </svg>
                    Usar minha localização atual (GPS)
                </button>

                <!-- Filtro 1: Autocomplete de cidade -->
                <div class="filter-group">
                    <label class="filter-label" for="filtro-cidade-input">Cidade</label>
                    <div class="autocomplete-wrapper">
                        <div class="input-with-clear">
                            <input type="text" id="filtro-cidade-input" class="filter-input" placeholder="Digite para buscar cidade (ex: Rio, Po...)" autocomplete="off">
                            <button type="button" class="btn-clear-field" id="btn-limpar-cidade" title="Limpar cidade" style="display:none;">&times;</button>
                        </div>
                        <input type="hidden" id="filtro-cidade-id" value="">
                        <div id="sugestoes-cidade" class="autocomplete-dropdown"></div>
                    </div>
                </div>

                <!-- Filtro 2: Autocomplete de bairro (liberado após escolher a cidade) -->
                <div class="filter-group">
                    <label class="filter-label" for="filtro-bairro-input">Bairro</label>
                    <div class="autocomplete-wrapper">
                        <div class="input-with-clear">
                            <input type="text" id="filtro-bairro-input" class="filter-input" placeholder="Selecione uma cidade primeiro" autocomplete="off" disabled>
                            <button type="button" class="btn-clear-field" id="btn-limpar-bairro" title="Limpar bairro" style="display:none;">&times;</button>
                        </div>
                        <input type="hidden" id="filtro-bairro-nome" value="">
                        <div id="sugestoes-bairro" class="autocomplete-dropdown"></div>
                    </div>
                </div>

                <!-- Filtro 3: Busca por rua ou CEP via ViaCEP/Nominatim -->
                <div class="filter-group">
                    <label class="filter-label" for="filtro-busca">Endereço ou CEP</label>
                    <div class="search-input-wrapper">
                        <input type="text" id="filtro-busca" class="filter-input" placeholder="Rua, avenida ou CEP (ex: 01024-000)" autocomplete="off">
                        <button type="button" class="btn-search-trigger" id="btn-buscar-endereco">Buscar</button>
                    </div>
                    <span style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">Digite um CEP para preenchimento e localização automática.</span>
                </div>

                <div class="filter-disclaimer">Exibimos apenas instituições e voluntárias verificadas. Confirme o horário de atendimento antes de se deslocar.</div>
            </div>

            <!-- Coluna 2: Legenda, barra de rota OSRM e mapa interativo Leaflet -->
            <div class="map-canvas-wrapper">
                <!-- Legenda explicando cada tipo de marcador no mapa -->
                <div class="map-legend-bar">
                    <span class="legend-chip">
                        <svg class="chip-svg icon-inst" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16M9 9h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1"></path></svg>
                        Instituição de apoio
                    </span>
                    <span class="legend-chip">
                        <svg class="chip-svg icon-vol" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        Contato de voluntário
                    </span>
                    <span class="legend-chip">
                        <svg class="chip-svg icon-user" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="7"></circle><circle cx="12" cy="12" r="2"></circle></svg>
                        Sua localização
                    </span>
                </div>

                <!-- Barra superior exibida quando uma rota (até instituição ou voluntária) está traçada -->
                <div id="map-route-panel" class="map-route-panel" style="display:none;">
                    <div class="route-panel-info">
                        <div class="route-panel-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="3 11 22 2 13 21 11 13 3 11"></polygon></svg>
                            <strong id="route-dest-name">Trajeto até o destino</strong>
                        </div>
                        <div class="route-panel-metrics" id="route-metrics">Calculando distância e tempo de deslocamento...</div>
                    </div>
                    <!-- Botões para abrir o trajeto no Google Maps, Waze ou encerrar a rota -->
                    <div class="route-panel-actions">
                        <a id="btn-rota-gmaps" href="#" target="_blank" rel="noopener" class="btn-route-ext btn-gmaps">Google Maps</a>
                        <a id="btn-rota-waze" href="#" target="_blank" rel="noopener" class="btn-route-ext btn-waze">Waze</a>
                        <button type="button" id="btn-limpar-rota" class="btn-clear-route" title="Encerrar trajeto e remover rota">Encerrar rota</button>
                    </div>
                </div>

                <!-- Div onde o mapa Leaflet é inicializado pelo main.js -->
                <div id="mapa-interativo"></div>
            </div>

            <!-- Coluna 3: Lista de resultados com abas (Todas / Próximas / Na cidade) -->
            <div class="map-results-card">
                <div class="results-header-container">
                    <div class="results-header-info" id="total-instituicoes-encontradas"><?= count($instituicoes) ?> instituições encontradas</div>
                    <div class="results-tab-filter">
                        <button type="button" class="tab-filter-btn active" data-tab="todos">Todas (<span id="count-todos"><?= count($instituicoes) ?></span>)</button>
                        <button type="button" class="tab-filter-btn" data-tab="proximas">Próximas (<span id="count-proximas">0</span>)</button>
                        <button type="button" class="tab-filter-btn" data-tab="cidade">Na cidade (<span id="count-cidade">0</span>)</button>
                    </div>
                </div>
                <div class="results-scroll-list" id="lista-resultados-instituicoes">
                    <!-- Cards inseridos dinamicamente pelo script main.js -->
                </div>
            </div>
        </div>

        <!-- Seção de voluntárias disponíveis na cidade selecionada (exibida pelo JS ao filtrar) -->
        <div id="secao-voluntarios-cidade" class="voluntarios-cidade-container" style="display:none;">
            <div class="voluntarios-cidade-header">
                <div class="vol-header-text">
                    <span class="section-tag">APOIO COMUNITÁRIO</span>
                    <h3 class="vol-cidade-title">Contatos de voluntários disponíveis na sua cidade</h3>
                    <p class="vol-cidade-desc">
                        Voluntárias e profissionais habilitadas para oferecer escuta, acolhimento e orientações iniciais com discrição e respeito.
                        Por motivos de segurança e privacidade, os atendimentos são realizados exclusivamente através dos canais de contato autorizados abaixo, sem atendimento presencial em endereços residenciais.
                    </p>
                </div>
                <div class="vol-count-badge" id="vol-cidade-count">0 voluntários disponíveis</div>
            </div>
            <div id="lista-voluntarios-cidade" class="voluntarios-grid-cards">
                <!-- Cards das voluntárias inseridos dinamicamente pelo main.js -->
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO DE APOIO PSICOLÓGICO E REDE DE PROFISSIONAIS
         ====================================================================== -->
    <section class="psy-section" id="apoio-psicologico">
        <div class="psy-container">
            <div>
                <span class="section-tag">APOIO PSICOLÓGICO</span>
                <h2 class="psy-title">Escuta sem julgamentos, no seu tempo.</h2>
                <p class="psy-description">Buscar apoio emocional pode ajudar a compreender sentimentos, reconhecer redes de proteção e planejar próximos passos. A violência nunca é culpa da vítima.</p>
                <div class="psy-alert-box">A Rede Valente apresenta caminhos e profissionais cadastrados, mas não promete atendimento imediato. Em emergência, ligue 190.</div>
            </div>

            <!-- Cartão direito listando os profissionais já aprovados -->
            <div class="psy-card-right">
                <h3 class="psy-card-title">Profissionais em cadastramento</h3>
                <p class="psy-card-text">Os perfis serão exibidos somente após conferência da equipe. Enquanto isso, procure a rede pública de saúde do seu município.</p>

                <?php if (!empty($profissionais_aprovados)): ?>
                    <div class="psy-list-items">
                        <?php foreach ($profissionais_aprovados as $prof): ?>
                            <div class="psy-single-item">
                                <span style="font-size:0.75rem; font-weight:700; color:var(--wine-primary); text-transform:uppercase;">
                                    <?= htmlspecialchars($prof['tipo_profissional']) ?> &bull; <?= htmlspecialchars($prof['crp'] ?? 'Registro Verificado') ?>
                                </span>
                                <h4 style="font-size:1.05rem; font-weight:700; color:var(--text-primary); margin:4px 0 6px;"><?= htmlspecialchars($prof['nome']) ?></h4>
                                <p style="font-size:0.85rem; color:var(--text-body); margin-bottom:8px;"><?= htmlspecialchars($prof['especialidade'] ?? '') ?></p>
                                <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.8rem; color:var(--text-muted);">
                                    <span><?= htmlspecialchars($prof['nome_cidade']) ?> (<?= htmlspecialchars($prof['sigla']) ?>)</span>
                                    <?php if ($prof['telefone']): ?>
                                        <a href="tel:<?= htmlspecialchars($prof['telefone']) ?>" style="font-weight:700; color:var(--wine-primary);">Contato &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO CANAIS OFICIAIS DE AJUDA E EMERGÊNCIA (180 E 190)
         ====================================================================== -->
    <section class="help-section" id="contatos">
        <span class="section-tag">CANAIS DE AJUDA</span>
        <h2 class="help-title">Ajuda oficial, quando você precisar.</h2>

        <!-- Cartões principais de emergência: Ligue 180 e Polícia Militar 190 -->
        <div class="help-big-cards-grid">
            <!-- Cartão 180 -->
            <div class="emergency-card-wine">
                <div>
                    <span class="emergency-card-tag">ORIENTAÇÃO E DENÚNCIA</span>
                    <div class="emergency-card-headline">
                        <span class="emergency-big-number">180</span>
                        <span class="emergency-headline-label">Central de Atendimento à Mulher</span>
                    </div>
                    <p class="emergency-card-text">Serviço gratuito para orientação, registro de denúncias e informações sobre a rede de atendimento.</p>
                </div>
                <div>
                    <a href="tel:180" class="btn-pill-emergency-white">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                        Ligar 180
                    </a>
                </div>
            </div>

            <!-- Cartão 190 -->
            <div class="emergency-card-green">
                <div>
                    <span class="emergency-card-tag">EMERGÊNCIA</span>
                    <div class="emergency-card-headline">
                        <span class="emergency-big-number">190</span>
                        <span class="emergency-headline-label">Polícia Militar</span>
                    </div>
                    <p class="emergency-card-text">Em situação de risco imediato ou emergência, procure quando possível e acione a Polícia Militar.</p>
                </div>
                <div>
                    <a href="tel:190" class="btn-pill-emergency-white">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                        Ligar 190
                    </a>
                </div>
            </div>
        </div>

        <!-- Cartões secundários: Delegacias Especializadas e Patrulha Maria da Penha -->
        <div class="help-secondary-grid">
            <div class="help-sub-card">
                <div>
                    <h3 class="help-sub-title">Delegacias especializadas</h3>
                    <p class="help-sub-text">Busque a Delegacia Especializada de Atendimento à Mulher da sua região.</p>
                </div>
                <div><a href="#instituicoes" class="rights-card-link">Ver no mapa de apoio &rarr;</a></div>
            </div>

            <div class="help-sub-card">
                <div>
                    <h3 class="help-sub-title">Patrulha Maria da Penha</h3>
                    <p class="help-sub-text">Consulte a disponibilidade e a forma de acesso no seu município para fiscalização de medidas protetivas.</p>
                </div>
                <div><a href="#direitos" class="rights-card-link">Consultar orientações &rarr;</a></div>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SEÇÃO DE INSCRIÇÃO PARA NOVAS VOLUNTÁRIAS ("FAÇA PARTE DA REDE")
         ====================================================================== -->
    <section class="volunteer-section" id="voluntario">
        <div class="volunteer-container">
            <div class="volunteer-left-col">
                <span class="section-tag section-tag-light">FAÇA PARTE DA REDE</span>
                <h2 class="volunteer-title">Sua ajuda pode transformar histórias.</h2>
                <p class="volunteer-desc">Compartilhe seu conhecimento, sua experiência ou seu tempo para fortalecer uma rede de apoio, acolhimento e informação para mulheres.</p>
                <div class="volunteer-privacy-note">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <span>Seus dados não serão exibidos publicamente e serão usados apenas para análise da inscrição.</span>
                </div>
            </div>

            <!-- Formulário de inscrição enviado via AJAX para salvar_inscricao.php -->
            <div class="volunteer-form-card">
                <div id="form-voluntario-status"></div>

                <form id="form-voluntario-inscricao" method="POST" action="salvar_inscricao.php">
                    <div class="form-grid-2col">
                        <div class="form-field">
                            <label class="form-label" for="vol-nome">Nome completo</label>
                            <input type="text" id="vol-nome" name="nome" class="form-input" required placeholder="Seu nome">
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="vol-email">E-mail</label>
                            <input type="email" id="vol-email" name="email" class="form-input" required placeholder="seu@email.com">
                        </div>
                    </div>

                    <div class="form-grid-2col">
                        <div class="form-field">
                            <label class="form-label" for="vol-tel">Telefone com DDD</label>
                            <input type="tel" id="vol-tel" name="telefone" class="form-input" required placeholder="(00) 00000-0000">
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="vol-area">Área de atuação</label>
                            <input type="text" id="vol-area" name="area_atuacao" class="form-input" required placeholder="Ex: Psicologia, Direito, Apoio...">
                        </div>
                    </div>

                    <div class="form-grid-2col">
                        <div class="form-field">
                            <label class="form-label" for="voluntario-estado">Estado</label>
                            <select id="voluntario-estado" name="id_estado" class="form-select" required>
                                <option value="">Selecione</option>
                                <?php foreach ($estados_lista as $est): ?>
                                    <option value="<?= $est['id_estado'] ?>"><?= htmlspecialchars($est['nome']) ?> (<?= htmlspecialchars($est['sigla']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="voluntario-cidade">Cidade</label>
                            <select id="voluntario-cidade" name="id_cidade" class="form-select" required>
                                <option value="">Selecione primeiro o estado</option>
                            </select>
                        </div>
                    </div>

                    <label class="checkbox-wrapper">
                        <input type="checkbox" name="autorizacao" value="1" required>
                        <span>Autorizo o uso destes dados exclusivamente para que a equipe da Rede Valente entre em contato sobre o voluntariado.</span>
                    </label>

                    <button type="submit" class="btn-submit-volunteer">Enviar inscrição</button>
                </form>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         CHAMADA FINAL ANTES DO RODAPÉ
         ====================================================================== -->
    <section class="pre-footer-callout">
        <div class="callout-box">
            <div class="callout-content">
                <span class="section-tag">ACOLHIMENTO E RESPEITO</span>
                <h2 class="callout-title">Você merece ser ouvida.</h2>
                <p class="callout-text">A Rede Valente busca facilitar o acesso à informação e aos serviços de apoio, respeitando a história, a privacidade e as decisões de cada mulher.</p>
            </div>
            <div><a href="#contatos" class="btn-pill-wine" style="font-size:0.95rem; padding:14px 28px;">Conheça as formas de buscar ajuda</a></div>
        </div>
    </section>

    <!-- ======================================================================
         RODAPÉ DO SITE PÚBLICO
         ====================================================================== -->
    <footer class="site-footer">
        <div class="footer-container">
            <div class="brand-wrapper">
                <div class="brand-icon-svg">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L3 7v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-9-5z"></path></svg>
                </div>
                <div class="brand-text-block">
                    <span class="brand-name">Rede Valente</span>
                    <span class="brand-motto">Acolher e Fortalecer</span>
                </div>
            </div>

            <div class="footer-academic-text">
                Projeto acadêmico de apoio, informação e autonomia para mulheres.<br>
                A plataforma não substitui serviços de emergência. Em perigo imediato, ligue 190.
            </div>

            <ul class="footer-nav-links">
                <li><a href="#direitos">Direitos e benefícios</a></li>
                <li><a href="#instituicoes">Instituições próximas</a></li>
                <li><a href="login.php">Painel administrativo</a></li>
            </ul>
        </div>

        <div class="footer-bottom-bar">
            <div><button type="button" class="cookie-trigger-btn">Gerenciar cookies ou desativar</button></div>
            <div>&copy; <?= date('Y') ?> Rede Valente. Todos os direitos reservados.</div>
        </div>
    </footer>

    <!-- ======================================================================
         MODAIS INTERATIVOS (CONTROLADOS PELO MAIN.JS)
         ====================================================================== -->

    <!-- Modal 1: Detalhes completos de um card da seção Direitos e Benefícios -->
    <div id="modal-info-detalhe" class="modal-backdrop">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <span id="modal-info-tag" class="section-tag" style="margin-bottom:4px;">DIREITOS</span>
                    <h3 id="modal-info-title" class="modal-title">Título da Informação</h3>
                </div>
                <button type="button" class="modal-close-btn js-close-modal">&times;</button>
            </div>
            <div id="modal-info-body" class="modal-body"></div>
            <div class="modal-footer" style="display:flex; justify-content:space-between; align-items:center;">
                <div id="modal-info-source" style="font-size:0.78rem; color:var(--text-muted);"></div>
                <button type="button" class="btn-pill-cream js-close-modal">Fechar</button>
            </div>
        </div>
    </div>

    <!-- Modal 2: Informações de contato de uma instituição do mapa -->
    <div id="modal-contato-inst" class="custom-modal-backdrop" style="display:none;">
        <div class="custom-modal-box">
            <div class="custom-modal-header">
                <div>
                    <span class="modal-badge-tag">CONTATO OFICIAL</span>
                    <h3 id="modal-contato-nome" class="modal-inst-title">Instituição de Apoio</h3>
                </div>
                <button type="button" class="btn-close-modal-inst" id="btn-fechar-modal-contato">&times;</button>
            </div>
            <div id="modal-contato-body" style="padding:22px;"></div>
        </div>
    </div>

    <!-- Modal 3: Canais de contato e botão de traçar rota até a voluntária -->
    <div id="modal-contato-voluntaria" class="custom-modal-backdrop" style="display:none;">
        <div class="custom-modal-box">
            <div class="custom-modal-header">
                <div>
                    <span class="modal-badge-tag" style="color:var(--bg-green-dark);">VOLUNTÁRIA APROVADA</span>
                    <h3 id="modal-vol-nome" class="modal-inst-title">Contato com a Voluntária</h3>
                </div>
                <button type="button" class="btn-close-modal-inst" id="btn-fechar-modal-vol">&times;</button>
            </div>
            <div id="modal-vol-body" style="padding:22px;"></div>
        </div>
    </div>

    <!-- Modal 4: Pede endereço manual de saída quando o GPS está desativado ao traçar rota -->
    <div id="modal-partida-manual" class="custom-modal-backdrop" style="display:none;">
        <div class="custom-modal-box">
            <div class="custom-modal-header">
                <div>
                    <span class="modal-badge-tag">PONTO DE PARTIDA</span>
                    <h3 class="modal-inst-title">Traçar percurso</h3>
                </div>
                <button type="button" class="btn-close-modal-inst" id="btn-fechar-modal-partida">&times;</button>
            </div>
            <div style="padding:22px;">
                <p style="font-size:0.88rem; color:var(--text-body); margin-bottom:14px; line-height:1.5;">
                    Sua localização automática não está ativa. Informe seu endereço atual, bairro ou CEP para calcularmos a rota até <strong id="modal-partida-dest-nome" style="color:var(--wine-primary);">a instituição</strong>:
                </p>
                <div class="form-field">
                    <label class="form-label" for="input-endereco-partida">Seu endereço ou CEP de saída</label>
                    <input type="text" id="input-endereco-partida" class="form-input" placeholder="Ex: Rua General Flores, Centro ou CEP 97500-000">
                </div>
                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:18px;">
                    <button type="button" class="btn-pill-cream" id="btn-cancelar-partida">Cancelar</button>
                    <button type="button" id="btn-confirmar-partida" class="btn-pill-wine">Calcular rota</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Biblioteca JavaScript do mapa Leaflet -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <!-- Script principal com cache-busting (filemtime evita cache antigo no navegador) -->
    <script src="assets/js/main.js?v=<?= filemtime(__DIR__ . '/assets/js/main.js') ?>"></script>
</body>
</html>
