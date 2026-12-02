/**
 * REDE VALENTE - SCRIPT PRINCIPAL
 * Funcionalidades: Mapa Interativo com Leaflet, Autocomplete de Cidades e Bairros,
 * Integração ViaCEP, Geocodificação Nominatim, Rotas OSRM, Indicadores de Status e Saída Rápida.
 */

// Aguarda o carregamento completo da estrutura HTML (DOM) antes de executar os scripts
document.addEventListener('DOMContentLoaded', function () {
    // Ativa o botão de Saída Rápida e o atalho de teclado (duplo ESC)
    initQuickExit();
    // Inicializa os modais informativos da seção de Direitos e Benefícios
    initRightsModals();
    // Inicializa o formulário de inscrição de voluntárias (carregamento de cidades e envio via fetch)
    initVolunteerForm();
    // Inicializa toda a seção do mapa interativo, filtros, busca e rotas
    initMapSection();
    // Ativa a abertura e fechamento do menu de navegação em telas menores (mobile)
    initMobileNav();
    // Ativa o aviso de privacidade/cookies no rodapé
    initCookieModal();
});

/* ==========================================================================
   1. SAÍDA RÁPIDA (Proteção da Mulher)
   ========================================================================== */
function initQuickExit() {
    // Seleciona todos os botões da página que acionam a saída de emergência
    const exitButtons = document.querySelectorAll('.js-quick-exit, .btn-pill-quick-exit');

    // Função auxiliar que redireciona imediatamente para uma página neutra
    function triggerQuickExit(e) {
        // Impede o comportamento padrão do link/botão, se houver evento
        if (e) e.preventDefault();
        // Substitui a página atual no histórico (impede voltar com o botão "Voltar" do navegador)
        window.location.replace('https://www.google.com.br/search?q=receitas+praticas');
    }

    // Associa o clique de cada botão de saída rápida à função de redirecionamento
    exitButtons.forEach(btn => {
        btn.addEventListener('click', triggerQuickExit);
    });

    // Armazena o instante (em milissegundos) da última vez que a tecla ESC foi pressionada
    let lastEscTime = 0;
    // Monitora teclas pressionadas em qualquer ponto da página
    document.addEventListener('keydown', function (e) {
        // Verifica se a tecla pressionada foi Escape (ESC)
        if (e.key === 'Escape') {
            // Captura o horário atual em milissegundos
            const now = Date.now();
            // Se o intervalo entre dois ESC seguidos for menor que 500ms, aciona a saída rápida
            if (now - lastEscTime < 500) {
                triggerQuickExit();
            }
            // Atualiza o registro do último ESC pressionado
            lastEscTime = now;
        }
    });
}

/* ==========================================================================
   2. MAPA INTERATIVO, AUTOCOMPLETE, ROTA (COMO CHEGAR), VOLUNTÁRIAS E STATUS
   ========================================================================== */
// Instância principal do mapa Leaflet
let leafletMap = null;
// Grupo de camadas que agrupa todos os marcadores (instituições, voluntárias e profissionais)
let mapMarkersGroup = null;
// Grupo de camadas exclusivo para desenhar a linha da rota traçada
let mapRouteLayer = null;
// Marcador pulsante que indica a posição atual da usuária (GPS ou partida manual)
let userLiveMarker = null;
// Marcador escuro que indica o endereço ou CEP pesquisado no mapa
let searchLocationMarker = null;

// Listas carregadas do PHP (via variáveis globais window.REDE_VALENTE_*)
let allInstitutions = [];
let allVolunteers = [];
let allProfissionais = [];
let allCities = [];
// Cache local de bairros já consultados por ID de cidade para evitar requisições repetidas
let cachedCityBairros = {};

// Variáveis que guardam o estado atual dos filtros aplicados pela usuária
let selectedCityId = null;
let selectedCityObj = null;
let selectedBairroNome = '';
let searchAddressQuery = '';
// Aba de filtro ativa no momento: 'todos' | 'proximas' | 'cidade'
let activeTabFilter = 'todos';

// Coordenadas atuais da usuária (preenchidas por GPS, busca ou ponto de partida manual)
let userCurrentCoords = { lat: null, lng: null };
// Identificador do monitoramento contínuo de GPS (navigator.geolocation.watchPosition)
let watchPositionId = null;
// Dados do destino da rota ativa no momento ({ lat, lng, name })
let activeRouteTarget = null;
// Destino temporário guardado caso o GPS falhe e seja necessário abrir o modal de partida manual
let pendingRouteDestination = null;

// Dicionários que associam o ID de cada instituição/voluntária ao seu marcador e coordenadas no mapa
let institutionMarkerMap = {};
let volunteerMarkerMap = {};

function initMapSection() {
    // Busca o elemento HTML que receberá o mapa Leaflet
    const mapElement = document.getElementById('mapa-interativo');
    // Se a página atual não tiver o mapa, encerra a função sem erros
    if (!mapElement) return;

    // Inicializa o mapa Leaflet centralizado em Uruguaiana/RS
    leafletMap = L.map('mapa-interativo', {
        center: [-29.7547, -57.0883], // Latitude e longitude iniciais
        zoom: 13,                     // Nível de aproximação inicial
        zoomControl: true,            // Exibe botões + e - de zoom
        scrollWheelZoom: false        // Evita zoom acidental ao rolar a página com o mouse
    });

    // Adiciona a camada visual de ruas do OpenStreetMap ao mapa
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 18
    }).addTo(leafletMap);

    // Cria e adiciona ao mapa o grupo de marcadores e o grupo da rota
    mapMarkersGroup = L.featureGroup().addTo(leafletMap);
    mapRouteLayer = L.featureGroup().addTo(leafletMap);

    // Carrega os arrays injetados pelo PHP no objeto global window, validando se são listas válidas
    if (Array.isArray(window.REDE_VALENTE_INSTITUICOES)) allInstitutions = window.REDE_VALENTE_INSTITUICOES;
    if (Array.isArray(window.REDE_VALENTE_VOLUNTARIOS)) allVolunteers = window.REDE_VALENTE_VOLUNTARIOS;
    if (Array.isArray(window.REDE_VALENTE_CIDADES)) allCities = window.REDE_VALENTE_CIDADES;
    if (Array.isArray(window.REDE_VALENTE_PROFISSIONAIS)) allProfissionais = window.REDE_VALENTE_PROFISSIONAIS;

    // Inicializa cada componente interativo da barra de busca e do mapa
    setupCityAutocomplete();
    setupBairroAutocomplete();
    setupAddressAndCepSearch();
    setupGpsButton();
    setupTabFilters();
    setupRouteClearButton();
    setupModaisInstituicaoEVoluntaria();

    // Executa a filtragem inicial e atualiza a seção de voluntárias da cidade
    filtrarPontosApoio();
    renderVoluntariosDaCidade();
}

/**
 * Atualiza o banner superior de status da pesquisa no mapa.
 * Tipos aceitos: 'searching', 'success', 'empty', 'error', 'idle'.
 */
function setMapStatus(tipo, titulo, subtexto) {
    // Busca os elementos do banner de status
    const banner = document.getElementById('map-search-indicator');
    const titleEl = document.getElementById('status-main-text');
    const subEl = document.getElementById('status-sub-text');
    // Se algum elemento não existir no DOM, interrompe a atualização
    if (!banner || !titleEl || !subEl) return;

    // Aplica a classe CSS correspondente ao estado visual (cor/ícone)
    banner.className = `map-status-banner status-${tipo}`;
    // Atualiza o título principal e a descrição de apoio
    titleEl.textContent = titulo;
    subEl.textContent = subtexto;
}

/* --------------------------------------------------------------------------
   Helpers Compartilhados de UI, Modais e Endereço
   -------------------------------------------------------------------------- */
/**
 * Registra o fechamento de um modal ao clicar nos botões de fechar ou no fundo escuro.
 */
function registrarFechamentoModal(modal, botoesFechar, aoFechar) {
    // Se o elemento modal não existir, não faz nada
    if (!modal) return;

    // Função interna executada ao fechar o modal
    const fechar = () => {
        // Oculta o modal alterando o display
        modal.style.display = 'none';
        // Executa callback extra se informado (ex.: limpar destino pendente)
        if (typeof aoFechar === 'function') aoFechar();
    };

    // Associa o evento de clique a todos os botões de fechar fornecidos
    botoesFechar.forEach(btn => {
        if (btn) btn.addEventListener('click', fechar);
    });

    // Fecha o modal caso a usuária clique fora da caixa de conteúdo (no backdrop)
    modal.addEventListener('click', e => {
        if (e.target === modal) fechar();
    });
}

/**
 * Complementa um texto de endereço com a cidade selecionada (ou ", Brasil") para melhorar a precisão no Nominatim.
 */
function complementarEnderecoComCidade(textoEndereco) {
    let queryFinal = textoEndereco;
    const textoLower = queryFinal.toLowerCase();

    // Se houver cidade selecionada e o texto ainda não contiver o nome dela, adiciona cidade e UF
    if (selectedCityObj && !textoLower.includes(selectedCityObj.nome.toLowerCase())) {
        queryFinal += `, ${selectedCityObj.nome} - ${selectedCityObj.sigla}, Brasil`;
    // Caso contrário, garante que "Brasil" conste na busca para restringir ao país
    } else if (!textoLower.includes('brasil')) {
        queryFinal += ', Brasil';
    }

    return queryFinal;
}

/**
 * Aplica os dados de uma cidade selecionada nos inputs do filtro e carrega seus bairros.
 */
function aplicarCidadeSelecionada(cidade, opcoes = {}) {
    // Referências aos campos de cidade e bairro no formulário de filtro
    const inputCity = document.getElementById('filtro-cidade-input');
    const hiddenCityId = document.getElementById('filtro-cidade-id');
    const btnClearCity = document.getElementById('btn-limpar-cidade');
    const inputBairro = document.getElementById('filtro-bairro-input');
    const hiddenBairroNome = document.getElementById('filtro-bairro-nome');
    const btnClearBairro = document.getElementById('btn-limpar-bairro');

    // Atualiza o estado global com o ID e o objeto completo da cidade
    selectedCityId = cidade.id_cidade;
    selectedCityObj = cidade;

    // Preenche os inputs visível e oculto da cidade e exibe o botão de limpar
    if (inputCity) inputCity.value = `${cidade.nome} (${cidade.sigla})`;
    if (hiddenCityId) hiddenCityId.value = cidade.id_cidade;
    if (btnClearCity) btnClearCity.style.display = 'block';

    // Habilita o campo de bairro e define seu valor inicial conforme o contexto (autocomplete, GPS ou CEP)
    if (inputBairro) {
        inputBairro.disabled = false;
        if (opcoes.bairroInicial) {
            inputBairro.value = opcoes.bairroInicial;
            if (hiddenBairroNome) hiddenBairroNome.value = opcoes.bairroInicial;
            selectedBairroNome = opcoes.bairroInicial;
            if (btnClearBairro) btnClearBairro.style.display = 'block';
        } else {
            inputBairro.value = '';
            inputBairro.placeholder = `Todos os bairros de ${cidade.nome} ou digite...`;
            if (opcoes.resetarCamposBairro) {
                if (hiddenBairroNome) hiddenBairroNome.value = '';
                selectedBairroNome = '';
                if (btnClearBairro) btnClearBairro.style.display = 'none';
            }
        }
    }

    // Dispara o carregamento (ou leitura do cache) dos bairros desta cidade
    carregarBairrosDaCidade(cidade.id_cidade);
}

/* --------------------------------------------------------------------------
   Configuração dos Modais (Contato Instituição, Contato Voluntária e Partida)
   -------------------------------------------------------------------------- */
function setupModaisInstituicaoEVoluntaria() {
    // 1. Configura fechamento do Modal de Contato da Instituição
    registrarFechamentoModal(
        document.getElementById('modal-contato-inst'),
        [document.getElementById('btn-fechar-modal-contato')]
    );

    // 2. Configura fechamento do Modal de Contato da Voluntária
    registrarFechamentoModal(
        document.getElementById('modal-contato-voluntaria'),
        [document.getElementById('btn-fechar-modal-vol')]
    );

    // 3. Configura o Modal de Partida Manual (exibido quando o GPS não está disponível)
    const modalPartida = document.getElementById('modal-partida-manual');
    const btnConfirmarPartida = document.getElementById('btn-confirmar-partida');
    const inputPartida = document.getElementById('input-endereco-partida');

    // Registra fechamento nos botões X e Cancelar, limpando o destino pendente
    registrarFechamentoModal(
        modalPartida,
        [document.getElementById('btn-fechar-modal-partida'), document.getElementById('btn-cancelar-partida')],
        () => { pendingRouteDestination = null; }
    );

    // Se o botão de confirmar e o input existirem, configura a busca do endereço de partida
    if (btnConfirmarPartida && inputPartida) {
        btnConfirmarPartida.addEventListener('click', function () {
            // Remove espaços extras do endereço/CEP digitado
            const partidaTexto = inputPartida.value.trim();
            // Valida se a usuária preencheu o campo
            if (!partidaTexto) {
                alert('Por favor, informe seu endereço atual ou CEP de saída.');
                inputPartida.focus();
                return;
            }

            // Se não houver destino pendente, apenas fecha o modal
            if (!pendingRouteDestination) {
                if (modalPartida) modalPartida.style.display = 'none';
                return;
            }

            // Salva a referência do destino antes de limpar e fechar o modal
            const dest = pendingRouteDestination;
            pendingRouteDestination = null;
            if (modalPartida) modalPartida.style.display = 'none';

            // Atualiza o status no mapa informando que o endereço de saída está sendo localizado
            setMapStatus('searching', 'Localizando ponto de partida...', `Pesquisando localização de "${partidaTexto}" para traçar a rota...`);

            // Extrai apenas números para verificar se a usuária digitou um CEP (8 dígitos)
            const apenasDigitos = partidaTexto.replace(/\D/g, '');
            if (apenasDigitos.length === 8) {
                // Consulta os dados do CEP na API pública do ViaCEP
                fetch(`https://viacep.com.br/ws/${apenasDigitos}/json/`)
                    .then(res => res.json())
                    .then(cepData => {
                        // Se o CEP não existir, tenta geocodificar o texto original no Nominatim
                        if (cepData.erro) {
                            geocodificarPartidaNominatim(partidaTexto, dest);
                            return;
                        }
                        // Monta o endereço completo retornado pelo ViaCEP e envia ao Nominatim
                        const endCompleto = `${cepData.logradouro || ''}, ${cepData.bairro || ''}, ${cepData.localidade} - ${cepData.uf}, Brasil`;
                        geocodificarPartidaNominatim(endCompleto, dest);
                    })
                    .catch(() => {
                        // Em caso de falha de rede no ViaCEP, tenta diretamente via Nominatim
                        geocodificarPartidaNominatim(partidaTexto, dest);
                    });
            } else {
                // Para endereços comuns (rua/bairro), complementa com a cidade selecionada e geocodifica
                geocodificarPartidaNominatim(complementarEnderecoComCidade(partidaTexto), dest);
            }
        });

        // Permite confirmar o ponto de partida pressionando a tecla Enter no campo de texto
        inputPartida.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                btnConfirmarPartida.click();
            }
        });
    }
}

/**
 * Converte o endereço de partida informado manualmente em coordenadas geográficas via Nominatim.
 */
function geocodificarPartidaNominatim(queryStr, dest) {
    // Monta a URL de pesquisa no Nominatim restrita ao Brasil (countrycodes=br) com no máximo 1 resultado
    const url = `https://nominatim.openstreetmap.org/search?format=json&countrycodes=br&limit=1&q=${encodeURIComponent(queryStr)}`;

    // Faz a requisição HTTP pedindo retorno em português
    fetch(url, { headers: { 'Accept-Language': 'pt-BR' } })
        .then(res => res.json())
        .then(resList => {
            // Verifica se a API retornou ao menos uma coordenada válida
            if (resList && resList.length > 0) {
                const item = resList[0];
                // Converte latitude e longitude de texto para número decimal
                const startLat = parseFloat(item.lat);
                const startLng = parseFloat(item.lon);
                // Salva a posição inicial como coordenada atual da usuária
                userCurrentCoords = { lat: startLat, lng: startLng };
                // Exibe o marcador do usuário no ponto de saída
                atualizarMarcadorUsuario(startLat, startLng, 'Ponto de partida informado');
                // Traça a rota do ponto informado até o destino escolhido
                executarTracadoDeRota(startLat, startLng, dest.lat, dest.lng, dest.nome);
            } else {
                // Se não encontrou o endereço, informa no banner e abre opções externas (Google Maps / Waze)
                setMapStatus('empty', 'Endereço de partida não localizado.', 'Não foi possível encontrar este endereço no mapa. Você pode abrir o trajeto diretamente no Google Maps ou Waze.');
                abrirPainelRotaSemGps(dest.lat, dest.lng, dest.nome);
            }
        })
        .catch(err => {
            // Em erro de conexão, registra no console e exibe o painel de apps externos
            console.warn('Erro ao geocodificar partida:', err);
            setMapStatus('empty', 'Falha na pesquisa de endereço.', 'Abrindo opções externas de rota...');
            abrirPainelRotaSemGps(dest.lat, dest.lng, dest.nome);
        });
}

/* --------------------------------------------------------------------------
   Tabs de Filtragem (Todas | Próximas | Na cidade)
   -------------------------------------------------------------------------- */
function setupTabFilters() {
    // Seleciona todos os botões das abas de filtragem
    const tabBtns = document.querySelectorAll('.tab-filter-btn');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            // Remove a classe 'active' de todas as abas
            tabBtns.forEach(b => b.classList.remove('active'));
            // Marca apenas a aba clicada como ativa
            this.classList.add('active');
            // Atualiza o estado da aba selecionada (padrão: 'todos')
            activeTabFilter = this.getAttribute('data-tab') || 'todos';
            // Re-renderiza os resultados sem forçar re-enquadramento do zoom
            filtrarPontosApoio(false);
        });
    });
}

/* --------------------------------------------------------------------------
   Botão de Localização em Tempo Real (GPS)
   -------------------------------------------------------------------------- */
function setupGpsButton() {
    // Localiza o botão "Usar minha localização"
    const btnGps = document.getElementById('btn-usar-gps');
    if (!btnGps) return;

    btnGps.addEventListener('click', function () {
        // Verifica se o navegador possui suporte à API de Geolocalização
        if (!navigator.geolocation) {
            setMapStatus('empty', 'Recurso não suportado', 'Seu navegador não possui suporte a geolocalização. Digite sua cidade ou endereço manualmente.');
            return;
        }

        // Informa visualmente que a localização está sendo obtida
        setMapStatus('searching', 'Buscando sua localização...', 'Obtendo coordenadas do dispositivo para identificar apoio próximo...');

        // Solicita a posição única atual do dispositivo
        navigator.geolocation.getCurrentPosition(
            function (position) {
                // Extrai latitude e longitude retornadas pelo GPS
                const uLat = position.coords.latitude;
                const uLng = position.coords.longitude;
                userCurrentCoords = { lat: uLat, lng: uLng };

                // Cria ou atualiza o marcador da usuária no mapa
                atualizarMarcadorUsuario(uLat, uLng, 'Você está aqui');

                // Procura qual cidade cadastrada no banco fica mais próxima das coordenadas do GPS
                let cidadeMaisProxima = null;
                let menorDistancia = Infinity;

                allCities.forEach(c => {
                    if (c.lat && c.lng) {
                        // Calcula a distância em km usando a fórmula de Haversine
                        const d = calcularDistanciaHaversine(uLat, uLng, c.lat, c.lng);
                        if (d < menorDistancia) {
                            menorDistancia = d;
                            cidadeMaisProxima = c;
                        }
                    }
                });

                // Se a cidade cadastrada mais próxima estiver dentro de um raio de 80 km, seleciona-a automaticamente
                if (cidadeMaisProxima && menorDistancia <= 80) {
                    aplicarCidadeSelecionada(cidadeMaisProxima);
                    setMapStatus('success', 'Localização identificada!', `Identificamos sua proximidade com ${cidadeMaisProxima.nome} (${cidadeMaisProxima.sigla}). Localizando instituições e voluntárias...`);
                } else {
                    setMapStatus('success', 'Localização identificada!', 'Sua posição foi marcada no mapa. Confira os pontos de apoio mais próximos.');
                }

                // Move suavemente a câmera do mapa para a posição da usuária
                if (leafletMap) {
                    leafletMap.flyTo([uLat, uLng], 14, { duration: 1.2 });
                }

                // Atualiza a lista de instituições, marcadores e voluntárias da cidade
                filtrarPontosApoio();
                renderVoluntariosDaCidade();
            },
            function (error) {
                // Caso a usuária negue permissão ou ocorra timeout, orienta preenchimento manual
                console.warn('Erro ao obter GPS:', error);
                setMapStatus('empty', 'Não foi possível identificar sua localização.', 'Verifique a permissão de localização do seu dispositivo ou informe sua cidade e endereço manualmente.');
            },
            // Configurações de precisão alta, tempo máximo de 10s e cache de até 30s
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 }
        );
    });
}

/**
 * Cria ou move o marcador pulsante que representa a localização atual da usuária no mapa.
 */
function atualizarMarcadorUsuario(lat, lng, popupText) {
    if (!leafletMap) return;

    // Se o marcador já existe, apenas move sua coordenada sem recriá-lo
    if (userLiveMarker) {
        userLiveMarker.setLatLng([lat, lng]);
    } else {
        // Define um ícone HTML personalizado com animação pulsante em CSS
        const userIcon = L.divIcon({
            className: 'custom-user-pin',
            html: '<div class="user-pulse-marker" title="Sua localização atual"></div>',
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });
        // Cria o marcador com zIndex elevado para ficar acima dos demais pins e vincula o popup
        userLiveMarker = L.marker([lat, lng], { icon: userIcon, zIndexOffset: 1000 })
            .addTo(leafletMap)
            .bindPopup(`<strong>${escapeHtml(popupText || 'Sua localização atual')}</strong><br><span style="font-size:0.75rem; color:#666;">Ponto de partida para rotas</span>`);
    }
}

/**
 * Gera um link direto do WhatsApp (wa.me) com mensagem pré-preenchida, caso o telefone tenha DDD + número (>= 10 dígitos).
 */
function gerarLinkWhatsapp(telefone, mensagem) {
    // Remove qualquer caractere que não seja dígito (parênteses, traços, espaços)
    const telLimpo = (telefone || '').replace(/\D/g, '');
    // Valida se há ao menos 10 dígitos (DDD + número)
    if (telLimpo.length < 10) return null;
    // Retorna a URL oficial do WhatsApp com código do Brasil (+55) e mensagem codificada
    return `https://wa.me/55${telLimpo}?text=${encodeURIComponent(mensagem)}`;
}

/**
 * Cria um ícone HTML customizado (L.divIcon) para marcadores do Leaflet (formato gota ou circular).
 */
function criarIconeMapa({ className, bgColor, size, isGota, shadow, svgHtml }) {
    // Define o estilo de borda e rotação conforme o formato do pin (gota aponta para baixo; círculo é centralizado)
    const shapeStyle = isGota
        ? 'border-radius:50% 50% 50% 0; transform:rotate(-45deg);'
        : 'border-radius:50%;';
    // Ponto de ancoragem: ponta inferior no pin gota, centro exato no pin circular
    const anchor = isGota ? [size / 2, size] : [size / 2, size / 2];
    // Posição de abertura do balão popup em relação ao ícone
    const popupAnchor = isGota ? [0, -size] : [0, -(size / 2)];

    return L.divIcon({
        className,
        html: `<div style="background-color:${bgColor}; color:#ffffff; width:${size}px; height:${size}px; ${shapeStyle} border:3px solid #ffffff; box-shadow:${shadow}; display:flex; align-items:center; justify-content:center;">${svgHtml}</div>`,
        iconSize: [size, size],
        iconAnchor: anchor,
        popupAnchor: popupAnchor
    });
}

/**
 * Retorna ícones SVG reutilizáveis para botões, cards e modais, mantendo o código HTML limpo.
 */
function svgIcon(tipo, tamanho = 14) {
    // Mapa de caminhos SVG indexados por nome semântico
    const paths = {
        user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
        chat: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>',
        whatsapp: '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>',
        phone: '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>',
        route: '<polygon points="3 11 22 2 13 21 11 13 3 11"></polygon>',
        pin: '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>',
        mail: '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline>',
        search: '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
        clock: '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        edit: '<path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>'
    };
    const body = paths[tipo] || '';
    const strokeWidth = tipo === 'clock' ? '2.5' : (tipo === 'phone' ? '2.2' : '2.2');
    return `<svg width="${tamanho}" height="${tamanho}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${strokeWidth}">${body}</svg>`;
}

/* --------------------------------------------------------------------------
   Autocomplete de Cidade (Item 1: busca instituições da cidade informada)
   -------------------------------------------------------------------------- */
function setupCityAutocomplete() {
    // Referências aos elementos do autocomplete de cidade e aos campos dependentes de bairro
    const inputCity = document.getElementById('filtro-cidade-input');
    const hiddenCityId = document.getElementById('filtro-cidade-id');
    const dropdownCity = document.getElementById('sugestoes-cidade');
    const btnClearCity = document.getElementById('btn-limpar-cidade');

    const inputBairro = document.getElementById('filtro-bairro-input');
    const hiddenBairroNome = document.getElementById('filtro-bairro-nome');
    const btnClearBairro = document.getElementById('btn-limpar-bairro');

    // Garante que o campo e o menu suspenso existam antes de registrar os eventos
    if (!inputCity || !dropdownCity) return;

    /**
     * Filtra e renderiza a lista suspensa de cidades conforme o termo digitado.
     */
    function renderCitySuggestions(termo) {
        dropdownCity.innerHTML = '';
        const termoLimpo = termo.trim().toLowerCase();

        // Se o campo estiver vazio, oculta o dropdown
        if (termoLimpo === '') {
            dropdownCity.style.display = 'none';
            return;
        }

        // Filtra municípios que começam com o termo ou o contêm no nome completo e ordena por prioridade
        const filtradas = allCities.filter(c => {
            const nomeCidade = c.nome.toLowerCase();
            const nomeCompleto = (c.nome_completo || `${c.nome} (${c.sigla})`).toLowerCase();
            return nomeCidade.startsWith(termoLimpo) || nomeCompleto.includes(termoLimpo);
        }).sort((a, b) => {
            const aStarts = a.nome.toLowerCase().startsWith(termoLimpo);
            const bStarts = b.nome.toLowerCase().startsWith(termoLimpo);
            // Prioriza cidades cujo nome começa exatamente com o texto digitado
            if (aStarts && !bStarts) return -1;
            if (!aStarts && bStarts) return 1;
            return a.nome.localeCompare(b.nome);
        });

        // Caso nenhuma cidade corresponda, exibe mensagem amigável no dropdown
        if (filtradas.length === 0) {
            dropdownCity.innerHTML = `<div class="autocomplete-empty">Nenhum município cadastrado iniciado por "<strong>${escapeHtml(termo)}</strong>".</div>`;
            dropdownCity.style.display = 'block';
            return;
        }

        // Exibe no máximo 15 sugestões para manter a lista enxuta e rápida
        filtradas.slice(0, 15).forEach(c => {
            const item = document.createElement('div');
            item.className = 'autocomplete-item';

            // Destaca visualmente o trecho correspondente ao que a usuária digitou
            const regex = new RegExp(`(${escapeRegExp(termoLimpo)})`, 'gi');
            const highlightedName = c.nome.replace(regex, '<span class="match-highlight">$1</span>');

            item.innerHTML = `
                <span>${highlightedName}</span>
                <span class="item-badge">${c.sigla}</span>
            `;

            // Ao clicar em uma sugestão, aplica a cidade selecionada
            item.addEventListener('click', function () {
                selectCity(c);
            });

            dropdownCity.appendChild(item);
        });

        dropdownCity.style.display = 'block';
    }

    /**
     * Confirma a seleção de uma cidade, habilita o filtro de bairro e centraliza o mapa.
     */
    function selectCity(c) {
        dropdownCity.style.display = 'none';
        // Atualiza os inputs e estado global da cidade, limpando qualquer bairro anterior
        aplicarCidadeSelecionada(c, { resetarCamposBairro: true });

        // Move suavemente o mapa para o centro geográfico da cidade escolhida
        if (c.lat && c.lng && leafletMap) {
            leafletMap.flyTo([c.lat, c.lng], 13, { duration: 1.2 });
        }

        // Atualiza o banner de status e aplica os filtros após breve intervalo visual
        setMapStatus('searching', 'Buscando opções na sua cidade...', `Carregando instituições e voluntárias de ${c.nome} (${c.sigla})...`);
        setTimeout(() => {
            filtrarPontosApoio();
            renderVoluntariosDaCidade();
        }, 250);
    }

    // Monitora a digitação no campo de cidade em tempo real
    inputCity.addEventListener('input', function () {
        const val = this.value;
        if (btnClearCity) btnClearCity.style.display = val ? 'block' : 'none';
        if (val.trim() === '') {
            resetCitySelection();
        } else {
            renderCitySuggestions(val);
        }
    });

    // Reexibe as sugestões ao focar no campo se já houver texto digitado
    inputCity.addEventListener('focus', function () {
        if (this.value.trim().length >= 1) {
            renderCitySuggestions(this.value);
        }
    });

    // Botão "X" para limpar a cidade selecionada e restaurar a visão geral
    if (btnClearCity) {
        btnClearCity.addEventListener('click', function () {
            resetCitySelection();
        });
    }

    /**
     * Limpa a seleção da cidade, desabilita o filtro de bairro e reexibe todos os pontos.
     */
    function resetCitySelection() {
        inputCity.value = '';
        if (hiddenCityId) hiddenCityId.value = '';
        selectedCityId = null;
        selectedCityObj = null;
        dropdownCity.style.display = 'none';
        if (btnClearCity) btnClearCity.style.display = 'none';

        // Bloqueia e limpa o campo de bairro enquanto não houver cidade escolhida
        if (inputBairro) {
            inputBairro.disabled = true;
            inputBairro.value = '';
            inputBairro.placeholder = 'Selecione uma cidade primeiro';
            if (hiddenBairroNome) hiddenBairroNome.value = '';
            selectedBairroNome = '';
            if (btnClearBairro) btnClearBairro.style.display = 'none';
        }

        // Remove marcador temporário de endereço pesquisado, se existir
        if (searchLocationMarker && leafletMap) {
            leafletMap.removeLayer(searchLocationMarker);
            searchLocationMarker = null;
        }

        // Volta o zoom do mapa para uma visão ampla do Brasil
        if (leafletMap) {
            leafletMap.flyTo([-14.2350, -51.9253], 4, { duration: 1.0 });
        }

        // Atualiza lista de instituições e oculta a seção de voluntárias da cidade
        filtrarPontosApoio();
        renderVoluntariosDaCidade();
    }

    // Fecha o dropdown caso o clique ocorra fora do input e da lista de sugestões
    document.addEventListener('click', function (e) {
        if (!inputCity.contains(e.target) && !dropdownCity.contains(e.target)) {
            dropdownCity.style.display = 'none';
        }
    });
}

/* --------------------------------------------------------------------------
   Carregar Bairros de uma Cidade específica via api_bairros.php
   -------------------------------------------------------------------------- */
function carregarBairrosDaCidade(idCidade, callback) {
    // Se os bairros desta cidade já estiverem em cache, retorna imediatamente sem nova requisição
    if (cachedCityBairros[idCidade]) {
        if (callback) callback(cachedCityBairros[idCidade]);
        return;
    }

    // Consulta o endpoint PHP que retorna os bairros cadastrados no banco para a cidade informada
    fetch(`api_bairros.php?id_cidade=${encodeURIComponent(idCidade)}`)
        .then(res => res.json())
        .then(bairros => {
            // Armazena a lista no cache garantindo que seja um array válido
            cachedCityBairros[idCidade] = Array.isArray(bairros) ? bairros : [];
            if (callback) callback(cachedCityBairros[idCidade]);
        })
        .catch(err => {
            // Em caso de falha na API, salva lista vazia em cache para evitar erro na UI
            console.error('Erro ao carregar bairros da cidade:', err);
            cachedCityBairros[idCidade] = [];
            if (callback) callback([]);
        });
}

/* --------------------------------------------------------------------------
   Autocomplete de Bairro
   -------------------------------------------------------------------------- */
function setupBairroAutocomplete() {
    // Referências aos elementos de entrada e sugestões do filtro de bairro
    const inputBairro = document.getElementById('filtro-bairro-input');
    const hiddenBairroNome = document.getElementById('filtro-bairro-nome');
    const dropdownBairro = document.getElementById('sugestoes-bairro');
    const btnClearBairro = document.getElementById('btn-limpar-bairro');

    if (!inputBairro || !dropdownBairro) return;

    /**
     * Renderiza as sugestões de bairros da cidade selecionada conforme o texto digitado.
     */
    function renderBairroSuggestions(termo) {
        dropdownBairro.innerHTML = '';
        // Não exibe bairros se nenhuma cidade estiver selecionada
        if (!selectedCityId) {
            dropdownBairro.style.display = 'none';
            return;
        }

        const bairrosDaCidade = cachedCityBairros[selectedCityId] || [];
        const termoLimpo = (termo || '').trim().toLowerCase();

        // Filtra bairros que contenham o termo digitado (ou exibe todos se estiver vazio)
        let filtrados = bairrosDaCidade;
        if (termoLimpo !== '') {
            filtrados = bairrosDaCidade.filter(b => b.nome.toLowerCase().includes(termoLimpo));
        }

        // Caso não encontre bairros correspondentes, informa no dropdown
        if (filtrados.length === 0) {
            dropdownBairro.innerHTML = `<div class="autocomplete-empty">Nenhum bairro cadastrado com "${escapeHtml(termo)}" nesta cidade.</div>`;
            dropdownBairro.style.display = 'block';
            return;
        }

        // Renderiza até 15 bairros na lista suspensa
        filtrados.slice(0, 15).forEach(b => {
            const item = document.createElement('div');
            item.className = 'autocomplete-item';

            // Destaca a parte do nome que coincide com a pesquisa
            let nomeHtml = escapeHtml(b.nome);
            if (termoLimpo !== '') {
                const regex = new RegExp(`(${escapeRegExp(termoLimpo)})`, 'gi');
                nomeHtml = b.nome.replace(regex, '<span class="match-highlight">$1</span>');
            }

            item.innerHTML = `<span>${nomeHtml}</span><span class="item-badge" style="background:#eef6f2; color:#184a3b;">Bairro</span>`;

            // Seleciona o bairro clicado e aplica o filtro
            item.addEventListener('click', function () {
                selectBairro(b.nome);
            });

            dropdownBairro.appendChild(item);
        });

        dropdownBairro.style.display = 'block';
    }

    /**
     * Define o bairro escolhido e atualiza os pontos de apoio no mapa e na lista.
     */
    function selectBairro(nome) {
        selectedBairroNome = nome;
        inputBairro.value = nome;
        if (hiddenBairroNome) hiddenBairroNome.value = nome;
        dropdownBairro.style.display = 'none';
        if (btnClearBairro) btnClearBairro.style.display = 'block';

        setMapStatus('searching', 'Buscando bairro...', `Localizando pontos no bairro ${nome}...`);
        setTimeout(() => {
            filtrarPontosApoio();
        }, 250);
    }

    // Cria versão com debounce de filtrarPontosApoio para evitar chamadas excessivas enquanto digita
    const filtrarComDebounce = debounce(filtrarPontosApoio, 300);

    // Atualiza sugestões e filtra pontos durante a digitação do bairro
    inputBairro.addEventListener('input', function () {
        const val = this.value;
        if (btnClearBairro) btnClearBairro.style.display = val ? 'block' : 'none';
        selectedBairroNome = val.trim();
        renderBairroSuggestions(val);
        filtrarComDebounce();
    });

    // Ao focar no campo de bairro, garante que os bairros da cidade estejam carregados e abre a lista
    inputBairro.addEventListener('focus', function () {
        if (selectedCityId) {
            carregarBairrosDaCidade(selectedCityId, () => {
                renderBairroSuggestions(inputBairro.value);
            });
        }
    });

    // Botão "X" para limpar apenas o filtro de bairro mantendo a cidade selecionada
    if (btnClearBairro) {
        btnClearBairro.addEventListener('click', function () {
            inputBairro.value = '';
            if (hiddenBairroNome) hiddenBairroNome.value = '';
            selectedBairroNome = '';
            dropdownBairro.style.display = 'none';
            btnClearBairro.style.display = 'none';
            filtrarPontosApoio();
        });
    }

    // Fecha o dropdown de bairros ao clicar fora dele
    document.addEventListener('click', function (e) {
        if (!inputBairro.contains(e.target) && !dropdownBairro.contains(e.target)) {
            dropdownBairro.style.display = 'none';
        }
    });
}

/* --------------------------------------------------------------------------
   Pesquisa por Endereço ou CEP com ViaCEP e Nominatim
   -------------------------------------------------------------------------- */
function setupAddressAndCepSearch() {
    // Campo de texto livre (endereço/CEP) e botão de pesquisa
    const inputBusca = document.getElementById('filtro-busca');
    const btnBuscar = document.getElementById('btn-buscar-endereco');
    if (!inputBusca) return;

    /**
     * Decide automaticamente entre busca por CEP (8 dígitos), busca textual por endereço ou filtro vazio.
     */
    function executarBuscaEnderecoOuCep() {
        const valor = inputBusca.value.trim();
        searchAddressQuery = valor;

        // Se o campo foi esvaziado, apenas refiltra os pontos sem geocodificar
        if (valor === '') {
            filtrarPontosApoio();
            return;
        }

        // Extrai apenas dígitos para detectar se foi informado um CEP brasileiro (8 números)
        const apenasDigitos = valor.replace(/\D/g, '');
        if (apenasDigitos.length === 8) {
            buscarCepViaCep(apenasDigitos);
            return;
        }

        // Caso contrário, geocodifica o texto como endereço/localidade via Nominatim
        buscarEnderecoNominatim(valor);
    }

    // Dispara a busca ao clicar na lupa
    if (btnBuscar) {
        btnBuscar.addEventListener('click', executarBuscaEnderecoOuCep);
    }

    // Dispara a busca ao pressionar Enter dentro do campo
    inputBusca.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            executarBuscaEnderecoOuCep();
        }
    });

    // Enquanto digita (após 400ms de pausa), consulta CEP se completo ou filtra localmente por texto
    inputBusca.addEventListener('input', debounce(function () {
        const val = inputBusca.value.trim();
        searchAddressQuery = val;
        const apenasDigitos = val.replace(/\D/g, '');

        if (apenasDigitos.length === 8) {
            buscarCepViaCep(apenasDigitos);
        } else {
            filtrarPontosApoio();
        }
    }, 400));
}

/**
 * Consulta um CEP na API ViaCEP, preenche cidade/bairro correspondentes e geocodifica no mapa.
 */
function buscarCepViaCep(cepLimpo) {
    setMapStatus('searching', 'Buscando CEP nos Correios...', `Consultando dados do CEP ${cepLimpo}...`);

    fetch(`https://viacep.com.br/ws/${cepLimpo}/json/`)
        .then(res => res.json())
        .then(data => {
            // O ViaCEP retorna { erro: true } quando o CEP não existe na base dos Correios
            if (data.erro) {
                setMapStatus('empty', 'CEP não encontrado.', 'Verifique os números digitados e tente novamente.');
                return;
            }

            // Verifica se a cidade retornada pelo ViaCEP está cadastrada na Rede Valente
            const cidadeMatch = allCities.find(c =>
                c.nome.toLowerCase() === data.localidade.toLowerCase() &&
                c.sigla.toLowerCase() === data.uf.toLowerCase()
            );

            // Se a cidade existir no sistema, preenche os filtros de cidade e bairro automaticamente
            if (cidadeMatch) {
                aplicarCidadeSelecionada(cidadeMatch, {
                    bairroInicial: data.bairro || '',
                    limparBairro: false
                });
            }

            // Monta o endereço completo para localizar as coordenadas exatas no Nominatim
            const enderecoCompleto = `${data.logradouro || ''}, ${data.bairro || ''}, ${data.localidade} - ${data.uf}, Brasil`;
            geocodificarLocalizacao(enderecoCompleto, `CEP ${data.cep}: ${data.logradouro || ''} ${data.bairro || ''}`);
        })
        .catch(err => {
            // Informa caso ocorra erro de rede ou indisponibilidade do ViaCEP
            console.error('Erro ao consultar ViaCEP:', err);
            setMapStatus('error', 'Falha ao consultar CEP.', 'Não foi possível conectar ao serviço de CEP neste momento.');
        });
}

/**
 * Prepara o texto de endereço digitado com a cidade atual e envia para geocodificação no Nominatim.
 */
function buscarEnderecoNominatim(textoEndereco) {
    setMapStatus('searching', 'Buscando localização no mapa...', `Pesquisando por "${textoEndereco}"...`);
    geocodificarLocalizacao(complementarEnderecoComCidade(textoEndereco), `Local pesquisado: ${textoEndereco}`);
}

/**
 * Busca coordenadas (latitude e longitude) de um endereço via Nominatim e marca o local no mapa.
 */
function geocodificarLocalizacao(queryBusca, labelMarcador) {
    const url = `https://nominatim.openstreetmap.org/search?format=json&countrycodes=br&limit=1&q=${encodeURIComponent(queryBusca)}`;

    fetch(url, { headers: { 'Accept-Language': 'pt-BR' } })
        .then(res => res.json())
        .then(resultados => {
            // Se encontrou coordenadas válidas, atualiza o marcador de pesquisa e o centro de referência
            if (resultados && resultados.length > 0) {
                const item = resultados[0];
                const lat = parseFloat(item.lat);
                const lon = parseFloat(item.lon);

                if (!isNaN(lat) && !isNaN(lon) && leafletMap) {
                    // Define o ponto encontrado como referência para cálculo de distância
                    userCurrentCoords = { lat: lat, lng: lon };

                    // Remove marcador de pesquisa anterior para manter apenas o atual
                    if (searchLocationMarker) {
                        leafletMap.removeLayer(searchLocationMarker);
                    }

                    // Cria pin escuro de lupa indicando o local pesquisado
                    const searchPinIcon = criarIconeMapa({
                        className: 'search-pin-icon',
                        bgColor: '#111111',
                        size: 32,
                        isGota: true,
                        shadow: '0 4px 14px rgba(0,0,0,0.4)',
                        svgHtml: '<svg style="transform:rotate(45deg); width:14px; height:14px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>'
                    });

                    // Adiciona o marcador ao mapa, vincula o popup e já o abre
                    searchLocationMarker = L.marker([lat, lon], { icon: searchPinIcon })
                        .addTo(leafletMap)
                        .bindPopup(`<strong>${escapeHtml(labelMarcador)}</strong><br><span style="font-size:0.8rem; color:#666;">Ponto pesquisado no mapa</span>`)
                        .openPopup();

                    // Centraliza suavemente o mapa no ponto encontrado
                    leafletMap.flyTo([lat, lon], 14, { duration: 1.2 });
                }
            }
            // Recalcula distâncias, lista de pontos e voluntárias da cidade
            filtrarPontosApoio();
            renderVoluntariosDaCidade();
        })
        .catch(err => {
            // Mesmo se a geocodificação falhar, ainda executa o filtro textual local
            console.error('Erro na geocodificação:', err);
            filtrarPontosApoio();
            renderVoluntariosDaCidade();
        });
}

/* --------------------------------------------------------------------------
   FILTRAGEM E CORREÇÃO DE ABAS E CONTAGENS (Itens 1, 2, 3 e 6)
   -------------------------------------------------------------------------- */
function filtrarPontosApoio(deveEnquadrar = true) {
    // Normaliza os textos digitados para comparação sem diferenciar maiúsculas/minúsculas
    const buscaTexto = (searchAddressQuery || '').toLowerCase().trim();
    const termoBairro = (selectedBairroNome || '').toLowerCase().trim();

    // Verifica se há coordenadas de referência (GPS, CEP ou endereço pesquisado)
    let refLat = null;
    let refLng = null;
    let temLocalizacaoUsuario = false;

    if (userCurrentCoords.lat !== null && userCurrentCoords.lng !== null) {
        refLat = userCurrentCoords.lat;
        refLng = userCurrentCoords.lng;
        temLocalizacaoUsuario = true;
    }

    // Calcula a distância (em km) e define se cada instituição se enquadra como "Próxima"
    allInstitutions.forEach(inst => {
        const iLat = parseFloat(inst.lat || inst.cidade_lat);
        const iLng = parseFloat(inst.lng || inst.cidade_lng);

        // Calcula distância pela fórmula de Haversine quando há coordenada da usuária e da instituição
        if (!isNaN(iLat) && !isNaN(iLng) && refLat !== null && refLng !== null) {
            inst.distanciaKm = calcularDistanciaHaversine(refLat, refLng, iLat, iLng);
        } else {
            inst.distanciaKm = null;
        }

        // Verifica se o bairro ou endereço da instituição corresponde ao bairro filtrado
        const bairroMatch = termoBairro && ((inst.bairro || '').toLowerCase().includes(termoBairro) || (inst.endereco || '').toLowerCase().includes(termoBairro));
        // Considera próxima se estiver a até 5.0 km de distância
        const distanciaProxima = (inst.distanciaKm !== null && inst.distanciaKm <= 5.0);

        // Marca a propriedade booleana isProxima usada nas abas e badges dos cards
        if (temLocalizacaoUsuario) {
            inst.isProxima = distanciaProxima || Boolean(bairroMatch);
        } else if (termoBairro) {
            inst.isProxima = Boolean(bairroMatch);
        } else {
            inst.isProxima = false;
        }
    });

    // 1. Filtra instituições pela cidade selecionada e pela busca textual livre
    let instNaCidade = allInstitutions.filter(inst => {
        if (selectedCityId && inst.id_cidade != selectedCityId) return false;

        if (buscaTexto) {
            const h = `${inst.nome} ${inst.tipo} ${inst.endereco} ${inst.bairro || ''} ${inst.cep || ''} ${inst.nome_cidade}`.toLowerCase();
            if (!h.includes(buscaTexto)) return false;
        }

        return true;
    });

    // Ordena os resultados: primeiro quem tem distância menor; sem distância ordena alfabeticamente
    instNaCidade.sort((a, b) => {
        if (a.distanciaKm !== null && b.distanciaKm !== null) {
            return a.distanciaKm - b.distanciaKm;
        }
        if (a.distanciaKm !== null) return -1;
        if (b.distanciaKm !== null) return 1;
        return a.nome.localeCompare(b.nome);
    });

    // 2. Separa apenas as instituições classificadas como próximas
    let instProximas = instNaCidade.filter(inst => inst.isProxima);

    // 3. Filtra voluntárias e profissionais cadastrados na cidade selecionada
    let volsNaCidade = selectedCityId ? allVolunteers.filter(v => v.id_cidade == selectedCityId) : allVolunteers;
    let profNaCidade = selectedCityId ? allProfissionais.filter(p => p.id_cidade == selectedCityId) : allProfissionais;

    // 4. Atualiza os contadores numéricos das abas ("Todas", "Próximas", "Na cidade")
    const countTodosEl = document.getElementById('count-todos');
    const countProximasEl = document.getElementById('count-proximas');
    const countCidadeEl = document.getElementById('count-cidade');
    const totalInfoEl = document.getElementById('total-instituicoes-encontradas');

    if (countTodosEl) {
        countTodosEl.textContent = selectedCityId ? instNaCidade.length : allInstitutions.length;
    }
    if (countProximasEl) {
        countProximasEl.textContent = instProximas.length;
    }
    if (countCidadeEl) {
        countCidadeEl.textContent = selectedCityId ? instNaCidade.length : 0;
    }

    // Atualiza o texto resumido no cabeçalho da lista de resultados
    if (totalInfoEl) {
        if (selectedCityObj) {
            if (instProximas.length > 0) {
                totalInfoEl.textContent = `${instProximas.length} próxima(s) e ${instNaCidade.length} na cidade de ${selectedCityObj.nome}`;
            } else if (instNaCidade.length > 0) {
                totalInfoEl.textContent = `${instNaCidade.length} instituição(ões) em ${selectedCityObj.nome} (${selectedCityObj.sigla})`;
            } else {
                const totalApoio = volsNaCidade.length + profNaCidade.length;
                totalInfoEl.textContent = `0 instituições em ${selectedCityObj.nome} • ${totalApoio} contato(s) disponível(is)`;
            }
        } else {
            totalInfoEl.textContent = `${allInstitutions.length} instituições cadastradas na rede`;
        }
    }

    // 5. Define o tipo de banner de destaque e atualiza o status superior do mapa
    let statusBannerTipo = 'normal';
    if (instProximas.length > 0) {
        statusBannerTipo = 'proxima';
        setMapStatus('success', 'Encontramos instituições próximas de você!', 'Listamos as opções mais próximas da sua localização com a distância calculada.');
    } else if (selectedCityObj) {
        statusBannerTipo = 'cidade_sem_proximas';
        setMapStatus('empty', 'Apoio disponível na sua cidade', 'Não encontramos instituições próximas à sua localização, mas você pode encontrar apoio com profissionais disponíveis na sua região.');
    } else {
        statusBannerTipo = 'normal';
        setMapStatus('idle', 'Instituições verificadas', 'Selecione uma cidade ou use sua localização para ver os pontos de acolhimento.');
    }

    // 6. Renderiza os cards na coluna lateral e os marcadores no mapa conforme a aba ativa
    renderResultadosPorAba(instNaCidade, instProximas, volsNaCidade, profNaCidade, statusBannerTipo, deveEnquadrar);
}

/* --------------------------------------------------------------------------
   Renderização Específica por Aba ("Todas", "Próximas" ou "Na cidade")
   Garante total consistência (Item 6) e exibe voluntárias quando não há próximas (Item 3)
   -------------------------------------------------------------------------- */
function renderResultadosPorAba(instNaCidade, instProximas, volsNaCidade, profNaCidade, statusBannerTipo, deveEnquadrar = true) {
    if (!mapMarkersGroup || !leafletMap) return;

    // Limpa todos os marcadores anteriores do mapa e reinicia os mapas de referência por ID
    mapMarkersGroup.clearLayers();
    institutionMarkerMap = {};
    volunteerMarkerMap = {};

    const resultsContainer = document.getElementById('lista-resultados-instituicoes');
    if (!resultsContainer) return;
    resultsContainer.innerHTML = '';

    // Lista de coordenadas que será usada ao final para enquadrar automaticamente o zoom do mapa
    const bounds = [];

    // --- BANNER DE DESTAQUE NO TOPO DA LISTA ---
    if (statusBannerTipo === 'proxima') {
        const bannerProxima = document.createElement('div');
        bannerProxima.className = 'status-big-proxima';
        bannerProxima.innerHTML = `
            <div class="status-main-headline">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                Encontramos instituições próximas de você!
            </div>
            <div class="status-sub-desc">
                Confira abaixo os locais de apoio mais próximos da sua localização, com distância estimada e rota disponível.
            </div>
        `;
        resultsContainer.appendChild(bannerProxima);
    } else if (statusBannerTipo === 'cidade_sem_proximas') {
        const bannerCidade = document.createElement('div');
        bannerCidade.className = 'status-big-cidade';
        bannerCidade.innerHTML = `
            <div class="status-main-headline">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                Não encontramos instituições próximas à sua localização, mas você pode encontrar apoio com profissionais disponíveis na sua região.
            </div>
            <div class="status-sub-desc">
                Abaixo você confere os contatos de profissionais e voluntárias cadastrados na sua cidade e as instituições disponíveis no seu município.
            </div>
        `;
        resultsContainer.appendChild(bannerCidade);
    }

    // Função auxiliar local para adicionar os pins de voluntárias e profissionais da cidade selecionada no mapa
    const adicionarMarcadoresApoioCidade = () => {
        volsNaCidade.forEach((vol, idx) => adicionarMarcadorVoluntariaNoMapa(vol, idx, bounds));
        profNaCidade.forEach((prof, idx) => adicionarMarcadorProfissionalNoMapa(prof, idx, bounds));
    };

    // --- RENDERIZAÇÃO CONFORME A ABA SELECIONADA ---

    // CASO 1: ABA "PRÓXIMAS"
    if (activeTabFilter === 'proximas') {
        if (instProximas.length > 0) {
            // Renderiza cards e marcadores apenas das instituições próximas
            instProximas.forEach(inst => {
                resultsContainer.appendChild(criarCardInstituicao(inst, true));
                adicionarMarcadorInstituicaoNoMapa(inst, bounds);
            });
            if (selectedCityId) adicionarMarcadoresApoioCidade();
        } else {
            // Quando não há próximas, exibe profissionais e voluntárias da cidade para não deixar sem apoio
            const temApoioCidade = (volsNaCidade.length > 0 || profNaCidade.length > 0);
            if (temApoioCidade) {
                renderSecaoAprofissionaisEVoluntarias(resultsContainer, profNaCidade, volsNaCidade, bounds);

                // Mantém os pins das instituições da cidade visíveis no mapa
                instNaCidade.forEach(inst => adicionarMarcadorInstituicaoNoMapa(inst, bounds));

                // Oferece botão rápido para expandir a busca para toda a cidade
                if (instNaCidade.length > 0) {
                    const btnVerCidade = document.createElement('div');
                    btnVerCidade.style.textAlign = 'center';
                    btnVerCidade.style.marginTop = '14px';
                    btnVerCidade.innerHTML = `
                        <button type="button" class="btn-buscar-cidade" onclick="buscarEmTodaCidade()">
                            ${svgIcon('search', 15)}
                            Procurar instituições em toda a cidade (${instNaCidade.length})
                        </button>
                    `;
                    resultsContainer.appendChild(btnVerCidade);
                }
            } else {
                // Exibe alerta com telefones de emergência caso não haja apoio local
                resultsContainer.innerHTML += `
                    <div class="empty-results-box">
                        <h4>Nenhuma instituição próxima encontrada</h4>
                        <p>Não identificamos pontos no raio imediato. Em caso de perigo ou urgência, utilize imediatamente o <strong>180</strong> (Central da Mulher) ou <strong>190</strong> (Polícia Militar).</p>
                    </div>
                `;
            }
        }
    }

    // CASO 2: ABA "NA CIDADE"
    else if (activeTabFilter === 'cidade') {
        if (!selectedCityId) {
            resultsContainer.innerHTML = `
                <div class="empty-results-box">
                    <h4>Nenhuma cidade selecionada</h4>
                    <p>Digite ou selecione o nome da sua cidade no campo ao lado para filtrar as instituições e voluntárias disponíveis no seu município.</p>
                </div>
            `;
        } else if (instNaCidade.length > 0) {
            instNaCidade.forEach(inst => {
                resultsContainer.appendChild(criarCardInstituicao(inst, inst.isProxima));
                adicionarMarcadorInstituicaoNoMapa(inst, bounds);
            });
            adicionarMarcadoresApoioCidade();
        } else {
            // Se a cidade ainda não tem instituição física, exibe profissionais e voluntárias
            const temApoio = (volsNaCidade.length > 0 || profNaCidade.length > 0);
            if (temApoio) {
                const noteBox = document.createElement('div');
                noteBox.innerHTML = `
                    <div style="background:#fbf5f2; border:1px solid #ebd7d0; border-radius:12px; padding:16px; margin-bottom:14px;">
                        <strong style="color:var(--text-primary); display:block; margin-bottom:4px;">Instituições físicas ainda não cadastradas nesta cidade.</strong>
                        <span style="font-size:0.82rem; color:var(--text-body);">Você pode encontrar apoio com os profissionais e voluntárias da rede disponíveis no município:</span>
                    </div>
                `;
                resultsContainer.appendChild(noteBox);
                renderSecaoAprofissionaisEVoluntarias(resultsContainer, profNaCidade, volsNaCidade, bounds);
            } else {
                resultsContainer.innerHTML = `
                    <div class="empty-results-box">
                        <h4>Nenhum ponto cadastrado</h4>
                        <p>Ainda não há serviços presenciais cadastrados em ${escapeHtml(selectedCityObj ? selectedCityObj.nome : '')}. Em caso de emergência, ligue para 180 ou 190.</p>
                    </div>
                `;
            }
        }
    }

    // CASO 3: ABA "TODAS"
    else {
        // Se há cidade selecionada sem instituições próximas, destaca no topo um contato rápido de apoio local
        if (selectedCityObj && instProximas.length === 0 && (volsNaCidade.length > 0 || profNaCidade.length > 0)) {
            const volPreviewBox = document.createElement('div');
            volPreviewBox.className = 'vol-inline-notice';
            // Prioriza o primeiro profissional disponível; se não houver, usa a primeira voluntária
            const primeiroApoio = profNaCidade.length > 0 ? profNaCidade[0] : (volsNaCidade.length > 0 ? volsNaCidade[0] : null);
            if (primeiroApoio) {
                const isProfissional = profNaCidade.length > 0;
                const nomeApoio = escapeHtml(primeiroApoio.nome);
                const areaApoio = isProfissional
                    ? escapeHtml(primeiroApoio.tipo_profissional || primeiroApoio.especialidade || 'Profissional de Saúde')
                    : escapeHtml(primeiroApoio.area_atuacao || 'Acolhimento Comunitário');
                const idBotaoPreview = isProfissional ? primeiroApoio.id_profissional : primeiroApoio.id_inscricao;
                const fnBotaoPreview = isProfissional ? 'abrirModalContatoProfissional' : 'abrirModalContatoVoluntaria';
                volPreviewBox.innerHTML = `
                    <div class="vol-inline-title">
                        ${svgIcon('user', 15)}
                        Apoio disponível em ${escapeHtml(selectedCityObj.nome)}
                    </div>
                    <div class="vol-inline-desc">
                        Você pode conversar com <strong>${nomeApoio}</strong> (${areaApoio}) de forma acolhedora e segura.
                    </div>
                    <div style="margin-top:8px;">
                        <button type="button" class="btn-entrar-contato" onclick="${fnBotaoPreview}(${idBotaoPreview})">
                            ${svgIcon('chat', 13)}
                            Entrar em contato
                        </button>
                    </div>
                `;
            }
            resultsContainer.appendChild(volPreviewBox);
        }

        // Renderiza todas as instituições da cidade selecionada ou de toda a rede
        const listaInst = selectedCityId ? instNaCidade : allInstitutions;
        if (listaInst.length > 0) {
            listaInst.forEach(inst => {
                resultsContainer.appendChild(criarCardInstituicao(inst, inst.isProxima));
                adicionarMarcadorInstituicaoNoMapa(inst, bounds);
            });
        } else if (!selectedCityId) {
            resultsContainer.innerHTML = `
                <div class="empty-results-box">
                    <h4>Nenhuma instituição encontrada</h4>
                    <p>Não encontramos instituições com os critérios informados. Em situações de perigo, ligue 180 ou 190.</p>
                </div>
            `;
        }

        // Adiciona os marcadores de voluntárias e profissionais quando houver cidade selecionada
        if (selectedCityId) {
            adicionarMarcadoresApoioCidade();
        }
    }

    // Ajusta automaticamente o zoom do mapa para enquadrar todos os pontos exibidos (exceto durante rota/busca fixa)
    if (deveEnquadrar && bounds.length > 0 && !searchLocationMarker && !activeRouteTarget) {
        leafletMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
    }
}

/* --------------------------------------------------------------------------
   CRIAR CARD DE INSTITUIÇÃO COM 3 BOTÕES (Item 5)
   - Ver localização
   - Traçar rota
   - Ver contato
   -------------------------------------------------------------------------- */
function criarCardInstituicao(inst, isProxima) {
    // Cria o container principal do card da instituição
    const cardItem = document.createElement('div');
    cardItem.className = 'institution-card-item';
    cardItem.id = `inst-item-${inst.id_instituicao}`;

    // Monta o selo de distância aproximada caso já exista coordenada de referência
    let distHtml = '';
    if (inst.distanciaKm !== null) {
        distHtml = `
            <div class="inst-dist-pill">
                ${svgIcon('clock', 12)}
                Aprox. ${inst.distanciaKm.toFixed(1)} km de você
            </div>
        `;
    }

    // Define a etiqueta de proximidade ("Próxima" ou "Na cidade")
    const isProximaBadge = isProxima
        ? '<span class="inst-tag-proxima">Próxima</span>'
        : '<span class="inst-tag-cidade">Na cidade</span>';

    // Exibe o bairro em destaque quando cadastrado
    const bairroExibicao = inst.bairro ? `<span style="font-weight:600; color:var(--wine-primary);">&bull; Bairro ${escapeHtml(inst.bairro)}</span>` : '';

    // Monta o HTML interno do card escapando todos os textos dinâmicos contra XSS
    cardItem.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
            <div class="inst-item-type">Instituição de Apoio ${bairroExibicao}</div>
            ${isProximaBadge}
        </div>
        <div class="inst-item-name">${escapeHtml(inst.nome)}</div>
        <div class="inst-item-address">${escapeHtml(inst.endereco || '')} &bull; ${escapeHtml(inst.nome_cidade || '')}/${escapeHtml(inst.sigla || '')}</div>
        ${inst.telefone ? `<div class="inst-item-contact">${svgIcon('phone', 14)} <a href="tel:${escapeHtml(inst.telefone)}" style="color:inherit;">${escapeHtml(inst.telefone)}</a></div>` : ''}
        ${distHtml}
        
        <div class="inst-card-actions-3col">
            <button type="button" class="btn-act-inst btn-ver-localizacao" onclick="focarLocalizacaoInstituicao(${inst.id_instituicao})">
                ${svgIcon('pin', 13)}
                Ver localização
            </button>
            <button type="button" class="btn-act-inst btn-tracar-rota" onclick="iniciarTrajetoAteInstituicao(${inst.id_instituicao})">
                ${svgIcon('route', 13)}
                Traçar rota
            </button>
            <button type="button" class="btn-act-inst btn-ver-contato" onclick="abrirModalContatoInstituicao(${inst.id_instituicao})">
                ${svgIcon('phone', 13)}
                Ver contato
            </button>
        </div>
    `;

    // Ao clicar no corpo do card (fora de botões/links), centraliza o mapa na instituição
    cardItem.addEventListener('click', function (e) {
        if (e.target.closest('button') || e.target.closest('a')) return;
        focarLocalizacaoInstituicao(inst.id_instituicao);
    });

    return cardItem;
}

/* --------------------------------------------------------------------------
   CRIAR CARD RESUMIDO DE VOLUNTÁRIA COM BOTÃO "ENTRAR EM CONTATO" (Item 5)
   -------------------------------------------------------------------------- */
function criarCardVoluntariaResumido(vol) {
    // Cria o container do card resumido de voluntária
    const cardVol = document.createElement('div');
    cardVol.className = 'volunteer-card-item';
    cardVol.id = `vol-item-${vol.id_inscricao}`;

    // Gera link direto do WhatsApp caso o telefone possua DDD + número válidos
    const linkWhatsapp = gerarLinkWhatsapp(
        vol.telefone,
        `Olá, ${vol.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações sobre apoio.`
    );

    cardVol.innerHTML = `
        <div class="vol-tag-label">
            ${svgIcon('user', 14)}
            Contato de voluntário autorizado
        </div>
        <div class="vol-nome-strong">${escapeHtml(vol.nome)}</div>
        <div class="vol-area-tag">Área: <strong>${escapeHtml(vol.area_atuacao || 'Acolhimento Comunitário')}</strong></div>
        <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:8px;">
            Atuação em <strong>${escapeHtml(vol.nome_cidade)} - ${escapeHtml(vol.sigla)}</strong>
        </div>
        <div class="vol-privacy-notice">
            Acolhimento sigiloso realizado pelos canais autorizados abaixo. Não há atendimento presencial em residência.
        </div>
        
        <div class="vol-card-actions-row">
            <button type="button" class="btn-entrar-contato" onclick="abrirModalContatoVoluntaria(${vol.id_inscricao})">
                ${svgIcon('chat', 14)}
                Entrar em contato
            </button>
            <div class="vol-contact-actions">
                ${linkWhatsapp ? `
                    <a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp" title="WhatsApp">
                        ${svgIcon('whatsapp', 13)}
                        WhatsApp
                    </a>
                ` : ''}
                ${vol.telefone ? `
                    <a href="tel:${escapeHtml(vol.telefone)}" class="btn-vol-contact btn-vol-tel" title="Ligar">
                        ${svgIcon('phone', 13)}
                        Ligar
                    </a>
                ` : ''}
            </div>
        </div>
    `;

    return cardVol;
}

/* --------------------------------------------------------------------------
   CRIAR CARD DE PROFISSIONAL (psicólogo, assistente social, etc)
   -------------------------------------------------------------------------- */
function criarCardProfissional(prof) {
    // Cria o container do card de profissional verificado
    const cardProf = document.createElement('div');
    cardProf.className = 'prof-card-box';
    cardProf.id = `prof-item-${prof.id_profissional}`;

    // Gera link de WhatsApp usando o helper compartilhado
    const linkWhatsapp = gerarLinkWhatsapp(
        prof.telefone,
        `Olá, ${prof.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações.`
    );

    // Monta badges opcionais de modalidade de atendimento e registro profissional (CRP)
    const modalidadeTag = prof.modalidade ? `<span style="background:#e8f4ec;color:#1a7a3a;border-radius:4px;padding:2px 7px;font-size:0.74rem;font-weight:700;">${escapeHtml(prof.modalidade)}</span>` : '';
    const crpTag = prof.crp ? `<span style="font-size:0.78rem;color:var(--text-muted);">CRP: ${escapeHtml(prof.crp)}</span>` : '';

    cardProf.innerHTML = `
        <div class="prof-tag-label">
            ${svgIcon('edit', 14)}
            Profissional de Saúde Verificado
        </div>
        <div class="prof-nome-strong">${escapeHtml(prof.nome)}</div>
        <div class="prof-tipo-tag">${escapeHtml(prof.tipo_profissional || 'Profissional')}</div>
        ${prof.especialidade ? `<div style="font-size:0.8rem;color:var(--text-body);margin-bottom:4px;">Especialidade: <strong>${escapeHtml(prof.especialidade)}</strong></div>` : ''}
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;align-items:center;">${modalidadeTag} ${crpTag}</div>
        <div style="font-size:0.8rem;color:var(--text-muted);margin-bottom:8px;">
            Atendimento em <strong>${escapeHtml(prof.nome_cidade || '')} - ${escapeHtml(prof.sigla || '')}</strong>
        </div>
        <div class="vol-privacy-notice">Atendimento pelos canais autorizados. Sem atendimento presencial em residência.</div>
        <div class="vol-card-actions-row">
            <button type="button" class="btn-entrar-contato" onclick="abrirModalContatoProfissional(${prof.id_profissional})">
                ${svgIcon('chat', 14)}
                Entrar em contato
            </button>
            <div class="vol-contact-actions">
                ${linkWhatsapp ? `<a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp" title="WhatsApp">${svgIcon('whatsapp', 13)}WhatsApp</a>` : ''}
                ${prof.telefone ? `<a href="tel:${escapeHtml(prof.telefone)}" class="btn-vol-contact btn-vol-tel" title="Ligar">${svgIcon('phone', 13)}Ligar</a>` : ''}
            </div>
        </div>
    `;

    return cardProf;
}

/* --------------------------------------------------------------------------
   RENDERIZAR SEÇÃO DE PROFISSIONAIS E VOLUNTÁRIAS
   -------------------------------------------------------------------------- */
function renderSecaoAprofissionaisEVoluntarias(container, profNaCidade, volsNaCidade, bounds) {
    // Adiciona o título separador da subseção de contatos humanos
    const sectionTitle = document.createElement('div');
    sectionTitle.className = 'section-separator-label';
    sectionTitle.innerHTML = `
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
        Contatos de profissionais e voluntárias disponíveis na sua cidade
    `;
    container.appendChild(sectionTitle);

    // Renderiza primeiro os cards de profissionais verificados
    profNaCidade.forEach(prof => {
        container.appendChild(criarCardProfissional(prof));
    });

    // Em seguida renderiza os cards resumidos de voluntárias e adiciona seus pins no mapa
    volsNaCidade.forEach((vol, idx) => {
        container.appendChild(criarCardVoluntariaResumido(vol));
        adicionarMarcadorVoluntariaNoMapa(vol, idx, bounds);
    });
}

/* --------------------------------------------------------------------------
   BUSCAR INSTITUIÇÕES EM TODA A CIDADE
   -------------------------------------------------------------------------- */
function buscarEmTodaCidade() {
    // Garante que exista uma cidade selecionada antes de expandir a busca
    if (!selectedCityId) return;
    // Limpa filtros específicos de bairro e texto de endereço
    selectedBairroNome = '';
    searchAddressQuery = '';
    const inputBairro = document.getElementById('input-bairro');
    if (inputBairro) inputBairro.value = '';
    // Ativa a aba "Na cidade" e sincroniza o botão correspondente
    activeTabFilter = 'cidade';
    document.querySelectorAll('.map-tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === 'cidade');
    });
    // Refiltra os pontos enquadrando o mapa na cidade inteira
    filtrarPontosApoio(true);
}

/* --------------------------------------------------------------------------
   ABRIR MODAL DE CONTATO DE PROFISSIONAL
   -------------------------------------------------------------------------- */
window.abrirModalContatoProfissional = function (idProfissional) {
    // Localiza o profissional pelo ID na lista global
    const prof = allProfissionais.find(p => p.id_profissional == idProfissional);
    if (!prof) return;

    const modal = document.getElementById('modal-contato-profissional');
    const nomeEl = document.getElementById('modal-prof-nome');
    const bodyEl = document.getElementById('modal-prof-body');
    if (!modal) return;

    if (nomeEl) nomeEl.textContent = prof.nome;
    if (bodyEl) {
        const linkWhatsapp = gerarLinkWhatsapp(
            prof.telefone,
            `Olá, ${prof.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações.`
        );
        // Preenche o corpo do modal com especialidade, registro, modalidade, contatos e botão WhatsApp
        bodyEl.innerHTML = `
            ${prof.tipo_profissional ? `<div class="modal-info-row"><strong>Especialidade:</strong> ${escapeHtml(prof.tipo_profissional)}${prof.especialidade ? ' — ' + escapeHtml(prof.especialidade) : ''}</div>` : ''}
            ${prof.crp ? `<div class="modal-info-row"><strong>Registro:</strong> CRP ${escapeHtml(prof.crp)}</div>` : ''}
            ${prof.modalidade ? `<div class="modal-info-row"><strong>Modalidade:</strong> ${escapeHtml(prof.modalidade)}</div>` : ''}
            ${prof.telefone ? `<div class="modal-info-row"><strong>Telefone:</strong> <a href="tel:${escapeHtml(prof.telefone)}">${escapeHtml(prof.telefone)}</a></div>` : ''}
            ${prof.email ? `<div class="modal-info-row"><strong>E-mail:</strong> <a href="mailto:${escapeHtml(prof.email)}">${escapeHtml(prof.email)}</a></div>` : ''}
            ${prof.descricao ? `<div class="modal-info-row" style="margin-top:8px;">${escapeHtml(prof.descricao)}</div>` : ''}
            <div class="modal-info-row" style="margin-top:12px;">
                ${linkWhatsapp ? `<a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;">${svgIcon('whatsapp', 14)}Contato via WhatsApp</a>` : ''}
            </div>
        `;
    }
    // Exibe o modal centralizado e trava a rolagem do fundo da página
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
};

/* --------------------------------------------------------------------------
   MARCADORES NO MAPA (Ícones Profissionais, sem Emojis - Item 4)
   -------------------------------------------------------------------------- */
function adicionarMarcadorInstituicaoNoMapa(inst, bounds) {
    // Usa as coordenadas exatas da instituição ou, como fallback, as coordenadas da cidade
    const lat = parseFloat(inst.lat || inst.cidade_lat);
    const lng = parseFloat(inst.lng || inst.cidade_lng);

    if (isNaN(lat) || isNaN(lng)) return;
    bounds.push([lat, lng]);

    // Diferencia visualmente delegacias/DEAM (vinho) de outros órgãos de acolhimento (verde escuro)
    const isDeam = (inst.tipo || '').toLowerCase().includes('deam') || (inst.tipo || '').toLowerCase().includes('delegacia');
    const pinColor = isDeam ? '#792838' : '#1e382b';

    // Cria o pin em formato gota para a instituição
    const instIcon = criarIconeMapa({
        className: 'custom-inst-pin',
        bgColor: pinColor,
        size: 32,
        isGota: true,
        shadow: '0 3px 10px rgba(0,0,0,0.3)',
        svgHtml: '<svg style="transform:rotate(45deg); width:16px; height:16px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16M9 9h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1"></path></svg>'
    });

    // Conteúdo HTML exibido no balão (popup) quando a usuária clica no marcador do mapa
    const popupContent = `
        <div style="font-family:'Plus Jakarta Sans',sans-serif; max-width:270px; padding:4px;">
            <div style="font-size:0.7rem; font-weight:800; color:${pinColor}; text-transform:uppercase; letter-spacing:0.04em;">Instituição de Apoio</div>
            <h4 style="font-size:0.95rem; font-weight:800; color:#181818; margin:4px 0 6px;">${escapeHtml(inst.nome)}</h4>
            <p style="font-size:0.8rem; color:#555; margin-bottom:8px; line-height:1.4;">
                ${escapeHtml(inst.endereco || '')}
                ${inst.bairro ? '<br><strong>Bairro:</strong> ' + escapeHtml(inst.bairro) : ''}
                <br><strong>${escapeHtml(inst.nome_cidade)} - ${escapeHtml(inst.sigla)}</strong>
            </p>
            ${inst.telefone ? `<p style="font-size:0.82rem; font-weight:700; margin-bottom:10px;"><a href="tel:${escapeHtml(inst.telefone)}" style="color:${pinColor}; text-decoration:none;">Ligar: ${escapeHtml(inst.telefone)}</a></p>` : ''}
            
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:8px;">
                <button type="button" class="btn-act-inst btn-tracar-rota" onclick="iniciarTrajetoAteInstituicao(${inst.id_instituicao})" style="padding:5px 10px; font-size:0.74rem;">
                    Traçar rota
                </button>
                <button type="button" class="btn-act-inst btn-ver-contato" onclick="abrirModalContatoInstituicao(${inst.id_instituicao})" style="padding:5px 10px; font-size:0.74rem;">
                    Ver contato
                </button>
            </div>
        </div>
    `;

    // Cria o marcador, adiciona na camada de marcadores e registra no dicionário por ID
    const marker = L.marker([lat, lng], { icon: instIcon }).bindPopup(popupContent);
    mapMarkersGroup.addLayer(marker);
    institutionMarkerMap[inst.id_instituicao] = { marker, lat, lng };
}

function adicionarMarcadorProfissionalNoMapa(prof, idx, bounds) {
    const lat = parseFloat(prof.cidade_lat);
    const lng = parseFloat(prof.cidade_lng);
    if (isNaN(lat) || isNaN(lng)) return;

    // Aplica deslocamento radial suave a partir do centro da cidade para proteger o endereço privado
    const angle = (idx * 137.5 + 60) * (Math.PI / 180);
    const radius = 0.004 + (idx % 3) * 0.003;
    const pLat = lat + Math.sin(angle) * radius;
    const pLng = lng + Math.cos(angle) * radius;
    bounds.push([pLat, pLng]);

    // Cria o pin circular verde representando profissional verificada
    const profIcon = criarIconeMapa({
        className: 'custom-prof-pin',
        bgColor: '#1e5c3a',
        size: 30,
        isGota: false,
        shadow: '0 3px 10px rgba(30,92,58,0.4)',
        svgHtml: svgIcon('edit', 15)
    });

    const linkWhatsapp = gerarLinkWhatsapp(
        prof.telefone,
        `Olá, ${prof.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações.`
    );

    const popupContent = `
        <div style="font-family:'Plus Jakarta Sans',sans-serif; max-width:250px; padding:4px;">
            <div style="font-size:0.7rem; font-weight:800; color:#1e5c3a; text-transform:uppercase;">Profissional Verificada</div>
            <h4 style="font-size:0.95rem; font-weight:800; color:#181818; margin:4px 0 4px;">${escapeHtml(prof.nome)}</h4>
            <div style="font-size:0.8rem; color:#1e382b; font-weight:600; margin-bottom:4px;">${escapeHtml(prof.tipo_profissional || 'Profissional')}</div>
            ${prof.especialidade ? `<div style="font-size:0.78rem; color:#555; margin-bottom:6px;">Esp.: ${escapeHtml(prof.especialidade)}</div>` : ''}
            <p style="font-size:0.78rem; color:#666; margin-bottom:10px;">
                Atendimento <strong>${escapeHtml(prof.modalidade || 'presencial')}</strong> em <strong>${escapeHtml(prof.nome_cidade || '')} - ${escapeHtml(prof.sigla || '')}</strong>
            </p>
            <div style="margin-top:8px;">
                <button type="button" class="btn-entrar-contato" onclick="abrirModalContatoProfissional(${prof.id_profissional})" style="width:100%; justify-content:center;">
                    Entrar em contato
                </button>
                ${linkWhatsapp ? `<a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp" style="margin-top:6px; display:flex; justify-content:center;">WhatsApp</a>` : ''}
            </div>
        </div>
    `;

    const marker = L.marker([pLat, pLng], { icon: profIcon }).bindPopup(popupContent);
    mapMarkersGroup.addLayer(marker);
}

function adicionarMarcadorVoluntariaNoMapa(vol, idx, bounds) {
    // Calcula coordenadas com deslocamento radial seguro para preservar privacidade residencial
    const coords = getVolunteerCoords(vol, idx);
    if (!coords) return;
    const [vLat, vLng] = coords;
    bounds.push([vLat, vLng]);

    // Cria o pin circular vinho representando contato de voluntária
    const volIcon = criarIconeMapa({
        className: 'custom-vol-pin',
        bgColor: '#792838',
        size: 30,
        isGota: false,
        shadow: '0 3px 10px rgba(121,40,56,0.35)',
        svgHtml: svgIcon('user', 15)
    });

    const popupContent = `
        <div style="font-family:'Plus Jakarta Sans',sans-serif; max-width:250px; padding:4px;">
            <div style="font-size:0.7rem; font-weight:800; color:#792838; text-transform:uppercase;">Contato de Voluntária</div>
            <h4 style="font-size:0.95rem; font-weight:800; color:#181818; margin:4px 0 4px;">${escapeHtml(vol.nome)}</h4>
            <div style="font-size:0.8rem; color:#1e382b; font-weight:600; margin-bottom:6px;">Área: ${escapeHtml(vol.area_atuacao || 'Acolhimento Comunitário')}</div>
            <p style="font-size:0.78rem; color:#666; margin-bottom:10px;">
                Disponível para escuta e acolhimento em <strong>${escapeHtml(vol.nome_cidade)} - ${escapeHtml(vol.sigla)}</strong> pelos canais autorizados.
            </p>
            
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:8px;">
                <button type="button" class="btn-act-inst btn-tracar-rota" onclick="iniciarTrajetoAteVoluntaria(${vol.id_inscricao})" style="padding:5px 10px; font-size:0.74rem;">
                    Traçar rota
                </button>
                <button type="button" class="btn-entrar-contato" onclick="abrirModalContatoVoluntaria(${vol.id_inscricao})" style="padding:5px 10px; font-size:0.74rem;">
                    Entrar em contato
                </button>
            </div>
        </div>
    `;

    // Adiciona o marcador no mapa e registra suas coordenadas deslocadas para uso em rotas
    const marker = L.marker([vLat, vLng], { icon: volIcon }).bindPopup(popupContent);
    mapMarkersGroup.addLayer(marker);
    volunteerMarkerMap[vol.id_inscricao] = { marker, lat: vLat, lng: vLng };
}

/**
 * Calcula coordenadas com deslocamento radial usando o ângulo áureo (137.5°) para evitar sobreposição
 * de pins e proteger o endereço residencial da voluntária.
 */
function getVolunteerCoords(vol, index) {
    const latBase = parseFloat(vol.lat);
    const lngBase = parseFloat(vol.lng);
    if (isNaN(latBase) || isNaN(lngBase)) return null;

    // Converte o ângulo áureo para radianos e distribui os pontos em espiral suave
    const angle = (index * 137.5) * (Math.PI / 180);
    const radius = 0.005 + (index % 4) * 0.003;
    return [
        latBase + Math.sin(angle) * radius,
        lngBase + Math.cos(angle) * radius
    ];
}

/* --------------------------------------------------------------------------
   SEÇÃO SEPARADA: CONTATOS DE VOLUNTÁRIOS DISPONÍVEIS NA SUA CIDADE (Item 4)
   Só é exibida após a usuária selecionar uma cidade!
   -------------------------------------------------------------------------- */
function renderVoluntariosDaCidade() {
    const secaoVol = document.getElementById('secao-voluntarios-cidade');
    const listaVol = document.getElementById('lista-voluntarios-cidade');
    const countBadge = document.getElementById('vol-cidade-count');
    if (!secaoVol || !listaVol) return;

    // Se nenhuma cidade estiver selecionada, oculta a seção por completo
    if (!selectedCityId) {
        secaoVol.style.display = 'none';
        listaVol.innerHTML = '';
        return;
    }

    // Filtra apenas as voluntárias pertencentes ao município selecionado
    const volsDaCidade = allVolunteers.filter(v => v.id_cidade == selectedCityId);

    // Se não houver voluntárias cadastradas na cidade, exibe convite para voluntariado
    if (volsDaCidade.length === 0) {
        secaoVol.style.display = 'block';
        if (countBadge) countBadge.textContent = '0 voluntárias';
        listaVol.innerHTML = `
            <div style="grid-column:1 / -1; background-color:#fbf8f4; border:1px solid #ebd3cd; border-radius:12px; padding:24px; text-align:center; color:#555;">
                <strong style="color:var(--text-primary); display:block; margin-bottom:6px;">Nenhuma voluntária cadastrada no município de ${escapeHtml(selectedCityObj ? selectedCityObj.nome : '')} no momento.</strong>
                <span>Se você é psicóloga, advogada ou deseja apoiar outras mulheres, você pode se candidatar no formulário abaixo.</span>
            </div>
        `;
        return;
    }

    // Exibe a seção e atualiza o contador do cabeçalho
    secaoVol.style.display = 'block';
    if (countBadge) {
        countBadge.textContent = `${volsDaCidade.length} voluntária(s) disponível(is) em ${escapeHtml(selectedCityObj ? selectedCityObj.nome : '')}`;
    }

    // Limpa e preenche a grade com os cards completos de cada voluntária da cidade
    listaVol.innerHTML = '';
    volsDaCidade.forEach(vol => {
        const linkWhatsapp = gerarLinkWhatsapp(
            vol.telefone,
            `Olá, ${vol.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações sobre a rede de apoio.`
        );

        const card = document.createElement('div');
        card.className = 'voluntario-card-box';
        card.innerHTML = `
            <div>
                <div class="vol-tag-label">
                    ${svgIcon('user', 14)}
                    Contato de voluntário autorizado
                </div>
                <div class="vol-nome-strong">${escapeHtml(vol.nome)}</div>
                <div class="vol-area-tag">Área: <strong>${escapeHtml(vol.area_atuacao || 'Acolhimento Comunitário')}</strong></div>
                <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:8px;">
                    Atuação em <strong>${escapeHtml(vol.nome_cidade)} - ${escapeHtml(vol.sigla)}</strong>
                </div>
                <div class="vol-privacy-notice">
                    Atendimento acolhedor e sigiloso realizado exclusivamente através dos canais autorizados abaixo. Não há atendimento presencial em residência.
                </div>
            </div>
            
            <div class="vol-card-actions-row">
                <div style="display:flex; gap:8px; flex-wrap:wrap; width:100%;">
                    <button type="button" class="btn-entrar-contato" onclick="abrirModalContatoVoluntaria(${vol.id_inscricao})">
                        ${svgIcon('chat', 14)}
                        Entrar em contato
                    </button>
                    ${(vol.lat && vol.lng) ? `
                        <button type="button" class="btn-vol-contact" onclick="iniciarTrajetoAteVoluntaria(${vol.id_inscricao})" style="background:#f4ecea; color:var(--wine-primary); font-weight:700; border:none; cursor:pointer;" title="Traçar rota no mapa até este voluntário">
                            ${svgIcon('route', 13)}
                            Traçar rota
                        </button>
                    ` : ''}
                </div>
                <div class="vol-contact-actions">
                    ${linkWhatsapp ? `
                        <a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp">
                            ${svgIcon('whatsapp', 14)}
                            WhatsApp
                        </a>
                    ` : ''}
                    ${vol.telefone ? `
                        <a href="tel:${escapeHtml(vol.telefone)}" class="btn-vol-contact btn-vol-tel">
                            ${svgIcon('phone', 14)}
                            Ligar
                        </a>
                    ` : ''}
                    ${vol.email ? `
                        <a href="mailto:${escapeHtml(vol.email)}" class="btn-vol-contact btn-vol-email">
                            ${svgIcon('mail', 14)}
                            E-mail
                        </a>
                    ` : ''}
                </div>
            </div>
        `;
        listaVol.appendChild(card);
    });
}

/* --------------------------------------------------------------------------
   FUNÇÕES DOS BOTÕES (Item 5)
   - focarLocalizacaoInstituicao(id)
   - iniciarTrajetoAteInstituicao(id)
   - abrirModalContatoInstituicao(id)
   - abrirModalContatoVoluntaria(id)
   -------------------------------------------------------------------------- */
window.focarLocalizacaoInstituicao = function (idInstituicao) {
    // Busca a referência do marcador já criado no mapa e o objeto da instituição
    const item = institutionMarkerMap[idInstituicao];
    const inst = allInstitutions.find(i => i.id_instituicao == idInstituicao);

    if (item && leafletMap) {
        // Move a câmera do mapa com zoom aproximado (16) até o pin e abre seu popup
        leafletMap.flyTo([item.lat, item.lng], 16, { duration: 1.2 });
        item.marker.openPopup();

        // Destaca visualmente apenas o card clicado na lista lateral
        document.querySelectorAll('.institution-card-item').forEach(el => el.classList.remove('active'));
        const card = document.getElementById(`inst-item-${idInstituicao}`);
        if (card) {
            card.classList.add('active');
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    } else if (inst) {
        // Fallback caso o mapa não esteja disponível ou não possua marcador válido
        alert(`Localização de ${inst.nome}: ${inst.endereco || ''} - ${inst.nome_cidade || ''}/${inst.sigla || ''}`);
    }
};

/**
 * Inicia o cálculo de rota até um destino usando a localização atual, GPS ou modal manual.
 */
function iniciarTrajetoParaCoordenadas(destLat, destLng, destName) {
    // Função auxiliar local para traçar a rota, ativar o rastreamento e rolar a tela até o mapa
    const iniciarRotaComScroll = () => {
        executarTracadoDeRota(userCurrentCoords.lat, userCurrentCoords.lng, destLat, destLng, destName);
        iniciarAcompanhamentoDeslocamento(destLat, destLng, destName);
        const mapWrapper = document.querySelector('.map-canvas-wrapper');
        if (mapWrapper) mapWrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    // Se já conhecemos a posição da usuária (por GPS, CEP ou busca anterior), traça imediatamente
    if (userCurrentCoords.lat !== null && userCurrentCoords.lng !== null) {
        iniciarRotaComScroll();
        return;
    }

    // Caso contrário, tenta obter a posição via GPS do dispositivo
    if (navigator.geolocation) {
        setMapStatus('searching', 'Solicitando acesso ao GPS...', 'Autorize o acesso à sua localização para traçarmos a melhor rota pelas vias públicas.');

        navigator.geolocation.getCurrentPosition(
            function (pos) {
                // Salva a posição obtida, marca no mapa e inicia o trajeto
                userCurrentCoords = { lat: pos.coords.latitude, lng: pos.coords.longitude };
                atualizarMarcadorUsuario(userCurrentCoords.lat, userCurrentCoords.lng, 'Você está aqui');
                iniciarRotaComScroll();
            },
            function (err) {
                // Se o GPS for negado ou falhar, abre o modal para digitar o ponto de partida
                console.warn('GPS negado ou indisponível:', err);
                abrirModalPartidaManual(destLat, destLng, destName);
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    } else {
        // Navegador sem suporte a GPS: solicita o ponto de partida manualmente
        abrirModalPartidaManual(destLat, destLng, destName);
    }
}

window.iniciarTrajetoAteInstituicao = function (idInstituicao) {
    // Localiza a instituição pelo ID e valida suas coordenadas
    const inst = allInstitutions.find(i => i.id_instituicao == idInstituicao);
    if (!inst) return;

    const destLat = parseFloat(inst.lat || inst.cidade_lat);
    const destLng = parseFloat(inst.lng || inst.cidade_lng);

    if (isNaN(destLat) || isNaN(destLng)) {
        alert('As coordenadas desta instituição não estão cadastradas.');
        return;
    }

    // Dispara o fluxo unificado de traçado de rota
    iniciarTrajetoParaCoordenadas(destLat, destLng, inst.nome);
};

window.iniciarTrajetoAteVoluntaria = function (idInscricao) {
    // Localiza a voluntária pelo ID
    const vol = allVolunteers.find(v => v.id_inscricao == idInscricao);
    if (!vol) return;

    // Usa as coordenadas já deslocadas do marcador no mapa (ou as coordenadas base da cidade)
    const markerInfo = volunteerMarkerMap[idInscricao];
    const destLat = markerInfo ? parseFloat(markerInfo.lat) : parseFloat(vol.lat);
    const destLng = markerInfo ? parseFloat(markerInfo.lng) : parseFloat(vol.lng);

    if (isNaN(destLat) || isNaN(destLng)) {
        alert('As coordenadas da cidade deste voluntário não estão cadastradas.');
        return;
    }

    // Se o modal de contato da voluntária estiver aberto, fecha-o para exibir o mapa
    const modalVol = document.getElementById('modal-contato-voluntaria');
    if (modalVol && modalVol.style.display === 'flex') {
        modalVol.style.display = 'none';
    }

    iniciarTrajetoParaCoordenadas(destLat, destLng, `${vol.nome} (${vol.nome_cidade} - ${vol.sigla})`);
};

/**
 * Abre o modal para que a usuária informe manualmente seu endereço ou CEP de saída.
 */
function abrirModalPartidaManual(destLat, destLng, destName) {
    // Armazena o destino para utilizá-lo assim que o formulário manual for confirmado
    pendingRouteDestination = { lat: destLat, lng: destLng, nome: destName };
    const modal = document.getElementById('modal-partida-manual');
    const destEl = document.getElementById('modal-partida-dest-nome');
    const inputPartida = document.getElementById('input-endereco-partida');

    if (destEl) destEl.textContent = destName;
    if (inputPartida) inputPartida.value = '';
    if (modal) modal.style.display = 'flex';
}

window.abrirModalContatoInstituicao = function (idInstituicao) {
    // Localiza a instituição pelo ID e verifica os elementos do modal
    const inst = allInstitutions.find(i => i.id_instituicao == idInstituicao);
    if (!inst) return;

    const modal = document.getElementById('modal-contato-inst');
    const modalNome = document.getElementById('modal-contato-nome');
    const modalBody = document.getElementById('modal-contato-body');
    if (!modal || !modalNome || !modalBody) return;

    modalNome.textContent = inst.nome;

    // Monta link externo do Google Maps quando houver latitude e longitude válidas
    const lat = parseFloat(inst.lat || inst.cidade_lat);
    const lng = parseFloat(inst.lng || inst.cidade_lng);
    const gmapsLink = (!isNaN(lat) && !isNaN(lng)) ? `https://www.google.com/maps/search/?api=1&query=${lat},${lng}` : null;

    // Preenche os detalhes completos da instituição no corpo do modal
    modalBody.innerHTML = `
        <div class="modal-info-row">
            <span class="modal-info-label">Tipo de Serviço / Atendimento</span>
            <span class="modal-info-val">${escapeHtml(inst.tipo || 'Instituição de Apoio à Mulher')}</span>
        </div>
        <div class="modal-info-row">
            <span class="modal-info-label">Telefone Principal</span>
            <span class="modal-info-val">
                ${inst.telefone ? `<a href="tel:${escapeHtml(inst.telefone)}" style="font-size:1.05rem; font-weight:800; color:var(--wine-primary);">${escapeHtml(inst.telefone)}</a>` : '<span style="color:#888;">Não informado</span>'}
            </span>
        </div>
        ${inst.email ? `
            <div class="modal-info-row">
                <span class="modal-info-label">E-mail de Contato</span>
                <span class="modal-info-val"><a href="mailto:${escapeHtml(inst.email)}">${escapeHtml(inst.email)}</a></span>
            </div>
        ` : ''}
        <div class="modal-info-row">
            <span class="modal-info-label">Endereço Completo</span>
            <span class="modal-info-val">
                ${escapeHtml(inst.endereco || '')}
                ${inst.bairro ? '<br>Bairro ' + escapeHtml(inst.bairro) : ''}
                <br>${escapeHtml(inst.nome_cidade)} - ${escapeHtml(inst.sigla)} ${inst.cep ? '&bull; CEP ' + escapeHtml(inst.cep) : ''}
            </span>
        </div>
        <div class="modal-info-row">
            <span class="modal-info-label">Horário de Atendimento</span>
            <span class="modal-info-val">${escapeHtml(inst.horario_funcionamento || 'Segunda a Sexta, horário comercial')}</span>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:20px; padding-top:16px; border-top:1px solid var(--border-soft);">
            ${inst.telefone ? `<a href="tel:${escapeHtml(inst.telefone)}" class="btn-pill-wine" style="padding:10px 18px; font-size:0.85rem;">Ligar Agora</a>` : ''}
            ${gmapsLink ? `<a href="${gmapsLink}" target="_blank" rel="noopener" class="btn-pill-cream" style="padding:10px 18px; font-size:0.85rem;">Abrir no Google Maps</a>` : ''}
        </div>
    `;

    // Exibe o modal na tela
    modal.style.display = 'flex';
};

window.abrirModalContatoVoluntaria = function (idInscricao) {
    // Localiza a voluntária pelo ID de inscrição
    const vol = allVolunteers.find(v => v.id_inscricao == idInscricao);
    if (!vol) return;

    const modal = document.getElementById('modal-contato-voluntaria');
    const modalNome = document.getElementById('modal-vol-nome');
    const modalBody = document.getElementById('modal-vol-body');
    if (!modal || !modalNome || !modalBody) return;

    modalNome.textContent = vol.nome;

    const linkWhatsapp = gerarLinkWhatsapp(
        vol.telefone,
        `Olá, ${vol.nome}! Encontrei seu contato na Rede Valente e gostaria de orientações sobre a rede de apoio.`
    );

    // Preenche o modal com área de atuação, cidade, telefone, aviso de sigilo e botões de ação
    modalBody.innerHTML = `
        <div class="modal-info-row">
            <span class="modal-info-label">Área de Atuação / Especialidade</span>
            <span class="modal-info-val" style="color:var(--wine-primary); font-weight:700;">${escapeHtml(vol.area_atuacao || 'Acolhimento Comunitário')}</span>
        </div>
        <div class="modal-info-row">
            <span class="modal-info-label">Cidade de Atuação</span>
            <span class="modal-info-val">${escapeHtml(vol.nome_cidade)} - ${escapeHtml(vol.sigla)}</span>
        </div>
        <div class="modal-info-row">
            <span class="modal-info-label">Telefone de Contato</span>
            <span class="modal-info-val">
                ${vol.telefone ? `<a href="tel:${escapeHtml(vol.telefone)}" style="font-size:1.05rem; font-weight:800; color:var(--text-primary);">${escapeHtml(vol.telefone)}</a>` : '<span style="color:#888;">Não informado</span>'}
            </span>
        </div>
        ${vol.email ? `
            <div class="modal-info-row">
                <span class="modal-info-label">E-mail</span>
                <span class="modal-info-val"><a href="mailto:${escapeHtml(vol.email)}">${escapeHtml(vol.email)}</a></span>
            </div>
        ` : ''}
        <div style="background-color:#edf5f0; border:1px solid #cde4d6; border-radius:10px; padding:12px 14px; margin:16px 0; font-size:0.8rem; color:#184a3b; line-height:1.45;">
            <strong>Acolhimento Sigiloso e Seguro:</strong> Este contato é disponibilizado voluntariamente para escuta e orientação comunitária. Respeite os horários de contato. Não há atendimento presencial em residência.
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:16px; padding-top:14px; border-top:1px solid var(--border-soft);">
            ${(vol.lat && vol.lng) ? `
                <button type="button" class="btn-act-inst btn-tracar-rota" onclick="iniciarTrajetoAteVoluntaria(${vol.id_inscricao})" style="padding:9px 16px; font-size:0.85rem;">
                    Traçar rota no mapa
                </button>
            ` : ''}
            ${linkWhatsapp ? `
                <a href="${linkWhatsapp}" target="_blank" rel="noopener" class="btn-vol-contact btn-vol-whatsapp" style="padding:9px 16px; font-size:0.85rem;">
                    ${svgIcon('whatsapp', 15)}
                    Chamar no WhatsApp
                </a>
            ` : ''}
            ${vol.telefone ? `
                <a href="tel:${escapeHtml(vol.telefone)}" class="btn-vol-contact btn-vol-tel" style="padding:9px 16px; font-size:0.85rem;">
                    ${svgIcon('phone', 15)}
                    Ligar Agora
                </a>
            ` : ''}
        </div>
    `;

    modal.style.display = 'flex';
};

/* ==========================================================================
   TRAÇADO DE ROTA E ACOMPANHAMENTO EM TEMPO REAL ("COMO CHEGAR")
   ========================================================================== */
/**
 * Atualiza o painel flutuante da rota ativa e os links externos para Google Maps e Waze.
 */
function atualizarPainelRota({ titulo, mensagemMetricas, uLat, uLng, dLat, dLng }) {
    const routePanel = document.getElementById('map-route-panel');
    const destNameEl = document.getElementById('route-dest-name');
    const metricsEl = document.getElementById('route-metrics');
    const btnGmaps = document.getElementById('btn-rota-gmaps');
    const btnWaze = document.getElementById('btn-rota-waze');

    // Exibe o painel de controle da rota e preenche título e texto de status
    if (routePanel) routePanel.style.display = 'flex';
    if (destNameEl) destNameEl.textContent = titulo;
    if (metricsEl) metricsEl.textContent = mensagemMetricas;

    // Monta o link de direção do Google Maps (com origem quando conhecida)
    if (btnGmaps) {
        const originParam = (uLat != null && uLng != null) ? `&origin=${uLat},${uLng}` : '';
        btnGmaps.href = `https://www.google.com/maps/dir/?api=1${originParam}&destination=${dLat},${dLng}`;
    }
    // Monta o link direto de navegação no Waze até as coordenadas de destino
    if (btnWaze) {
        btnWaze.href = `https://waze.com/ul?ll=${dLat},${dLng}&navigate=yes`;
    }
}

/**
 * Consulta a API OSRM para calcular e desenhar no mapa a rota pelas vias públicas entre origem e destino.
 */
function executarTracadoDeRota(uLat, uLng, dLat, dLng, destName) {
    const metricsEl = document.getElementById('route-metrics');

    // Registra o destino da rota ativa
    activeRouteTarget = { lat: dLat, lng: dLng, name: destName };

    // Atualiza o painel inferior com os links de apps externos e status de carregamento
    atualizarPainelRota({
        titulo: `Rota até ${destName}`,
        mensagemMetricas: 'Calculando melhor trajeto pelas vias públicas...',
        uLat,
        uLng,
        dLat,
        dLng
    });

    // Limpa qualquer linha de rota traçada anteriormente
    if (mapRouteLayer) {
        mapRouteLayer.clearLayers();
    }

    setMapStatus('searching', 'Traçando percurso...', `Calculando rota segura até ${destName}...`);

    // Nota: o padrão do OSRM exige a ordem [longitude, latitude] na URL
    const osrmUrl = `https://router.project-osrm.org/route/v1/driving/${uLng},${uLat};${dLng},${dLat}?overview=full&geometries=geojson`;

    fetch(osrmUrl)
        .then(res => res.json())
        .then(data => {
            if (data && data.routes && data.routes.length > 0) {
                const route = data.routes[0];
                // Converte cada ponto GeoJSON [lng, lat] para [lat, lng] esperado pelo Leaflet
                const coordinates = route.geometry.coordinates.map(coord => [coord[1], coord[0]]);

                // Desenha a linha contínua do trajeto na cor vinho da identidade visual
                const polyline = L.polyline(coordinates, {
                    color: '#792838',
                    weight: 6,
                    opacity: 0.88,
                    lineJoin: 'round'
                }).addTo(mapRouteLayer);

                // Converte distância (metros -> km) e duração (segundos -> minutos)
                const distKm = (route.distance / 1000).toFixed(1);
                const durMin = Math.round(route.duration / 60);

                if (metricsEl) {
                    metricsEl.innerHTML = `Distância: <strong>${distKm} km</strong> &bull; Tempo estimado: <strong>~${durMin} min</strong> &bull; Trajeto ativo`;
                }

                setMapStatus('success', 'Rota traçada!', `Percurso de ${distKm} km até ${destName}. Siga o trajeto indicado no mapa.`);

                // Ajusta o zoom do mapa para exibir todo o percurso da origem ao destino
                if (leafletMap) {
                    leafletMap.fitBounds(polyline.getBounds(), { padding: [50, 50] });
                }
            } else {
                // Caso o OSRM não retorne rota válida, usa a linha direta como fallback
                desenharRotaFallback(uLat, uLng, dLat, dLng, destName);
            }
        })
        .catch(err => {
            // Se o serviço OSRM estiver indisponível, desenha linha tracejada direta
            console.warn('Erro na consulta OSRM, usando linha direta:', err);
            desenharRotaFallback(uLat, uLng, dLat, dLng, destName);
        });
}

/**
 * Fallback visual que desenha uma linha reta tracejada quando a API OSRM não responde.
 */
function desenharRotaFallback(uLat, uLng, dLat, dLng, destName) {
    const metricsEl = document.getElementById('route-metrics');
    // Calcula a distância aproximada em linha reta pela fórmula de Haversine
    const distKm = calcularDistanciaHaversine(uLat, uLng, dLat, dLng).toFixed(1);

    if (mapRouteLayer) {
        mapRouteLayer.clearLayers();
        // Desenha linha tracejada entre origem e destino
        const linha = L.polyline([[uLat, uLng], [dLat, dLng]], {
            color: '#792838',
            weight: 4,
            dashArray: '8, 8',
            opacity: 0.75
        }).addTo(mapRouteLayer);

        if (leafletMap) {
            leafletMap.fitBounds(linha.getBounds(), { padding: [50, 50] });
        }
    }

    if (metricsEl) {
        metricsEl.innerHTML = `Distância em linha reta: <strong>${distKm} km</strong> &bull; Para navegação passo a passo, abra no <strong>Google Maps</strong> ou <strong>Waze</strong>.`;
    }

    setMapStatus('success', 'Trajeto calculado!', `Distância estimada de ${distKm} km até ${destName}.`);
}

/**
 * Abre o painel de rota apenas com os links externos (Google Maps e Waze) quando não foi possível obter a origem.
 */
function abrirPainelRotaSemGps(dLat, dLng, destName) {
    atualizarPainelRota({
        titulo: `Destino: ${destName}`,
        mensagemMetricas: 'Abra o percurso diretamente no seu aplicativo preferido:',
        dLat,
        dLng
    });
}

/**
 * Acompanha o deslocamento da usuária em tempo real pelo GPS e avisa ao chegar próximo ao destino.
 */
function iniciarAcompanhamentoDeslocamento(destLat, destLng, destName) {
    if (!navigator.geolocation) return;

    // Se já houver um acompanhamento ativo, encerra o anterior antes de iniciar outro
    if (watchPositionId) {
        navigator.geolocation.clearWatch(watchPositionId);
    }

    // Registra o observador contínuo de posição do dispositivo
    watchPositionId = navigator.geolocation.watchPosition(
        function (pos) {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            userCurrentCoords = { lat, lng };

            // Atualiza a posição do pino pulsante no mapa em tempo real
            atualizarMarcadorUsuario(lat, lng, 'Sua posição em deslocamento');

            // Verifica se a usuária chegou a menos de 50 metros (0.05 km) do destino
            if (activeRouteTarget) {
                const distRestante = calcularDistanciaHaversine(lat, lng, destLat, destLng);
                if (distRestante < 0.05) {
                    setMapStatus('success', 'Você chegou ao seu destino!', `Você está no local da instituição ${destName}.`);
                }
            }
        },
        function (err) {
            console.warn('Erro no acompanhamento contínuo:', err);
        },
        { enableHighAccuracy: true, maximumAge: 5000 }
    );
}

/**
 * Configura o botão de encerrar/limpar rota no painel do mapa.
 */
function setupRouteClearButton() {
    const btnLimpar = document.getElementById('btn-limpar-rota');
    if (!btnLimpar) return;

    btnLimpar.addEventListener('click', function () {
        // Limpa o alvo da rota e remove a linha desenhada do mapa
        activeRouteTarget = null;
        if (mapRouteLayer) {
            mapRouteLayer.clearLayers();
        }
        // Oculta o painel de rota
        const routePanel = document.getElementById('map-route-panel');
        if (routePanel) routePanel.style.display = 'none';

        // Interrompe o monitoramento contínuo de GPS para economizar bateria
        if (watchPositionId) {
            navigator.geolocation.clearWatch(watchPositionId);
            watchPositionId = null;
        }

        // Restaura a mensagem padrão e reenquadra os pontos no mapa
        setMapStatus('idle', 'Instituições de apoio', 'Rota encerrada. Selecione outra instituição ou informe nova pesquisa.');
        filtrarPontosApoio(true);
    });
}

/**
 * Calcula a distância em quilômetros entre dois pontos geográficos usando a fórmula de Haversine.
 */
function calcularDistanciaHaversine(lat1, lon1, lat2, lon2) {
    const R = 6371; // Raio médio da Terra em quilômetros
    // Converte as diferenças de latitude e longitude de graus para radianos
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    // Aplica a fórmula trigonométrica esférica de Haversine
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    // Retorna a distância final em km
    return R * c;
}

/* ==========================================================================
   3. MODAL DE DIREITOS E INFORMAÇÕES DETALHADAS
   ========================================================================== */
function initRightsModals() {
    const modal = document.getElementById('modal-info-detalhe');
    if (!modal) return;

    const modalTitle = document.getElementById('modal-info-title');
    const modalTag = document.getElementById('modal-info-tag');
    const modalBody = document.getElementById('modal-info-body');
    const modalSource = document.getElementById('modal-info-source');
    const closeBtns = modal.querySelectorAll('.js-close-modal');

    // Vincula cada botão "Ler mais / Saber mais" ao seu conteúdo informativo injetado pelo PHP
    document.querySelectorAll('.js-abrir-info').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const idInfo = this.getAttribute('data-id');
            // Procura a informação correspondente pelo ID numérico ou código textual
            const info = (window.REDE_VALENTE_INFOS || []).find(i => i.id_informacao == idInfo || i.codigo == idInfo);

            if (info) {
                modalTitle.textContent = info.titulo;
                modalTag.textContent = (info.categoria || 'Direitos e Benefícios').toUpperCase();
                modalBody.innerHTML = `<p>${escapeHtml(info.texto)}</p>`;
                modalSource.innerHTML = `<strong>Fonte oficial:</strong> ${escapeHtml(info.fonte || 'Ministério das Mulheres / Legislação Brasileira')}`;
                modal.classList.add('open');
                document.body.style.overflow = 'hidden';
            }
        });
    });

    // Registra o fechamento nos botões internos do modal
    closeBtns.forEach(btn => {
        btn.addEventListener('click', fecharModal);
    });

    // Fecha o modal ao clicar na área escura externa
    modal.addEventListener('click', function (e) {
        if (e.target === modal) fecharModal();
    });

    /**
     * Fecha o modal de informações e libera a rolagem da página.
     */
    function fecharModal() {
        modal.classList.remove('open');
        document.body.style.overflow = '';
    }
}

/* ==========================================================================
   4. FORMULÁRIO DE VOLUNTARIADO (Faça Parte da Rede)
   ========================================================================== */
function initVolunteerForm() {
    const form = document.getElementById('form-voluntario-inscricao');
    if (!form) return;

    const selectEstado = document.getElementById('voluntario-estado');
    const selectCidade = document.getElementById('voluntario-cidade');
    const statusMsg = document.getElementById('form-voluntario-status');

    // Carrega dinamicamente as cidades do estado selecionado no formulário de inscrição
    if (selectEstado && selectCidade) {
        selectEstado.addEventListener('change', function () {
            const idEst = this.value;
            selectCidade.innerHTML = '<option value="">Carregando municípios...</option>';
            if (!idEst) {
                selectCidade.innerHTML = '<option value="">Selecione primeiro o estado</option>';
                return;
            }

            // Busca os municípios via API PHP filtrando pelo estado escolhido
            fetch(`api_cidades.php?estado=${encodeURIComponent(idEst)}`)
                .then(res => res.json())
                .then(cidades => {
                    selectCidade.innerHTML = '<option value="">Selecione a cidade</option>';
                    cidades.forEach(c => {
                        const opt = document.createElement('option');
                        opt.value = c.id_cidade;
                        opt.textContent = c.nome;
                        selectCidade.appendChild(opt);
                    });
                })
                .catch(() => {
                    selectCidade.innerHTML = '<option value="">Erro ao carregar cidades</option>';
                });
        });
    }

    // Intercepta o envio do formulário para salvar via AJAX (fetch) sem recarregar a página
    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const btnSubmit = form.querySelector('button[type="submit"]');
        const originalText = btnSubmit.innerHTML;
        // Desabilita o botão durante o envio para evitar cadastros duplicados
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = 'Enviando inscrição...';

        // Coleta todos os campos preenchidos do formulário automaticamente
        const formData = new FormData(form);

        fetch('salvar_inscricao.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = originalText;

            if (data.sucesso) {
                // Exibe mensagem de confirmação e limpa os campos do formulário
                if (statusMsg) {
                    statusMsg.innerHTML = `
                        <div style="background-color:#d7f0e3; color:#155738; padding:16px; border-radius:12px; margin-bottom:16px; font-weight:600; font-size:0.9rem;">
                            ✓ Inscrição recebida com sucesso! Nossa equipe entrará em contato com toda discrição e respeito. Muito obrigada por fazer parte da rede!
                        </div>
                    `;
                }
                form.reset();
            } else {
                // Exibe a mensagem de erro retornada pelo backend PHP
                if (statusMsg) {
                    statusMsg.innerHTML = `
                        <div style="background-color:#fde8e8; color:#9b1c1c; padding:14px; border-radius:12px; margin-bottom:16px; font-weight:600; font-size:0.88rem;">
                            ✕ ${escapeHtml(data.erro || 'Ocorreu um erro ao enviar. Por favor, tente novamente.')}
                        </div>
                    `;
                }
            }
        })
        .catch(() => {
            // Restaura o botão e informa falha de conexão com o servidor
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = originalText;
            if (statusMsg) {
                statusMsg.innerHTML = `
                    <div style="background-color:#fde8e8; color:#9b1c1c; padding:14px; border-radius:12px; margin-bottom:16px; font-weight:600; font-size:0.88rem;">
                        ✕ Erro de conexão com o servidor. Verifique sua conexão e tente novamente.
                    </div>
                `;
            }
        });
    });
}

/* ==========================================================================
   5. MENU RESPONSIVO MOBILE
   ========================================================================== */
function initMobileNav() {
    const toggle = document.querySelector('.mobile-menu-toggle');
    const menu = document.querySelector('.nav-links-list');

    if (toggle && menu) {
        toggle.addEventListener('click', function () {
            // Alterna a visibilidade do menu suspenso em dispositivos móveis
            const isVisible = menu.style.display === 'flex';
            menu.style.display = isVisible ? 'none' : 'flex';
            // Quando aberto, aplica posicionamento vertical logo abaixo do cabeçalho
            if (!isVisible) {
                menu.style.flexDirection = 'column';
                menu.style.position = 'absolute';
                menu.style.top = '100%';
                menu.style.left = '0';
                menu.style.right = '0';
                menu.style.backgroundColor = '#fbf8f4';
                menu.style.padding = '20px';
                menu.style.borderBottom = '1px solid #eae3da';
                menu.style.boxShadow = '0 10px 20px rgba(0,0,0,0.08)';
            }
        });
    }
}

/* ==========================================================================
   6. MODAL DE COOKIES / PRIVACIDADE
   ========================================================================== */
function initCookieModal() {
    const btn = document.querySelector('.cookie-trigger-btn');
    if (!btn) return;

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        // Exibe aviso transparente reforçando que não há rastreamento por terceiros
        alert('Rede Valente: Priorizamos sua privacidade e segurança. Não coletamos dados de rastreamento de terceiros. As preferências desta sessão são temporárias e podem ser apagadas a qualquer momento.');
    });
}

/* ==========================================================================
   UTILITÁRIOS
   ========================================================================== */
/**
 * Escapa caracteres especiais de HTML para prevenir injeção de código (XSS) ao montar innerHTML.
 */
function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.toString().replace(/[&<>"']/g, m => map[m]);
}

/**
 * Escapa caracteres reservados de expressões regulares (RegExp) antes de usá-los em buscas/destaques.
 */
function escapeRegExp(string) {
    return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Atrasa a execução de uma função até que o usuário pare de disparar eventos pelo tempo definido (ms).
 */
function debounce(func, wait) {
    let timeout;
    return function (...args) {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
}
