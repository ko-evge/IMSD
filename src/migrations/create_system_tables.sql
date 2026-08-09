-- =============================================================================
-- System Tables for Configurable References (Справочники)
-- =============================================================================

-- sysfl: System References (справочники)
CREATE TABLE IF NOT EXISTS sysfl (
  code VARCHAR(50) PRIMARY KEY COMMENT 'Код справочника (например: Clients, Suppliers)',
  name VARCHAR(255) NOT NULL COMMENT 'Имя справочника',
  description TEXT COMMENT 'Описание справочника',
  deleted TINYINT(1) DEFAULT 0 COMMENT 'Признак удаления',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- syspl: System Reference Fields (поля справочников)
CREATE TABLE IF NOT EXISTS syspl (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(50) NOT NULL COMMENT 'Код справочника (FK→sysfl.code)',
  field_code VARCHAR(50) NOT NULL COMMENT 'Код поля',
  field_name VARCHAR(255) NOT NULL COMMENT 'Имя поля',
  field_type VARCHAR(30) NOT NULL COMMENT 'Тип: text, number, date, reference, bool',
  field_format VARCHAR(100) COMMENT 'Формат/маска (для валидации)',
  ref_link VARCHAR(50) COMMENT 'Ссылка на другой справочник (для type=reference)',
  required TINYINT(1) DEFAULT 0 COMMENT 'Обязательное заполнение',
  description TEXT COMMENT 'Помощь для пользователя',
  sort_order INT DEFAULT 0 COMMENT 'Порядок отображения в таблице',
  deleted TINYINT(1) DEFAULT 0 COMMENT 'Признак удаления',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_field(ref_code, field_code),
  FOREIGN KEY (ref_code) REFERENCES sysfl(code) ON DELETE CASCADE,
  INDEX idx_ref_code (ref_code),
  INDEX idx_sort_order (ref_code, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- Sample Data: Example Clients Reference
-- =============================================================================

INSERT IGNORE INTO sysfl (code, name, description, deleted) VALUES
('Clients', 'Clients', 'List of clients/customers', 0);

INSERT IGNORE INTO syspl (ref_code, field_code, field_name, field_type, field_format, required, description, sort_order, deleted) VALUES
('Clients', 'code', 'Client Code', 'text', NULL, 1, 'Unique client identifier', 10, 0),
('Clients', 'name', 'Client Name', 'text', NULL, 1, 'Full name of client', 20, 0),
('Clients', 'phone', 'Phone', 'text', NULL, 0, 'Contact phone number', 30, 0),
('Clients', 'email', 'Email', 'text', NULL, 0, 'Email address', 40, 0),
('Clients', 'address', 'Address', 'text', NULL, 0, 'Street address', 50, 0),
('Clients', 'city', 'City', 'text', NULL, 0, 'City name', 60, 0),
('Clients', 'active', 'Active', 'bool', NULL, 0, 'Is client active', 70, 0);
