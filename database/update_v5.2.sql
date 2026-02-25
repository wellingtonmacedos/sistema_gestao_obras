-- Atualização para v5.2 (ERP Stock Control)

-- 1. Tabela de Itens de Estoque
CREATE TABLE IF NOT EXISTS stock_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(255) NOT NULL,
    unidade VARCHAR(20),
    custo_medio DECIMAL(15,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Tabela de Movimentações de Estoque
CREATE TABLE IF NOT EXISTS stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    item_id INT NOT NULL,
    quantidade DECIMAL(10,2) NOT NULL,
    tipo ENUM('ENTRADA','SAIDA') NOT NULL,
    origem VARCHAR(100),
    valor_unitario DECIMAL(15,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE CASCADE
);
