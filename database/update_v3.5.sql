-- Atualização para v3.5 (ERP Contratos e Medições)

-- 1. Tabela de Contratos Principais
CREATE TABLE IF NOT EXISTS contracts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    cliente_nome VARCHAR(255) NOT NULL,
    objeto TEXT,
    valor_total DECIMAL(15,2) NOT NULL,
    data_inicio DATE,
    data_fim DATE,
    status ENUM('ATIVO','CONCLUIDO','SUSPENSO','CANCELADO') DEFAULT 'ATIVO',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

-- 2. Tabela de Etapas do Contrato
CREATE TABLE IF NOT EXISTS contract_stages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contract_id INT NOT NULL,
    descricao VARCHAR(255) NOT NULL,
    percentual DECIMAL(5,2) NOT NULL,
    valor_previsto DECIMAL(15,2) NOT NULL,
    FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE
);

-- 3. Tabela de Medições Realizadas
CREATE TABLE IF NOT EXISTS contract_measurements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contract_id INT NOT NULL,
    stage_id INT,
    descricao TEXT,
    percentual_executado DECIMAL(5,2),
    valor_medido DECIMAL(15,2),
    data_medicao DATE,
    status ENUM('PENDENTE','APROVADA','REJEITADA') DEFAULT 'PENDENTE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE,
    FOREIGN KEY (stage_id) REFERENCES contract_stages(id) ON DELETE SET NULL
);
