<?php
/**
 * ============================================================================
 * PORTAL AUTISMO - Sistema Completo em PHP
 * ============================================================================
 * 
 * Arquivo único com toda a lógica do site:
 * - Banco de dados
 * - Autenticação
 * - Formulário de contato
 * - Páginas de conteúdo
 * 
 * Autor: Portal Autismo
 * Versão: 1.0.0
 * Data: 2025
 * 
 * ============================================================================
 */

// ============================================================================
// CONFIGURAÇÕES INICIAIS
// ============================================================================

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Definir timezone
date_default_timezone_set('America/Sao_Paulo');

// ============================================================================
// CONFIGURAÇÃO DO BANCO DE DADOS
// ============================================================================

class Database {
    private $host = 'localhost';
    private $db = 'portal_autismo';
    private $user = 'root';
    private $pass = '';
    private $conn;

    public function connect() {
        $this->conn = new mysqli($this->host, $this->user, $this->pass, $this->db);
        
        if ($this->conn->connect_error) {
            die("Erro de conexão: " . $this->conn->connect_error);
        }
        
        $this->conn->set_charset("utf8mb4");
        return $this->conn;
    }

    public function query($sql) {
        return $this->conn->query($sql);
    }

    public function prepare($sql) {
        return $this->conn->prepare($sql);
    }

    public function escape($string) {
        return $this->conn->real_escape_string($string);
    }

    public function close() {
        $this->conn->close();
    }
}

// ============================================================================
// CLASSE DE AUTENTICAÇÃO
// ============================================================================

class Auth {
    private $db;

    public function __construct($database) {
        $this->db = $database;
    }

    /**
     * Registrar novo usuário
     */
    public function register($nome, $email, $telefone, $tipo_usuario, $senha) {
        $email = $this->db->escape($email);
        $nome = $this->db->escape($nome);
        $telefone = $this->db->escape($telefone);
        $tipo_usuario = $this->db->escape($tipo_usuario);
        $senha_hash = password_hash($senha, PASSWORD_BCRYPT);

        $sql = "INSERT INTO usuarios_autenticados (nome, email, telefone, tipo_usuario, senha_hash) 
                VALUES ('$nome', '$email', '$telefone', '$tipo_usuario', '$senha_hash')";

        if ($this->db->query($sql)) {
            return true;
        }
        return false;
    }

    /**
     * Fazer login
     */
    public function login($email, $senha) {
        $email = $this->db->escape($email);
        
        $sql = "SELECT * FROM usuarios_autenticados WHERE email = '$email' LIMIT 1";
        $result = $this->db->query($sql);

        if ($result && $result->num_rows > 0) {
            $user = $result->fetch_assoc();
            
            if (password_verify($senha, $user['senha_hash'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_nome'] = $user['nome'];
                $_SESSION['user_tipo'] = $user['tipo_usuario'];
                
                // Registrar login no histórico
                $ip = $_SERVER['REMOTE_ADDR'];
                $sql_log = "INSERT INTO historico_login (usuario_id, email, ip_address, status) 
                           VALUES ({$user['id']}, '$email', '$ip', 'sucesso')";
                $this->db->query($sql_log);
                
                return true;
            }
        }
        return false;
    }

    /**
     * Fazer logout
     */
    public function logout() {
        session_destroy();
        return true;
    }

    /**
     * Verificar se está autenticado
     */
    public function isAuthenticated() {
        return isset($_SESSION['user_id']);
    }

    /**
     * Obter usuário atual
     */
    public function getCurrentUser() {
        if ($this->isAuthenticated()) {
            return [
                'id' => $_SESSION['user_id'],
                'email' => $_SESSION['user_email'],
                'nome' => $_SESSION['user_nome'],
                'tipo' => $_SESSION['user_tipo']
            ];
        }
        return null;
    }
}

// ============================================================================
// CLASSE DE CONTATOS
// ============================================================================

class Contato {
    private $db;

    public function __construct($database) {
        $this->db = $database;
    }

    /**
     * Enviar novo contato
     */
    public function enviar($nome, $email, $telefone, $categoria, $mensagem, $usuario_id = null) {
        $nome = $this->db->escape($nome);
        $email = $this->db->escape($email);
        $telefone = $this->db->escape($telefone);
        $categoria = $this->db->escape($categoria);
        $mensagem = $this->db->escape($mensagem);

        $usuario_id_sql = $usuario_id ? $usuario_id : 'NULL';

        $sql = "INSERT INTO usuarios (nome, email, telefone, categoria_interesse, mensagem, usuario_autenticado_id, status) 
                VALUES ('$nome', '$email', '$telefone', '$categoria', '$mensagem', $usuario_id_sql, 'novo')";

        if ($this->db->query($sql)) {
            return [
                'sucesso' => true,
                'mensagem' => 'Mensagem enviada com sucesso!',
                'contato_id' => $this->db->conn->insert_id
            ];
        }
        return [
            'sucesso' => false,
            'mensagem' => 'Erro ao enviar mensagem'
        ];
    }

    /**
     * Listar contatos do usuário
     */
    public function listarDoUsuario($usuario_id) {
        $sql = "SELECT * FROM usuarios WHERE usuario_autenticado_id = $usuario_id ORDER BY data_criacao DESC";
        $result = $this->db->query($sql);
        
        $contatos = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $contatos[] = $row;
            }
        }
        return $contatos;
    }

    /**
     * Obter contato por ID
     */
    public function obter($id) {
        $sql = "SELECT * FROM usuarios WHERE id = $id LIMIT 1";
        $result = $this->db->query($sql);
        
        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }
        return null;
    }

    /**
     * Atualizar status do contato
     */
    public function atualizarStatus($id, $status) {
        $status = $this->db->escape($status);
        $sql = "UPDATE usuarios SET status = '$status' WHERE id = $id";
        return $this->db->query($sql);
    }

    /**
     * Responder contato
     */
    public function responder($usuario_id, $contato_id, $resposta) {
        $resposta = $this->db->escape($resposta);
        
        $sql = "INSERT INTO respostas_contato (usuario_autenticado_id, contato_id, tipo_resposta, conteudo) 
                VALUES ($usuario_id, $contato_id, 'resposta', '$resposta')";
        
        if ($this->db->query($sql)) {
            $this->atualizarStatus($contato_id, 'respondido');
            return true;
        }
        return false;
    }
}

// ============================================================================
// INICIALIZAR BANCO DE DADOS
// ============================================================================

$database = new Database();
$database->connect();

// Criar tabelas se não existirem
$sql_criar_tabelas = "
CREATE TABLE IF NOT EXISTS usuarios_autenticados (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome TEXT,
  email VARCHAR(320) UNIQUE,
  telefone VARCHAR(20),
  tipo_usuario ENUM('docente', 'cuidador', 'visitante') DEFAULT 'visitante',
  senha_hash TEXT,
  role ENUM('user', 'admin') DEFAULT 'user',
  createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(120) NOT NULL,
  telefone VARCHAR(20),
  categoria_interesse VARCHAR(50),
  mensagem LONGTEXT NOT NULL,
  usuario_autenticado_id INT,
  status ENUM('novo', 'respondido', 'arquivado') DEFAULT 'novo',
  data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_autenticado_id) REFERENCES usuarios_autenticados(id) ON DELETE SET NULL,
  INDEX idx_email (email),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sessoes_usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_autenticado_id INT NOT NULL,
  token LONGTEXT NOT NULL UNIQUE,
  ip_address VARCHAR(45),
  data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  data_expiracao TIMESTAMP,
  ativa INT DEFAULT 1,
  FOREIGN KEY (usuario_autenticado_id) REFERENCES usuarios_autenticados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS historico_login (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT,
  email VARCHAR(120),
  data_login TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  ip_address VARCHAR(45),
  status ENUM('sucesso', 'falha', 'bloqueado') DEFAULT 'sucesso',
  motivo_falha LONGTEXT,
  FOREIGN KEY (usuario_id) REFERENCES usuarios_autenticados(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS respostas_contato (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_autenticado_id INT NOT NULL,
  contato_id INT NOT NULL,
  tipo_resposta ENUM('resposta', 'pendente') DEFAULT 'pendente',
  conteudo LONGTEXT,
  data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_autenticado_id) REFERENCES usuarios_autenticados(id) ON DELETE CASCADE,
  FOREIGN KEY (contato_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

// Executar criação de tabelas
foreach (explode(';', $sql_criar_tabelas) as $sql) {
    if (trim($sql)) {
        $database->query($sql);
    }
}

// ============================================================================
// INICIALIZAR CLASSES
// ============================================================================

$auth = new Auth($database);
$contato = new Contato($database);

// ============================================================================
// PROCESSAR REQUISIÇÕES
// ============================================================================

$pagina = $_GET['page'] ?? 'home';
$acao = $_POST['acao'] ?? null;

// Processar login
if ($acao === 'login') {
    $email = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';
    
    if ($auth->login($email, $senha)) {
        $_SESSION['mensagem'] = 'Login realizado com sucesso!';
        header('Location: ?page=perfil');
        exit;
    } else {
        $_SESSION['erro'] = 'Email ou senha inválidos!';
    }
}

// Processar cadastro
if ($acao === 'cadastro') {
    $nome = $_POST['nome'] ?? '';
    $email = $_POST['email'] ?? '';
    $telefone = $_POST['telefone'] ?? '';
    $tipo_usuario = $_POST['tipo_usuario'] ?? 'visitante';
    $senha = $_POST['senha'] ?? '';
    $confirmar_senha = $_POST['confirmar_senha'] ?? '';

    if ($senha === $confirmar_senha && strlen($senha) >= 6) {
        if ($auth->register($nome, $email, $telefone, $tipo_usuario, $senha)) {
            $_SESSION['mensagem'] = 'Cadastro realizado com sucesso! Faça login para continuar.';
            header('Location: ?page=login');
            exit;
        } else {
            $_SESSION['erro'] = 'Erro ao cadastrar. Email pode já estar registrado.';
        }
    } else {
        $_SESSION['erro'] = 'Senhas não conferem ou são muito curtas.';
    }
}

// Processar envio de contato
if ($acao === 'enviar_contato') {
    $nome = $_POST['nome'] ?? '';
    $email = $_POST['email'] ?? '';
    $telefone = $_POST['telefone'] ?? '';
    $categoria = $_POST['categoria'] ?? '';
    $mensagem = $_POST['mensagem'] ?? '';
    
    $usuario_id = $auth->isAuthenticated() ? $_SESSION['user_id'] : null;
    
    $resultado = $contato->enviar($nome, $email, $telefone, $categoria, $mensagem, $usuario_id);
    
    if ($resultado['sucesso']) {
        $_SESSION['mensagem'] = $resultado['mensagem'];
    } else {
        $_SESSION['erro'] = $resultado['mensagem'];
    }
}

// Processar logout
if ($acao === 'logout') {
    $auth->logout();
    $_SESSION['mensagem'] = 'Logout realizado com sucesso!';
    header('Location: ?page=home');
    exit;
}

// ============================================================================
// FUNÇÃO PARA RENDERIZAR PÁGINAS
// ============================================================================

function renderizarPagina($pagina, $auth, $contato) {
    $usuario = $auth->getCurrentUser();
    
    switch ($pagina) {
        case 'home':
            return renderHome($usuario, $contato);
        case 'sobre':
            return renderSobre();
        case 'identificar':
            return renderIdentificar();
        case 'comunicacao':
            return renderComunicacao();
        case 'docentes':
            return renderDocentes();
        case 'cuidadores':
            return renderCuidadores();
        case 'login':
            return renderLogin();
        case 'cadastro':
            return renderCadastro();
        case 'perfil':
            return $auth->isAuthenticated() ? renderPerfil($usuario, $contato) : renderLogin();
        default:
            return renderHome($usuario, $contato);
    }
}

// ============================================================================
// PÁGINAS
// ============================================================================

function renderHome($usuario, $contato) {
    ob_start();
    ?>
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h1>Compreendendo o Transtorno do Espectro Autista</h1>
                <p>Informações, dicas e orientações para famílias, educadores e cuidadores de pessoas com TEA. Juntos construímos uma sociedade mais inclusiva e acolhedora.</p>
                <div class="hero-buttons">
                    <a href="?page=sobre" class="btn btn-primary">O que é Autismo</a>
                    <a href="?page=identificar" class="btn btn-secondary">Como Identificar</a>
                </div>
            </div>
        </div>
    </section>

    <section class="navegacao">
        <div class="container">
            <h2>Navegue pelo Portal</h2>
            <div class="cards-grid">
                <div class="card">
                    <h3>ℹ️ Como Identificar</h3>
                    <p>Sinais e sintomas de autismo em diferentes faixas etárias</p>
                    <a href="?page=identificar" class="btn btn-small">Saiba Mais</a>
                </div>
                <div class="card">
                    <h3>💬 Comunicação</h3>
                    <p>Dicas práticas de comunicação com pessoas autistas</p>
                    <a href="?page=comunicacao" class="btn btn-small">Saiba Mais</a>
                </div>
                <div class="card">
                    <h3>📚 Para Docentes</h3>
                    <p>Estratégias para professores de alunos autistas</p>
                    <a href="?page=docentes" class="btn btn-small">Saiba Mais</a>
                </div>
                <div class="card">
                    <h3>❤️ Para Cuidadores</h3>
                    <p>Orientações para famílias e cuidadores</p>
                    <a href="?page=cuidadores" class="btn btn-small">Saiba Mais</a>
                </div>
            </div>
        </div>
    </section>

    <section class="sobre-autismo">
        <div class="container">
            <h2>O que é o Autismo?</h2>
            <p>O Transtorno do Espectro Autista (TEA) é um distúrbio do neurodesenvolvimento caracterizado por dificuldades persistentes na comunicação social e interação social, acompanhadas de padrões de comportamento, interesses ou atividades restritos e repetitivos.</p>
            <p>Os sintomas estão relacionados principalmente à dificuldade de comunicação e socialização, acompanhados de comportamentos e interesses intensos, como interesse excessivo por tópicos específicos, dificuldade de adaptação a mudanças na rotina ou movimentos repetitivos.</p>
            <p>Cada pessoa no espectro é única, com suas próprias características, habilidades e desafios. Por isso, é fundamental compreender e respeitar a individualidade de cada autista.</p>
            <a href="?page=sobre" class="btn btn-primary">Saiba Mais sobre o TEA</a>
        </div>
    </section>

    <section class="simbolos">
        <div class="container">
            <h2>Símbolos do Autismo</h2>
            <div class="simbolos-grid">
                <div class="simbolo">
                    <span class="emoji">🧩</span>
                    <h3>Quebra-cabeça</h3>
                    <p>Cada peça é única, assim como cada autista</p>
                </div>
                <div class="simbolo">
                    <span class="emoji">♾️</span>
                    <h3>Infinito</h3>
                    <p>A neurodiversidade é infinita e multifacetada</p>
                </div>
                <div class="simbolo">
                    <span class="emoji">🌻</span>
                    <h3>Girassol</h3>
                    <p>Representa inclusão e aceitação</p>
                </div>
                <div class="simbolo">
                    <span class="emoji">💙</span>
                    <h3>Azul</h3>
                    <p>Cor oficial de conscientização do autismo</p>
                </div>
            </div>
        </div>
    </section>

    <section class="formulario-contato">
        <div class="container">
            <h2>Envie-nos uma Mensagem</h2>
            <form method="POST" class="form">
                <input type="hidden" name="acao" value="enviar_contato">
                
                <div class="form-group">
                    <label for="nome">Nome Completo *</label>
                    <input type="text" id="nome" name="nome" required>
                </div>

                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" required>
                </div>

                <div class="form-group">
                    <label for="telefone">Telefone (Opcional)</label>
                    <input type="tel" id="telefone" name="telefone">
                </div>

                <div class="form-group">
                    <label for="categoria">Assunto *</label>
                    <select id="categoria" name="categoria" required>
                        <option value="">Selecione uma categoria</option>
                        <option value="duvida">❓ Dúvida</option>
                        <option value="sugestao">💡 Sugestão</option>
                        <option value="relato">📝 Relato</option>
                        <option value="reclamacao">⚠️ Reclamação</option>
                        <option value="outro">📞 Outro</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="mensagem">Mensagem *</label>
                    <textarea id="mensagem" name="mensagem" rows="5" required></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Enviar Mensagem</button>
            </form>
        </div>
    </section>

    <section class="cta">
        <div class="container">
            <h2>Juntos pela Inclusão</h2>
            <p>A compreensão e a aceitação são fundamentais para construir uma sociedade mais inclusiva e acolhedora.</p>
            <a href="?page=sobre" class="btn btn-light">Saiba Mais</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderSobre() {
    ob_start();
    ?>
    <section class="pagina-conteudo">
        <div class="container">
            <h1>O que é Autismo?</h1>
            
            <h2>Definição</h2>
            <p>O Transtorno do Espectro Autista (TEA) é um distúrbio do neurodesenvolvimento que afeta a forma como uma pessoa processa informações, interage socialmente e se comporta.</p>

            <h2>Características Principais</h2>
            <ul>
                <li><strong>Dificuldades na Comunicação Social:</strong> Desafios em compreender e usar linguagem verbal e não-verbal</li>
                <li><strong>Padrões de Comportamento Repetitivos:</strong> Movimentos repetitivos, interesses intensos e rotinas rígidas</li>
                <li><strong>Sensibilidades Sensoriais:</strong> Reações intensas a sons, luzes, texturas ou cheiros</li>
                <li><strong>Dificuldade de Adaptação:</strong> Desconforto com mudanças na rotina</li>
            </ul>

            <h2>Espectro Autista</h2>
            <p>O autismo é chamado de "espectro" porque cada pessoa autista é única. Algumas pessoas podem ser altamente funcionais e independentes, enquanto outras podem precisar de apoio significativo. Não há dois autistas iguais.</p>

            <h2>Prevalência</h2>
            <p>De acordo com estudos recentes, aproximadamente 1 em cada 100 crianças é diagnosticada com autismo. A prevalência tem aumentado ao longo dos anos, tanto devido a melhor conscientização quanto a critérios diagnósticos mais abrangentes.</p>

            <h2>Causas</h2>
            <p>A causa exata do autismo ainda não é completamente compreendida, mas pesquisas indicam que fatores genéticos e ambientais podem estar envolvidos. Não é causado por criação dos pais, dieta ou qualquer coisa que os pais fizeram ou não fizeram.</p>

            <a href="?page=home" class="btn btn-primary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderIdentificar() {
    ob_start();
    ?>
    <section class="pagina-conteudo">
        <div class="container">
            <h1>Como Identificar Autismo</h1>
            
            <h2>Sinais em Crianças Pequenas (0-3 anos)</h2>
            <ul>
                <li>Falta de contato visual ou contato visual incomum</li>
                <li>Atraso na fala ou linguagem</li>
                <li>Dificuldade em responder ao próprio nome</li>
                <li>Movimentos repetitivos (balançar, girar, bater as mãos)</li>
                <li>Falta de interesse em brincadeiras sociais</li>
                <li>Sensibilidades sensoriais (sons altos, texturas)</li>
            </ul>

            <h2>Sinais em Crianças em Idade Escolar (4-12 anos)</h2>
            <ul>
                <li>Dificuldade em fazer amigos e interagir socialmente</li>
                <li>Interesses intensos e restritos</li>
                <li>Dificuldade em compreender emoções e expressões faciais</li>
                <li>Preferência por rotinas e dificuldade com mudanças</li>
                <li>Comportamentos repetitivos ou rituais</li>
                <li>Sensibilidades sensoriais acentuadas</li>
            </ul>

            <h2>Sinais em Adolescentes e Adultos</h2>
            <ul>
                <li>Dificuldade em manter relacionamentos sociais</li>
                <li>Comunicação literal ou dificuldade com ironia</li>
                <li>Interesses muito específicos e profundos</li>
                <li>Fadiga social após interações</li>
                <li>Padrões de sono irregulares</li>
                <li>Ansiedade ou depressão associadas</li>
            </ul>

            <h2>Importante</h2>
            <p>Se você suspeita que alguém pode ter autismo, procure um profissional qualificado (psicólogo, psiquiatra ou neurologista) para uma avaliação adequada. O diagnóstico precoce é importante para acesso a apoios e recursos.</p>

            <a href="?page=home" class="btn btn-primary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderComunicacao() {
    ob_start();
    ?>
    <section class="pagina-conteudo">
        <div class="container">
            <h1>Comunicação com Pessoas Autistas</h1>
            
            <h2>Dicas Práticas</h2>
            
            <h3>1. Seja Direto e Claro</h3>
            <p>Use linguagem simples e direta. Evite ironia, sarcasmo ou expressões idiomáticas que possam ser confusas.</p>

            <h3>2. Respeite o Espaço Pessoal</h3>
            <p>Nem todos os autistas gostam de contato físico. Sempre peça permissão antes de tocar.</p>

            <h3>3. Dê Tempo para Processar</h3>
            <p>Pessoas autistas podem precisar de mais tempo para processar informações e responder. Não apresse.</p>

            <h3>4. Evite Estímulos Sensoriais Excessivos</h3>
            <p>Reduza barulhos altos, luzes brilhantes ou ambientes muito caóticos quando possível.</p>

            <h3>5. Use Comunicação Visual</h3>
            <p>Imagens, diagramas e texto escrito podem ser mais eficazes que apenas palavras.</p>

            <h3>6. Seja Paciente e Respeitoso</h3>
            <p>Aceite diferentes formas de comunicação. Nem todos os autistas falam ou se comunicam da mesma forma.</p>

            <h3>7. Não Assuma Intenções</h3>
            <p>Se algo não estiver claro, pergunte. Não assuma que você entende o que a pessoa quer dizer.</p>

            <h3>8. Respeite Especificidades</h3>
            <p>Cada autista é único. Pergunte o que funciona melhor para essa pessoa em particular.</p>

            <a href="?page=home" class="btn btn-primary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderDocentes() {
    ob_start();
    ?>
    <section class="pagina-conteudo">
        <div class="container">
            <h1>Orientações para Docentes</h1>
            
            <h2>Estratégias em Sala de Aula</h2>
            
            <h3>1. Crie um Ambiente Estruturado</h3>
            <p>Alunos autistas geralmente se beneficiam de rotinas claras e previsíveis. Use horários visuais e avisos prévios sobre mudanças.</p>

            <h3>2. Minimize Distrações Sensoriais</h3>
            <p>Reduza barulhos, luzes piscantes e outros estímulos que possam ser perturbadores.</p>

            <h3>3. Use Múltiplos Formatos de Ensino</h3>
            <p>Combine instruções verbais com visuais, escritas e práticas. Diferentes alunos aprendem de formas diferentes.</p>

            <h3>4. Ofereça Quebras Regulares</h3>
            <p>Alunos autistas podem ficar sobrecarregados. Permita pausas para descompressão.</p>

            <h3>5. Comunique-se Claramente</h3>
            <p>Use linguagem direta e evite ambiguidades. Seja específico em instruções e expectativas.</p>

            <h3>6. Reconheça Interesses Especiais</h3>
            <p>Incorpore os interesses do aluno no currículo quando possível. Isso aumenta a motivação.</p>

            <h3>7. Trabalhe com Apoio Especializado</h3>
            <p>Colabore com psicólogos, fonoaudiólogos e terapeutas ocupacionais para criar planos individualizados.</p>

            <h3>8. Promova Inclusão Social</h3>
            <p>Facilite interações positivas com colegas. Ensine aos outros alunos sobre neurodiversidade.</p>

            <a href="?page=home" class="btn btn-primary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderCuidadores() {
    ob_start();
    ?>
    <section class="pagina-conteudo">
        <div class="container">
            <h1>Orientações para Cuidadores</h1>
            
            <h2>Dicas para Famílias e Cuidadores</h2>
            
            <h3>1. Aprenda Sobre Autismo</h3>
            <p>Quanto mais você entender sobre autismo, melhor poderá apoiar. Leia, assista a vídeos e converse com profissionais.</p>

            <h3>2. Respeite a Individualidade</h3>
            <p>Cada autista é único. O que funciona para um pode não funcionar para outro. Observe e adapte.</p>

            <h3>3. Crie Rotinas Previsíveis</h3>
            <p>Rotinas ajudam a reduzir ansiedade. Use horários visuais e avisos prévios sobre mudanças.</p>

            <h3>4. Reconheça Sinais de Sobrecarga</h3>
            <p>Aprenda a identificar quando a pessoa está ficando sobrecarregada e ofereça espaço para descompressão.</p>

            <h3>5. Apoie Interesses Especiais</h3>
            <p>Em vez de desencorajar, use os interesses como ferramenta de aprendizado e conexão.</p>

            <h3>6. Cuide de Si Mesmo</h3>
            <p>Cuidar de uma pessoa autista pode ser desafiador. Procure apoio, faça pausas e cuide de sua própria saúde mental.</p>

            <h3>7. Busque Apoio Profissional</h3>
            <p>Terapia ocupacional, fonoaudiologia e psicologia podem fazer uma grande diferença.</p>

            <h3>8. Construa uma Rede de Apoio</h3>
            <p>Conecte-se com outras famílias, grupos de apoio e comunidades autistas para compartilhar experiências.</p>

            <a href="?page=home" class="btn btn-primary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderLogin() {
    ob_start();
    ?>
    <section class="pagina-auth">
        <div class="container">
            <div class="auth-box">
                <h1>Login</h1>
                
                <?php if (isset($_SESSION['erro'])): ?>
                    <div class="alert alert-error">
                        <?php echo $_SESSION['erro']; unset($_SESSION['erro']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="form">
                    <input type="hidden" name="acao" value="login">
                    
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required>
                    </div>

                    <div class="form-group">
                        <label for="senha">Senha</label>
                        <input type="password" id="senha" name="senha" required>
                    </div>

                    <button type="submit" class="btn btn-primary">Entrar</button>
                </form>

                <p>Não tem conta? <a href="?page=cadastro">Cadastre-se aqui</a></p>
            </div>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderCadastro() {
    ob_start();
    ?>
    <section class="pagina-auth">
        <div class="container">
            <div class="auth-box">
                <h1>Cadastro</h1>
                
                <?php if (isset($_SESSION['erro'])): ?>
                    <div class="alert alert-error">
                        <?php echo $_SESSION['erro']; unset($_SESSION['erro']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="form">
                    <input type="hidden" name="acao" value="cadastro">
                    
                    <div class="form-group">
                        <label for="nome">Nome Completo</label>
                        <input type="text" id="nome" name="nome" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required>
                    </div>

                    <div class="form-group">
                        <label for="telefone">Telefone</label>
                        <input type="tel" id="telefone" name="telefone">
                    </div>

                    <div class="form-group">
                        <label for="tipo_usuario">Você é:</label>
                        <select id="tipo_usuario" name="tipo_usuario" required>
                            <option value="visitante">Visitante</option>
                            <option value="docente">Docente</option>
                            <option value="cuidador">Cuidador</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="senha">Senha</label>
                        <input type="password" id="senha" name="senha" required>
                    </div>

                    <div class="form-group">
                        <label for="confirmar_senha">Confirmar Senha</label>
                        <input type="password" id="confirmar_senha" name="confirmar_senha" required>
                    </div>

                    <button type="submit" class="btn btn-primary">Cadastrar</button>
                </form>

                <p>Já tem conta? <a href="?page=login">Faça login aqui</a></p>
            </div>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function renderPerfil($usuario, $contato) {
    ob_start();
    ?>
    <section class="pagina-perfil">
        <div class="container">
            <h1>Meu Perfil</h1>
            
            <div class="perfil-info">
                <h2>Informações Pessoais</h2>
                <p><strong>Nome:</strong> <?php echo htmlspecialchars($usuario['nome']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($usuario['email']); ?></p>
                <p><strong>Tipo:</strong> <?php echo ucfirst($usuario['tipo']); ?></p>
            </div>

            <div class="meus-contatos">
                <h2>Minhas Mensagens</h2>
                <?php
                $contatos = $contato->listarDoUsuario($usuario['id']);
                if (!empty($contatos)):
                    foreach ($contatos as $c):
                ?>
                    <div class="contato-item">
                        <h3><?php echo htmlspecialchars($c['categoria_interesse']); ?></h3>
                        <p><?php echo htmlspecialchars(substr($c['mensagem'], 0, 100)); ?>...</p>
                        <p><small>Status: <strong><?php echo ucfirst($c['status']); ?></strong></small></p>
                        <p><small>Data: <?php echo date('d/m/Y H:i', strtotime($c['data_criacao'])); ?></small></p>
                    </div>
                <?php
                    endforeach;
                else:
                    echo '<p>Você ainda não enviou nenhuma mensagem.</p>';
                endif;
                ?>
            </div>

            <form method="POST" class="form">
                <input type="hidden" name="acao" value="logout">
                <button type="submit" class="btn btn-danger">Sair</button>
            </form>

            <a href="?page=home" class="btn btn-secondary">Voltar ao Início</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

// ============================================================================
// HTML PRINCIPAL
// ============================================================================

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Portal de Informações sobre Autismo - Dicas, orientações e recursos para famílias, educadores e cuidadores">
    <title>Portal Autismo - Informações sobre TEA</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #4A90E2;
            --accent: #FFC107;
            --secondary: #4CAF50;
            --tertiary: #9B59B6;
            --background: #FFFFFF;
            --foreground: #1F2937;
            --muted: #F3F4F6;
            --border: #E5E7EB;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--background);
            color: var(--foreground);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header */
        header {
            background-color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        header .container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 20px;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            text-decoration: none;
        }

        nav {
            display: flex;
            gap: 20px;
            align-items: center;
            flex-wrap: wrap;
        }

        nav a {
            color: var(--foreground);
            text-decoration: none;
            transition: color 0.3s;
        }

        nav a:hover {
            color: var(--primary);
        }

        /* Botões */
        .btn {
            display: inline-block;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 14px;
        }

        .btn-primary {
            background-color: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background-color: #3a7bc8;
        }

        .btn-secondary {
            background-color: var(--secondary);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #3d8b40;
        }

        .btn-small {
            padding: 8px 16px;
            font-size: 12px;
        }

        .btn-light {
            background-color: white;
            color: var(--primary);
            border: 2px solid var(--primary);
        }

        .btn-danger {
            background-color: #dc3545;
            color: white;
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(135deg, var(--primary)/10 0%, var(--accent)/10 100%);
            padding: 60px 20px;
            text-align: center;
        }

        .hero-content h1 {
            font-size: 48px;
            margin-bottom: 20px;
            color: var(--primary);
        }

        .hero-content p {
            font-size: 18px;
            margin-bottom: 30px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }

        /* Seções */
        section {
            padding: 60px 20px;
        }

        section h2 {
            font-size: 36px;
            margin-bottom: 30px;
            text-align: center;
            color: var(--primary);
        }

        section h3 {
            font-size: 24px;
            margin-top: 20px;
            margin-bottom: 15px;
            color: var(--secondary);
        }

        section ul {
            margin-left: 20px;
            margin-bottom: 20px;
        }

        section li {
            margin-bottom: 10px;
        }

        /* Cards Grid */
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .card {
            background: white;
            border: 2px solid var(--border);
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s;
        }

        .card:hover {
            box-shadow: 0 4px 12px rgba(74, 144, 226, 0.2);
            border-color: var(--primary);
        }

        .card h3 {
            margin-top: 0;
            color: var(--primary);
        }

        /* Símbolos */
        .simbolos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .simbolo {
            text-align: center;
            padding: 20px;
            background: var(--muted);
            border-radius: 10px;
        }

        .emoji {
            font-size: 48px;
            display: block;
            margin-bottom: 10px;
        }

        /* Formulário */
        .form {
            max-width: 600px;
            margin: 30px auto;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--foreground);
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 5px;
            font-family: inherit;
            font-size: 14px;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.1);
        }

        /* CTA Section */
        .cta {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            text-align: center;
        }

        .cta h2,
        .cta p {
            color: white;
        }

        /* Footer */
        footer {
            background-color: #1f2937;
            color: white;
            padding: 40px 20px;
            margin-top: 60px;
        }

        footer .container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
        }

        footer h3 {
            color: var(--primary);
            margin-bottom: 15px;
        }

        footer p {
            font-size: 14px;
            line-height: 1.8;
        }

        /* Alertas */
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Auth Pages */
        .pagina-auth {
            min-height: 60vh;
            display: flex;
            align-items: center;
        }

        .auth-box {
            background: white;
            border: 2px solid var(--border);
            border-radius: 10px;
            padding: 40px;
            max-width: 400px;
            margin: 0 auto;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .auth-box h1 {
            color: var(--primary);
            margin-bottom: 30px;
            text-align: center;
        }

        .auth-box p {
            text-align: center;
            margin-top: 20px;
        }

        .auth-box a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        /* Página de Conteúdo */
        .pagina-conteudo {
            max-width: 800px;
            margin: 0 auto;
        }

        .pagina-conteudo h1 {
            color: var(--primary);
            margin-bottom: 30px;
            font-size: 36px;
        }

        .pagina-conteudo h2 {
            color: var(--secondary);
            margin-top: 30px;
            margin-bottom: 15px;
            font-size: 24px;
        }

        .pagina-conteudo p {
            margin-bottom: 15px;
            text-align: justify;
        }

        /* Responsivo */
        @media (max-width: 768px) {
            .hero-content h1 {
                font-size: 32px;
            }

            nav {
                gap: 10px;
            }

            .cards-grid,
            .simbolos-grid {
                grid-template-columns: 1fr;
            }

            section {
                padding: 40px 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container">
            <a href="?page=home" class="logo">
                <span>🧩</span>
                <span>Portal Autismo</span>
            </a>
            <nav>
                <a href="?page=sobre">O que é Autismo</a>
                <a href="?page=identificar">Como Identificar</a>
                <a href="?page=comunicacao">Comunicação</a>
                <a href="?page=docentes">Para Docentes</a>
                <a href="?page=cuidadores">Para Cuidadores</a>
                <?php if ($auth->isAuthenticated()): ?>
                    <a href="?page=perfil"><?php echo htmlspecialchars($_SESSION['user_nome']); ?></a>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="acao" value="logout">
                        <button type="submit" class="btn btn-secondary" style="padding: 8px 16px;">Sair</button>
                    </form>
                <?php else: ?>
                    <a href="?page=login" class="btn btn-secondary">Login</a>
                    <a href="?page=cadastro" class="btn btn-primary">Cadastro</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <!-- Mensagens -->
    <?php if (isset($_SESSION['mensagem'])): ?>
        <div class="alert" style="background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb;">
            <?php echo $_SESSION['mensagem']; unset($_SESSION['mensagem']); ?>
        </div>
    <?php endif; ?>

    <!-- Conteúdo Principal -->
    <main>
        <?php echo renderizarPagina($pagina, $auth, $contato); ?>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div>
                <h3>Portal Autismo</h3>
                <p>Informações e orientações sobre o Transtorno do Espectro Autista (TEA) para famílias, educadores e cuidadores.</p>
            </div>
            <div>
                <h3>Símbolos do Autismo</h3>
                <p>🧩 Quebra-cabeça | ♾️ Infinito | 🌻 Girassol | 💙 Azul</p>
            </div>
            <div>
                <h3>Cores do Autismo</h3>
                <p>Azul | Amarelo | Verde | Roxo</p>
            </div>
        </div>
        <div class="container" style="margin-top: 30px; border-top: 1px solid #444; padding-top: 20px; text-align: center;">
            <p>Feito com ❤️ para a comunidade autista | © 2025 Portal Autismo</p>
        </div>
    </footer>
</body>
</html>

<?php
$database->close();
?>
