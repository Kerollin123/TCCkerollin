-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 13/11/2026 às 16:00
-- Versão do servidor: 9.1.0
-- Versão do PHP: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `rede_valente`
--
CREATE DATABASE IF NOT EXISTS `rede_valente` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `rede_valente`;

-- --------------------------------------------------------

--
-- Estrutura para tabela `bairro`
--

DROP TABLE IF EXISTS `bairro`;
CREATE TABLE IF NOT EXISTS `bairro` (
  `id_bairro` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_cidade` int NOT NULL,
  PRIMARY KEY (`id_bairro`),
  UNIQUE KEY `uk_bairro_cidade` (`nome`,`id_cidade`),
  KEY `fk_bairro_cidade` (`id_cidade`)
) ENGINE=InnoDB AUTO_INCREMENT=148 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `bairro`
--

INSERT INTO `bairro` (`id_bairro`, `nome`, `id_cidade`) VALUES
(53, 'Adrianópolis', 26),
(117, 'Afogados', 21),
(99, 'Água Verde', 15),
(70, 'Águas Claras', 14),
(120, 'Aldeota', 24),
(55, 'Aleixo', 26),
(142, 'Aparecida', 3),
(63, 'Asa Norte', 14),
(62, 'Asa Sul', 14),
(86, 'Azenha', 18),
(35, 'Bangu', 5),
(131, 'Barão Geraldo', 2),
(41, 'Barra', 11),
(30, 'Barra da Tijuca', 5),
(39, 'Barris', 11),
(74, 'Barro Preto', 8),
(98, 'Batel', 15),
(4, 'Bela Vista', 1),
(92, 'Bela Vista', 18),
(123, 'Benfica', 24),
(100, 'Bigorrilho', 15),
(108, 'Boa Viagem', 21),
(93, 'Bom Fim', 18),
(50, 'Bonfim', 11),
(140, 'Boqueirão', 3),
(103, 'Boqueirão', 15),
(134, 'Botafogo', 2),
(26, 'Botafogo', 5),
(38, 'Brotas', 11),
(85, 'Buritis', 8),
(106, 'Cabral', 15),
(49, 'Cabula', 11),
(129, 'Cambuí', 2),
(145, 'Campo Grande', 3),
(34, 'Campo Grande', 5),
(46, 'Campo Grande', 11),
(114, 'Casa Forte', 21),
(135, 'Castelo', 2),
(69, 'Ceilândia', 14),
(128, 'Centro', 2),
(138, 'Centro', 3),
(20, 'Centro', 5),
(75, 'Centro', 8),
(97, 'Centro', 15),
(118, 'Centro', 24),
(52, 'Centro', 26),
(147, 'Centro', 49),
(1, 'Centro Histórico', 1),
(40, 'Centro Histórico', 11),
(87, 'Centro Histórico', 18),
(60, 'Chapada', 26),
(88, 'Cidade Baixa', 18),
(58, 'Cidade Nova', 26),
(6, 'Consolação', 1),
(23, 'Copacabana', 5),
(104, 'Cristo Rei', 15),
(111, 'Derby', 21),
(61, 'Dom Pedro', 26),
(141, 'Embaré', 3),
(113, 'Espinheiro', 21),
(124, 'Fátima', 24),
(27, 'Flamengo', 5),
(54, 'Flores', 26),
(81, 'Floresta', 8),
(77, 'Funcionários', 8),
(139, 'Gonzaga', 3),
(47, 'Graça', 11),
(112, 'Graças', 21),
(133, 'Guanabara', 2),
(71, 'Guará', 14),
(24, 'Ipanema', 5),
(15, 'Ipiranga', 1),
(9, 'Itaim Bibi', 1),
(44, 'Itapuã', 11),
(18, 'Itaquera', 1),
(36, 'Jacarepaguá', 5),
(105, 'Jardim Botânico', 15),
(136, 'Jardim Chapadão', 2),
(107, 'Juvevê', 15),
(67, 'Lago Norte', 14),
(66, 'Lago Sul', 14),
(16, 'Lapa', 1),
(21, 'Lapa', 5),
(25, 'Leblon', 5),
(5, 'Liberdade', 1),
(48, 'Liberdade', 11),
(78, 'Lourdes', 8),
(115, 'Madalena', 21),
(32, 'Madureira', 5),
(29, 'Maracanã', 5),
(146, 'Marapé', 3),
(33, 'Méier', 5),
(119, 'Meireles', 24),
(90, 'Menino Deus', 18),
(126, 'Messejana', 24),
(10, 'Moema', 1),
(89, 'Moinhos de Vento', 18),
(14, 'Mooca', 1),
(65, 'Noroeste', 14),
(132, 'Nova Campinas', 2),
(45, 'Ondina', 11),
(80, 'Pampulha', 8),
(125, 'Papicu', 24),
(127, 'Parangaba', 24),
(51, 'Parque 10 de Novembro', 26),
(95, 'Partenon', 18),
(17, 'Perdizes', 1),
(91, 'Petrópolis', 18),
(7, 'Pinheiros', 1),
(43, 'Pituba', 11),
(143, 'Ponta da Praia', 3),
(56, 'Ponta Negra', 26),
(101, 'Portão', 15),
(22, 'Praça XI', 5),
(83, 'Prado', 8),
(96, 'Praia de Belas', 18),
(121, 'Praia de Iracema', 24),
(109, 'Recife Antigo', 21),
(31, 'Recreio', 5),
(3, 'República', 1),
(42, 'Rio Vermelho', 11),
(72, 'Samambaia', 14),
(82, 'Santa Efigênia', 8),
(102, 'Santa Felicidade', 15),
(37, 'Santa Teresa', 5),
(12, 'Santana', 1),
(94, 'Santana', 18),
(79, 'Santo Agostinho', 8),
(19, 'Santo Amaro', 1),
(110, 'Santo Amaro', 21),
(59, 'São José Operário', 26),
(76, 'Savassi', 8),
(2, 'Sé', 1),
(84, 'Sion', 8),
(73, 'Sobradinho', 14),
(137, 'Sousas', 2),
(64, 'Sudoeste', 14),
(68, 'Taguatinga', 14),
(130, 'Taquaral', 2),
(57, 'Tarumã', 26),
(13, 'Tatuapé', 1),
(28, 'Tijuca', 5),
(122, 'Varjota', 24),
(116, 'Várzea', 21),
(8, 'Vila Madalena', 1),
(11, 'Vila Mariana', 1),
(144, 'Vila Mathias', 3);

-- --------------------------------------------------------

--
-- Estrutura para tabela `cidade`
--

DROP TABLE IF EXISTS `cidade`;
CREATE TABLE IF NOT EXISTS `cidade` (
  `id_cidade` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `id_estado` int NOT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  PRIMARY KEY (`id_cidade`),
  KEY `fk_cidade_estado` (`id_estado`)
) ENGINE=MyISAM AUTO_INCREMENT=50 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `cidade`
--

INSERT INTO `cidade` (`id_cidade`, `nome`, `id_estado`, `lat`, `lng`) VALUES
(1, 'São Paulo', 25, -23.5505000, -46.6333000),
(2, 'Campinas', 25, -22.9099000, -47.0626000),
(3, 'Santos', 25, -23.9608000, -46.3336000),
(4, 'São Bernardo do Campo', 25, -23.6939000, -46.5650000),
(5, 'Rio de Janeiro', 19, -22.9068000, -43.1729000),
(6, 'Niterói', 19, -22.8833000, -43.1036000),
(7, 'Duque de Caxias', 19, -22.7858000, -43.3117000),
(8, 'Belo Horizonte', 13, -19.9167000, -43.9345000),
(9, 'Uberlândia', 13, -18.9186000, -48.2772000),
(10, 'Juiz de Fora', 13, -21.7587000, -43.3496000),
(11, 'Salvador', 5, -12.9777000, -38.5016000),
(12, 'Feira de Santana', 5, -12.2664000, -38.9663000),
(13, 'Vitória da Conquista', 5, -14.8661000, -40.8394000),
(14, 'Brasília', 7, -15.7975000, -47.8919000),
(15, 'Curitiba', 16, -25.4290000, -49.2671000),
(16, 'Londrina', 16, -23.3045000, -51.1696000),
(17, 'Maringá', 16, -23.4210000, -51.9331000),
(18, 'Porto Alegre', 21, -30.0346000, -51.2177000),
(19, 'Caxias do Sul', 21, -29.1683000, -51.1794000),
(20, 'Pelotas', 21, -31.7654000, -52.3376000),
(21, 'Recife', 17, -8.0476000, -34.8770000),
(22, 'Olinda', 17, -8.0089000, -34.8553000),
(23, 'Caruaru', 17, -8.2833000, -35.9761000),
(24, 'Fortaleza', 6, -3.7319000, -38.5267000),
(25, 'Sobral', 6, -3.6883000, -40.3497000),
(26, 'Manaus', 4, -3.1190000, -60.0217000),
(27, 'Belém', 14, -1.4558000, -48.4902000),
(28, 'Ananindeua', 14, -1.3656000, -48.3744000),
(29, 'Goiânia', 9, -16.6869000, -49.2648000),
(30, 'Aparecida de Goiânia', 9, -16.8228000, -49.2483000),
(31, 'Florianópolis', 24, -27.5954000, -48.5480000),
(32, 'Joinville', 24, -26.3045000, -48.8487000),
(33, 'Blumenau', 24, -26.9194000, -49.0661000),
(34, 'Vitória', 8, -20.3155000, -40.3128000),
(35, 'Vila Velha', 8, -20.3297000, -40.2925000),
(36, 'Cuiabá', 11, -15.6014000, -56.0979000),
(37, 'Campo Grande', 12, -20.4697000, -54.6201000),
(38, 'Natal', 20, -5.7945000, -35.2110000),
(39, 'João Pessoa', 15, -7.1195000, -34.8450000),
(40, 'Maceió', 2, -9.6658000, -35.7350000),
(41, 'Teresina', 18, -5.0920000, -42.8038000),
(42, 'São Luís', 10, -2.5307000, -44.3068000),
(43, 'Aracaju', 26, -10.9472000, -37.0731000),
(44, 'Porto Velho', 22, -8.7619000, -63.9039000),
(45, 'Boa Vista', 23, 2.8235000, -60.6758000),
(46, 'Macapá', 3, 0.0356000, -51.0705000),
(47, 'Palmas', 27, -10.2128000, -48.3603000),
(48, 'Rio Branco', 1, -9.9753000, -67.8249000),
(49, 'Uruguaiana', 21, -29.7547000, -57.0883000);

-- --------------------------------------------------------

--
-- Estrutura para tabela `estado`
--

DROP TABLE IF EXISTS `estado`;
CREATE TABLE IF NOT EXISTS `estado` (
  `id_estado` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) NOT NULL,
  `sigla` char(2) NOT NULL,
  PRIMARY KEY (`id_estado`),
  UNIQUE KEY `sigla` (`sigla`)
) ENGINE=MyISAM AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `estado`
--

INSERT INTO `estado` (`id_estado`, `nome`, `sigla`) VALUES
(1, 'Acre', 'AC'),
(2, 'Alagoas', 'AL'),
(3, 'Amapá', 'AP'),
(4, 'Amazonas', 'AM'),
(5, 'Bahia', 'BA'),
(6, 'Ceará', 'CE'),
(7, 'Distrito Federal', 'DF'),
(8, 'Espírito Santo', 'ES'),
(9, 'Goiás', 'GO'),
(10, 'Maranhão', 'MA'),
(11, 'Mato Grosso', 'MT'),
(12, 'Mato Grosso do Sul', 'MS'),
(13, 'Minas Gerais', 'MG'),
(14, 'Pará', 'PA'),
(15, 'Paraíba', 'PB'),
(16, 'Paraná', 'PR'),
(17, 'Pernambuco', 'PE'),
(18, 'Piauí', 'PI'),
(19, 'Rio de Janeiro', 'RJ'),
(20, 'Rio Grande do Norte', 'RN'),
(21, 'Rio Grande do Sul', 'RS'),
(22, 'Rondônia', 'RO'),
(23, 'Roraima', 'RR'),
(24, 'Santa Catarina', 'SC'),
(25, 'São Paulo', 'SP'),
(26, 'Sergipe', 'SE'),
(27, 'Tocantins', 'TO');

-- --------------------------------------------------------

--
-- Estrutura para tabela `formulario`
--

DROP TABLE IF EXISTS `formulario`;
CREATE TABLE IF NOT EXISTS `formulario` (
  `id_formulario` int NOT NULL AUTO_INCREMENT,
  `id_usuario` int NOT NULL,
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
  `observacao_admin` varchar(500) DEFAULT NULL,
  `data_envio` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_formulario`),
  KEY `fk_formulario_usuario` (`id_usuario`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `informacao`
--

DROP TABLE IF EXISTS `informacao`;
CREATE TABLE IF NOT EXISTS `informacao` (
  `id_informacao` int NOT NULL AUTO_INCREMENT,
  `codigo` varchar(10) DEFAULT '01',
  `categoria` varchar(100) NOT NULL DEFAULT 'direitos',
  `titulo` varchar(500) NOT NULL,
  `resumo` varchar(500) DEFAULT NULL,
  `texto` text NOT NULL,
  `fonte` varchar(255) DEFAULT NULL,
  `link` varchar(500) DEFAULT NULL,
  `imagem` varchar(500) DEFAULT NULL,
  `anexo` varchar(500) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
  `id_usuario` int NOT NULL,
  `id_autor` int DEFAULT NULL,
  `id_aprovador` int DEFAULT NULL,
  `motivo_rejeicao` text,
  `data_publicacao` datetime DEFAULT CURRENT_TIMESTAMP,
  `data_criacao` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_informacao`),
  KEY `fk_informacao_usuario` (`id_usuario`)
) ENGINE=MyISAM AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `informacao`
--

INSERT INTO `informacao` (`id_informacao`, `codigo`, `categoria`, `titulo`, `resumo`, `texto`, `fonte`, `link`, `imagem`, `anexo`, `ativo`, `status`, `id_usuario`, `id_autor`, `id_aprovador`, `motivo_rejeicao`, `data_publicacao`, `data_criacao`) VALUES
(1, '01', 'acolhimento', 'Acolhimento e assistência', 'Conheça a rede pública de assistência social e os serviços que podem orientar famílias e indivíduos.', 'A rede pública de assistência social, estruturada pelo Sistema Único de Assistência Social (SUAS), é a porta de entrada para proteção de mulheres em situação de violência ou vulnerabilidade. Os Centros de Referência de Assistência Social (CRAS) realizam o acolhimento inicial preventivo e comunitário, enquanto os Centros de Referência Especializados de Assistência Social (CREAS) atuam no atendimento a pessoas em situação de violência física, psicológica e violação de direitos. O atendimento é humanizado, sigiloso e não requer queixa prévia na delegacia.', 'Ministério do Desenvolvimento e Assistência Social, Família e Combate à Fome (MDS)', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(2, '02', 'beneficios', 'Benefícios sociais', 'Consulte informações oficiais sobre o Cadastro Único e o acesso a programas sociais.', 'Mulheres em situação de vulnerabilidade ou que precisem romper ciclos de dependência econômica têm direito a se inscrever no Cadastro Único para Programas Sociais (CadÚnico). Por meio dele é possível acessar benefícios como o Bolsa Família (com prioridade legal para titulares mulheres chefes de família), Tarifa Social de Energia, Auxílio Gás e Benefício de Prestação Continuada (BPC), além de programas habitacionais com titularidade prioritária para a mulher vítima de violência.', 'Governo Federal - Portal gov.br / Cadastro Único', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(3, '03', 'denuncia', 'Canais de denúncia', 'O Ligue 180 orienta, informa sobre a rede de atendimento e recebe denúncias.', 'A Central de Atendimento à Mulher – Ligue 180 é um serviço público gratuito e confidencial que funciona 24 horas por dia, todos os dias da semana, em todo o território nacional e também pelo WhatsApp no número (61) 9610-0180. O canal registra denúncias de violência contra a mulher, encaminha os relatos aos órgãos competentes (Ministério Público, Delegacias, Defensorias) e orienta sobre os direitos e serviços de acolhimento mais próximos.', 'Ministério das Mulheres / Ligue 180', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(4, '04', 'protecao', 'Direitos e proteção', 'Entenda direitos básicos e caminhos oficiais para buscar proteção com segurança.', 'Toda mulher tem o direito fundamental à vida livre de violência, à integridade física, psicológica e patrimonial, garantidos pela Constituição Federal e tratados internacionais. Em caso de perigo ou agressão, medidas protetivas de urgência podem ser solicitadas em até 48 horas pelo juiz, incluindo o afastamento do agressor do lar, proibição de contato ou aproximação, e encaminhamento da mulher e dependentes para abrigos sigilosos quando necessário.', 'Conselho Nacional de Justiça (CNJ) / Lei Maria da Penha', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(5, '05', 'maria_da_penha', 'Lei Maria da Penha', 'Conheça as medidas de prevenção, assistência e proteção previstas na Lei nº 11.340/2006.', 'A Lei nº 11.340/2006 (Lei Maria da Penha) define 5 formas de violência doméstica e familiar: física, psicológica, sexual, patrimonial e moral. A lei estabelece mecanismos céleres para proteger a mulher: Medidas Protetivas de Urgência independentemente de tipificação penal prévia ou inquérito, criação dos Juizados de Violência Doméstica, programas de acompanhamento como a Patrulha Maria da Penha e proibição de penas pecuniárias (cestas básicas) ao agressor.', 'Lei Federal nº 11.340/2006 (Planalto)', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(6, '06', 'juridico', 'Orientação jurídica', 'Saiba onde procurar assistência jurídica pública e gratuita para compreender seus direitos.', 'A Defensoria Pública da União e dos Estados oferece assistência jurídica integral e totalmente gratuita para mulheres sem condições de arcar com advogados. Por meio dos Núcleos Especializados de Promoção e Defesa dos Direitos das Mulheres (NUDEM), as defensoras auxiliam em pedidos de medidas protetivas, divórcio, partilha de bens, guarda de filhos e pensão alimentícia, garantindo que a mulher seja ouvida com dignidade em juízo.', 'Defensoria Pública Geral / NUDEM', NULL, NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-06 09:01:18', '2026-11-06 09:01:18'),
(7, '07', 'acolhimento', 'teste', 'esse card foi feito para  testar', 'ultilizei esse card para teste de informações', 'Autoria própria', '', NULL, NULL, 1, 'aprovado', 1, 1, 1, NULL, '2026-11-12 17:39:11', '2026-11-12 17:39:11');

-- --------------------------------------------------------

--
-- Estrutura para tabela `instituicao`
--

DROP TABLE IF EXISTS `instituicao`;
CREATE TABLE IF NOT EXISTS `instituicao` (
  `id_instituicao` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(200) NOT NULL,
  `tipo` varchar(100) NOT NULL DEFAULT 'Delegacia da Mulher',
  `descricao` text,
  `telefone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `endereco` varchar(255) DEFAULT NULL,
  `bairro` varchar(150) DEFAULT NULL,
  `id_bairro` int DEFAULT NULL,
  `cep` varchar(20) DEFAULT NULL,
  `horario_funcionamento` varchar(150) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `verificado` tinyint(1) NOT NULL DEFAULT '1',
  `id_cidade` int NOT NULL,
  `id_usuario` int NOT NULL,
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_instituicao`),
  KEY `fk_instituicao_cidade` (`id_cidade`),
  KEY `fk_instituicao_usuario` (`id_usuario`)
) ENGINE=MyISAM AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `instituicao`
--

INSERT INTO `instituicao` (`id_instituicao`, `nome`, `tipo`, `descricao`, `telefone`, `email`, `endereco`, `bairro`, `id_bairro`, `cep`, `horario_funcionamento`, `lat`, `lng`, `ativo`, `verificado`, `id_cidade`, `id_usuario`, `criado_em`) VALUES
(1, '1ª DEAM - Delegacia de Defesa da Mulher (Centro)', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Atendimento 24h especializado para registro de boletim de ocorrência e solicitação imediata de medidas protetivas.', '(11) 3241-3325', 'deam.centro@policiacivil.sp.gov.br', 'Rua Cantareira, 390 - Centro Histórico', 'Centro Histórico', 1, '01024-000', 'Atendimento 24 horas', -23.5414000, -46.6295000, 1, 1, 1, 1, '2026-11-06 09:01:18'),
(2, 'Centro de Referência da Mulher 25 de Março', 'Centro de Referência da Mulher (CRAM)', 'Espaço de acolhimento social, psicológico e orientação jurídica humanizada sem julgamentos.', '(11) 3106-1100', 'crm25marco@prefeitura.sp.gov.br', 'Rua Líbero Badaró, 119 - Sé', 'Sé', 2, '01009-000', 'Segunda a Sexta, 08h às 17h', -23.5489000, -46.6340000, 1, 1, 1, 1, '2026-11-06 09:01:18'),
(3, 'DEAM Rio de Janeiro - Delegacia Especial', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Delegacia especializada com equipe capacitada e plantão contínuo para urgências.', '(21) 2332-9962', 'deam.centro@pcerj.rj.gov.br', 'Rua Visconde do Rio Branco, 12 - Centro', 'Centro', 20, '20060-080', 'Atendimento 24 horas', -22.9068000, -43.1843000, 1, 1, 5, 1, '2026-11-06 09:01:18'),
(4, 'CIAM Chiquinha Gonzaga', 'Centro Integrado de Atendimento à Mulher', 'Atendimento social e psicológico para mulheres em situação de violência.', '(21) 2517-2726', 'ciam.chiquinha@governo.rj.gov.br', 'Rua Benedito Hipólito, 125 - Praça XI', 'Praça XI', 22, '20211-130', 'Segunda a Sexta, 09h às 17h', -22.9118000, -43.1952000, 1, 1, 5, 1, '2026-11-06 09:01:18'),
(5, 'DEAM Salvador - Brotas', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Atendimento e registro de ocorrências para proteção integral da mulher.', '(71) 3116-7000', 'deam.salvador@pc.ba.gov.br', 'Rua Padre Luiz Filgueiras, s/n - Engenho Velho de Brotas', 'Brotas', 38, '40243-340', 'Atendimento 24 horas', -12.9868000, -38.4975000, 1, 1, 11, 1, '2026-11-06 09:01:18'),
(6, 'Centro de Referência Loreta Valadares', 'Centro de Referência da Mulher (CRAM)', 'Apoio psicológico, assistência social e acompanhamento jurídico gratuito.', '(71) 3202-7314', 'crlv.salvador@salvador.ba.gov.br', 'Praça Almirante Coelho Neto, 01 - Barris', 'Barris', 39, '40070-130', 'Segunda a Sexta, 08h30 às 17h', -12.9825000, -38.5135000, 1, 1, 11, 1, '2026-11-06 09:01:18'),
(7, 'DEAM Manaus - Parque 10', 'Delegacia Especializada em Crimes Contra a Mulher', 'Acolhimento de denúncias, encaminhamento para exames periciais e medidas protetivas.', '(92) 3236-7012', 'deam.manaus@policiacivil.am.gov.br', 'Av. Mário Ypiranga, s/n - Parque 10 de Novembro', 'Parque 10 de Novembro', 51, '69055-001', 'Atendimento 24 horas', -3.0886000, -60.0152000, 1, 1, 26, 1, '2026-11-06 09:01:18'),
(8, 'DEAM Brasília - Asa Sul', 'Delegacia Especial de Atendimento à Mulher (DEAM)', 'Atendimento humanizado 24h no Distrito Federal com salas de acolhimento reservadas.', '(61) 3207-6172', 'deam@pcdf.df.gov.br', 'EQS 204/205 - Asa Sul', 'Asa Sul', 62, '70234-400', 'Atendimento 24 horas', -15.8082000, -47.8967000, 1, 1, 14, 1, '2026-11-06 09:01:18'),
(9, 'DEAM Belo Horizonte', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Plantão 24h para registro de boletins e acompanhamento protetivo.', '(31) 3330-5752', 'deam.bh@policiacivil.mg.gov.br', 'Av. Barbacena, 288 - Barro Preto', 'Barro Preto', 74, '30190-130', 'Atendimento 24 horas', -19.9234000, -43.9538000, 1, 1, 8, 1, '2026-11-06 09:01:18'),
(10, 'DEAM Porto Alegre', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Apoio integral e imediato, com equipe multidisciplinar de acolhimento.', '(51) 3288-2172', 'deam-poa@pc.rs.gov.br', 'Rua Professor Freitas e Castro, 720 - Azenha', 'Azenha', 86, '90160-090', 'Atendimento 24 horas', -30.0487000, -51.2166000, 1, 1, 18, 1, '2026-11-06 09:01:18'),
(11, 'CRAM Uruguaiana', 'Centro de Referência de Atendimento à Mulher (CRAM)', 'Vinculado à Secretaria Municipal de Desenvolvimento Social (SEDES), oferece atendimento psicossocial, orientação jurídica e suporte a mulheres em situação de violência doméstica.', '(55) 99939-8735', 'cram.sedesh@uruguaiana.rs.gov.br', 'Rua Dr. Maia, nº 3112 (2º andar, junto à SEDES), Bairro Centro.', 'Centro', 147, '', '0', -29.7580000, -57.0890000, 1, 1, 49, 1, '2026-11-06 11:18:46'),
(12, 'DEAM Uruguiana', 'Delegacia Especializada de Atendimento à Mulher (DEAM)', 'Unidade da Polícia Civil voltada especificamente para o registro de ocorrências, investigação de crimes de violência contra a mulher e medidas protetivas.', '(55) 3411-3138', 'uruguaiana-deam@pc.rs.gov.br', 'Avenida Presidente Getúlio Vargas, nº 3905 (3º andar), Bairro Santana', 'Centro', 147, '', '0', -29.7562000, -57.0865000, 1, 1, 49, 1, '2026-11-06 11:35:52');

-- --------------------------------------------------------

--
-- Estrutura para tabela `pergunta_formulario`
--

DROP TABLE IF EXISTS `pergunta_formulario`;
CREATE TABLE IF NOT EXISTS `pergunta_formulario` (
  `id_pergunta` int NOT NULL AUTO_INCREMENT,
  `pergunta` text NOT NULL,
  PRIMARY KEY (`id_pergunta`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `profissional`
--

DROP TABLE IF EXISTS `profissional`;
CREATE TABLE IF NOT EXISTS `profissional` (
  `id_profissional` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(200) NOT NULL,
  `descricao` text,
  `tipo_profissional` varchar(100) NOT NULL,
  `crp` varchar(50) DEFAULT NULL,
  `especialidade` varchar(200) DEFAULT NULL,
  `telefone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `endereco` varchar(255) DEFAULT NULL,
  `modalidade` enum('online','presencial','ambos') NOT NULL DEFAULT 'ambos',
  `ativo` tinyint(1) NOT NULL DEFAULT '0',
  `aprovado` tinyint(1) NOT NULL DEFAULT '0',
  `id_cidade` int NOT NULL,
  `id_usuario` int NOT NULL,
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_profissional`),
  KEY `fk_profissional_cidade` (`id_cidade`),
  KEY `fk_profissional_usuario` (`id_usuario`)
) ENGINE=MyISAM AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `profissional`
--

INSERT INTO `profissional` (`id_profissional`, `nome`, `descricao`, `tipo_profissional`, `crp`, `especialidade`, `telefone`, `email`, `endereco`, `modalidade`, `ativo`, `aprovado`, `id_cidade`, `id_usuario`, `criado_em`) VALUES
(1, 'Dra. Mariana ', 'Atendimento psicológico acolhedor, fundamentado na escuta ativa, sem julgamentos e com foco na autonomia emocional.', 'Psicóloga Clínica', 'CRP 06/142981', 'Acolhimento em Crise, Traumas e Saúde Mental Feminina', '(11) 98765-4321', 'mariana.psi@gmail', 'Atendimento Telepsicologia & Presencial', 'ambos', 1, 1, 1, 1, '2026-11-06 09:01:18'),
(2, 'julia almeida', 'Orientação sobre direitos sociais, inclusão no CadÚnico e suporte na busca por abrigamento temporário seguro.', 'Assistente Social', 'CRESS 14.892/SP', 'Articulação de Redes de Proteção e Acesso a Benefícios', '(11) 97654-3210', 'julia.social@gmail', 'São Paulo - SP', 'online', 1, 1, 1, 1, '2026-11-06 09:01:18'),
(4, 'loren Bairros', '', 'Psicóloga Clínica', '', 'acolhimento', '55 999999999', 'lorenB@gmail.com', 'clinica online, bairro joão paulo', 'online', 1, 1, 49, 1, '2026-11-06 10:36:04');

-- --------------------------------------------------------

--
-- Estrutura para tabela `resposta_formulario`
--

DROP TABLE IF EXISTS `resposta_formulario`;
CREATE TABLE IF NOT EXISTS `resposta_formulario` (
  `id_resposta` int NOT NULL AUTO_INCREMENT,
  `id_formulario` int NOT NULL,
  `id_pergunta` int NOT NULL,
  `resposta` text NOT NULL,
  PRIMARY KEY (`id_resposta`),
  KEY `fk_resposta_formulario` (`id_formulario`),
  KEY `fk_resposta_pergunta` (`id_pergunta`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuario`
--

DROP TABLE IF EXISTS `usuario`;
CREATE TABLE IF NOT EXISTS `usuario` (
  `id_usuario` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `senha` varchar(255) NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `tipo` enum('voluntario','admin') NOT NULL,
  `senha_definida` tinyint(1) NOT NULL DEFAULT '1',
  `token_senha` varchar(64) DEFAULT NULL,
  `token_expira` datetime DEFAULT NULL,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `email` (`email`)
) ENGINE=MyISAM AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `usuario`
--

INSERT INTO `usuario` (`id_usuario`, `nome`, `email`, `senha`, `ativo`, `tipo`, `senha_definida`, `token_senha`, `token_expira`) VALUES
(1, 'kerollin alves', 'kerollin@admin.com', '$2y$10$K3amDkZkEB3Mm9PlhG5q2.L5p6ntWedjqaTUtOb8D0O3WR/apZKZe', 1, 'admin', 1, NULL, NULL),
(2, 'julia', 'julia@gmail.com', '$2y$10$114Vo9T2HgFOfRFRzdip..jJGQrvvOBc8Ya0s3stIICDQo4NlNYQ2', 1, 'voluntario', 1, NULL, NULL),
(3, 'lóren', 'lorenb@gmail.com', '$2y$10$JEOdBWUEtaoX4BOO4g8hOuudSRNd1l7ft8rkEQmdIOY16RH0BjHbG', 1, 'voluntario', 1, NULL, NULL),
(4, 'cris', 'cris@vlt.com', '$2y$10$1XW6WwEYGdpy/KjoEZ20Be4YQRxer3cJN9ng.YcpYJ9szSk2OqrUO', 1, 'voluntario', 1, NULL, NULL);

-- --------------------------------------------------------

--
-- Estrutura para tabela `voluntario_inscricao`
--

DROP TABLE IF EXISTS `voluntario_inscricao`;
CREATE TABLE IF NOT EXISTS `voluntario_inscricao` (
  `id_inscricao` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `telefone` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `area_atuacao` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_estado` int NOT NULL,
  `id_cidade` int NOT NULL,
  `autorizacao` tinyint(1) NOT NULL DEFAULT '1',
  `status` enum('pendente','aprovado','em_contato','rejeitado') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pendente',
  `observacoes` text COLLATE utf8mb4_unicode_ci,
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_inscricao`),
  KEY `fk_inscricao_cidade` (`id_cidade`),
  KEY `fk_inscricao_estado` (`id_estado`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `voluntario_inscricao`
--

INSERT INTO `voluntario_inscricao` (`id_inscricao`, `nome`, `email`, `telefone`, `area_atuacao`, `id_estado`, `id_cidade`, `autorizacao`, `status`, `observacoes`, `criado_em`) VALUES
(1, 'Ana Clara Silva', 'anaclara@exemplo.com', '(11) 98765-4321', 'Apoio Psicológico', 25, 1, 1, 'aprovado', NULL, '2026-11-06 09:15:31'),
(2, 'kety arriaga', 'kety2@gmail.com', '55 992515886', 'psicologa', 21, 19, 1, 'aprovado', NULL, '2026-11-06 09:24:26'),
(3, 'lóren', 'lorenB@gmail.com', '55 999999999', 'psicologa', 21, 49, 1, 'aprovado', NULL, '2026-11-06 10:32:47'),
(4, 'cris', 'cris@vlt.com', '55 999999999', 'psicologa', 21, 49, 1, 'aprovado', NULL, '2026-11-12 19:04:11');

-- --------------------------------------------------------

--
-- Estrutura para tabela `config_email`
--

DROP TABLE IF EXISTS `config_email`;
CREATE TABLE IF NOT EXISTS `config_email` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
