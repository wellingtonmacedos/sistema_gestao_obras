
-- Atualização para v2.0 PRO

-- Tabela de Configurações (White-label)
CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT 'Minha Construtora',
    company_cnpj VARCHAR(20),
    company_address TEXT,
    company_phone VARCHAR(20),
    company_logo VARCHAR(255),
    primary_color VARCHAR(7) DEFAULT '#0d6efd',
    secondary_color VARCHAR(7) DEFAULT '#6c757d',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Inicializar configurações padrão
INSERT INTO settings (company_name, primary_color, secondary_color) 
SELECT 'Minha Construtora', '#0d6efd', '#6c757d' 
WHERE NOT EXISTS (SELECT * FROM settings);

-- Tabela de Licença
CREATE TABLE IF NOT EXISTS license (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(255) NOT NULL,
    domain VARCHAR(255) NOT NULL,
    expires_at DATE,
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabela de Tentativas de Login
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    attempts INT DEFAULT 1,
    last_attempt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip_address)
);

-- Adicionar campo de assinatura/cargo se não existir (já existe role, mas vamos garantir flexibilidade)
-- ALTER TABLE team_members ADD COLUMN signature_path VARCHAR(255); 
