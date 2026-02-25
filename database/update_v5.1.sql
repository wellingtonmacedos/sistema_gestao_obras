-- Atualização para v5.1 (ERP Budget Control)

-- 1. Tabela de Orçamento
CREATE TABLE IF NOT EXISTS project_budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    categoria VARCHAR(100) NOT NULL,
    valor_previsto DECIMAL(15,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

-- 2. Adicionar coluna categoria em project_transactions
ALTER TABLE project_transactions ADD COLUMN categoria VARCHAR(100) NULL;

-- 3. Migrar dados existentes de 'category' para 'categoria'
UPDATE project_transactions SET categoria = category WHERE categoria IS NULL OR categoria = '';
