-- Script de Correção da Tabela de Fornecedores (v4.5)
-- Execute este script no seu banco de dados (phpMyAdmin) para corrigir o erro 500 na página de fornecedores.

-- 1. Adicionar novas colunas na tabela suppliers
ALTER TABLE suppliers ADD COLUMN tipo ENUM('PJ','PF') NOT NULL DEFAULT 'PJ';
ALTER TABLE suppliers ADD COLUMN razao_social VARCHAR(255);
ALTER TABLE suppliers ADD COLUMN nome_fantasia VARCHAR(255);
ALTER TABLE suppliers ADD COLUMN cnpj_cpf VARCHAR(20);
ALTER TABLE suppliers ADD COLUMN inscricao_estadual VARCHAR(50);
ALTER TABLE suppliers ADD COLUMN telefone VARCHAR(30);
ALTER TABLE suppliers ADD COLUMN email VARCHAR(150);
ALTER TABLE suppliers ADD COLUMN endereco TEXT;
ALTER TABLE suppliers ADD COLUMN cidade VARCHAR(100);
ALTER TABLE suppliers ADD COLUMN estado VARCHAR(2);
ALTER TABLE suppliers ADD COLUMN status ENUM('ATIVO','INATIVO','BLOQUEADO') DEFAULT 'ATIVO';
ALTER TABLE suppliers ADD COLUMN limite_credito DECIMAL(15,2) DEFAULT 0.00;
ALTER TABLE suppliers ADD COLUMN observacoes TEXT;

-- 2. Migrar dados antigos (se houver) para as novas colunas
UPDATE suppliers SET 
    razao_social = name,
    nome_fantasia = name,
    cnpj_cpf = cnpj,
    observacoes = contact_info;

-- 3. Remover colunas antigas que não são mais usadas
ALTER TABLE suppliers DROP COLUMN name;
ALTER TABLE suppliers DROP COLUMN cnpj;
ALTER TABLE suppliers DROP COLUMN category;
ALTER TABLE suppliers DROP COLUMN rating;
ALTER TABLE suppliers DROP COLUMN contact_info;

-- 4. Garantir integridade (Unique CNPJ)
ALTER TABLE suppliers ADD UNIQUE KEY unique_cnpj_cpf (cnpj_cpf);

-- 5. Garantir que as tabelas auxiliares existam
CREATE TABLE IF NOT EXISTS supplier_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE
);

INSERT IGNORE INTO supplier_categories (nome) VALUES 
('Materiais de Construção'), 
('Serviços de Mão de Obra'), 
('Locação de Equipamentos'), 
('Projetos e Consultoria'), 
('Transporte e Logística'), 
('Outros');

CREATE TABLE IF NOT EXISTS supplier_category_link (
    supplier_id INT,
    category_id INT,
    PRIMARY KEY (supplier_id, category_id),
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES supplier_categories(id) ON DELETE CASCADE
);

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
);
