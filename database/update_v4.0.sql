-- Atualização para v4.0 (ERP Compras)

-- 1. Tabela de Solicitações de Compra
CREATE TABLE IF NOT EXISTS purchase_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    solicitante VARCHAR(150),
    descricao TEXT NOT NULL,
    valor_estimado DECIMAL(15,2),
    prioridade ENUM('BAIXA','MEDIA','ALTA','URGENTE') DEFAULT 'MEDIA',
    status ENUM('PENDENTE','APROVADA','REJEITADA','GERADA_OC') DEFAULT 'PENDENTE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

-- 2. Itens da Solicitação
CREATE TABLE IF NOT EXISTS purchase_request_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    descricao VARCHAR(255),
    quantidade DECIMAL(10,2),
    valor_unitario DECIMAL(15,2),
    total DECIMAL(15,2),
    FOREIGN KEY (request_id) REFERENCES purchase_requests(id) ON DELETE CASCADE
);

-- 3. Tabela de Ordens de Compra (OC)
CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT,
    project_id INT NOT NULL,
    fornecedor VARCHAR(255),
    valor_total DECIMAL(15,2),
    data_emissao DATE,
    status ENUM('ABERTA','PARCIAL','CONCLUIDA','CANCELADA') DEFAULT 'ABERTA',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (request_id) REFERENCES purchase_requests(id) ON DELETE SET NULL
);

-- 4. Itens da Ordem de Compra
CREATE TABLE IF NOT EXISTS purchase_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    descricao VARCHAR(255),
    quantidade DECIMAL(10,2),
    valor_unitario DECIMAL(15,2),
    total DECIMAL(15,2),
    FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
);

-- 5. Recebimento de Compras
CREATE TABLE IF NOT EXISTS purchase_receipts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    valor_recebido DECIMAL(15,2),
    data_recebimento DATE,
    status ENUM('PENDENTE','FINALIZADO') DEFAULT 'PENDENTE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
);
