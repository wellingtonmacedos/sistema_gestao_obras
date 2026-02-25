-- Atualização para v3.0 (ERP Estratégico)

-- 1. Atualizar project_transactions para suportar DRE
ALTER TABLE project_transactions ADD COLUMN classificacao VARCHAR(20) NOT NULL DEFAULT 'CUSTO_DIRETO';

-- 2. Criar tabela de Fluxo de Caixa (Previsão e Realizado)
CREATE TABLE IF NOT EXISTS cashflow_forecast (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT,
    type ENUM('income', 'expense') NOT NULL, -- income = ENTRADA, expense = SAIDA
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(15, 2) NOT NULL,
    due_date DATE NOT NULL, -- data_prevista
    status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending', -- pending = PREVISTO, paid = REALIZADO
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
);
