-- Atualização para v4.5 (ERP Fornecedores)

-- 1. Tabela de Fornecedores
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('PJ','PF') NOT NULL DEFAULT 'PJ',
    razao_social VARCHAR(255) NOT NULL,
    nome_fantasia VARCHAR(255),
    cnpj_cpf VARCHAR(20) NOT NULL,
    inscricao_estadual VARCHAR(50),
    telefone VARCHAR(30),
    email VARCHAR(150),
    endereco TEXT,
    cidade VARCHAR(100),
    estado VARCHAR(2),
    status ENUM('ATIVO','INATIVO','BLOQUEADO') DEFAULT 'ATIVO',
    limite_credito DECIMAL(15,2) DEFAULT 0.00,
    observacoes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_cnpj_cpf (cnpj_cpf)
);

-- 2. Categorias de Fornecedor
CREATE TABLE IF NOT EXISTS supplier_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE
);

-- Inserir categorias padrão
INSERT IGNORE INTO supplier_categories (nome) VALUES 
('Materiais de Construção'), 
('Serviços de Mão de Obra'), 
('Locação de Equipamentos'), 
('Projetos e Consultoria'), 
('Transporte e Logística'), 
('Outros');

-- 3. Relação Fornecedor-Categoria
CREATE TABLE IF NOT EXISTS supplier_category_link (
    supplier_id INT,
    category_id INT,
    PRIMARY KEY (supplier_id, category_id),
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES supplier_categories(id) ON DELETE CASCADE
);

-- 4. Avaliações de Fornecedor
CREATE TABLE IF NOT EXISTS supplier_evaluations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    order_id INT,
    nota INT CHECK (nota BETWEEN 1 AND 5),
    prazo INT CHECK (prazo BETWEEN 1 AND 5),
    qualidade INT CHECK (qualidade BETWEEN 1 AND 5),
    observacao TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
    -- FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL -- Adicionado após alteração
);

-- 5. Alteração na Tabela de Ordens de Compra (purchase_orders)
-- Adicionar coluna supplier_id
SET @dbname = DATABASE();
SET @tablename = "purchase_orders";
SET @columnname = "supplier_id";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  "ALTER TABLE purchase_orders ADD COLUMN supplier_id INT, ADD FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL;"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Adicionar link de order_id na avaliação (se não existir)
SET @tablename = "supplier_evaluations";
SET @columnname = "order_id";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  "ALTER TABLE supplier_evaluations ADD FOREIGN KEY (order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL;"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;
