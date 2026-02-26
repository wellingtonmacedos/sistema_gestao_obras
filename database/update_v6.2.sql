-- Atualização para v6.2 (ERP Backup & Maintenance)

CREATE TABLE IF NOT EXISTS system_backups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    arquivo VARCHAR(255),
    data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT,
    tipo VARCHAR(50)
);
