-- Atualização para v2.5 (Gestão Estratégica de Obras)

-- 1. Melhoria na tabela projects
ALTER TABLE projects ADD COLUMN project_code VARCHAR(20) AFTER id;
ALTER TABLE projects ADD COLUMN cost_center VARCHAR(100) AFTER project_code;
ALTER TABLE projects ADD COLUMN manager_name VARCHAR(150) AFTER cost_center;
ALTER TABLE projects ADD COLUMN completion_percentage INT DEFAULT 0 AFTER status;
ALTER TABLE projects ADD COLUMN expected_end_date DATE AFTER end_date;
ALTER TABLE projects ADD COLUMN expected_profit_margin DECIMAL(10, 2) AFTER budget;

-- 2. Tabela project_transactions (Substitui/Evolui financials)
CREATE TABLE IF NOT EXISTS project_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    category VARCHAR(100),
    description VARCHAR(255),
    amount DECIMAL(15, 2) NOT NULL,
    transaction_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
);

-- Migrar dados de financials para project_transactions (se houver)
INSERT INTO project_transactions (project_id, type, description, amount, transaction_date, created_at)
SELECT project_id, type, description, amount, date, created_at FROM financials;

-- 3. Tabela project_logs
CREATE TABLE IF NOT EXISTS project_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    user_id INT,
    action VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
