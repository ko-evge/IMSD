-- =============================================================================
-- Populate syspl from reference_config JSON configuration
-- =============================================================================

-- First, create syspl table if it doesn't exist
CREATE TABLE IF NOT EXISTS syspl (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(50) NOT NULL COMMENT 'Код справочника',
  field_code VARCHAR(50) NOT NULL COMMENT 'Код поля',
  field_name VARCHAR(255) NOT NULL COMMENT 'Имя поля',
  field_type VARCHAR(30) NOT NULL COMMENT 'Тип: text, number, date, reference, bool',
  field_format VARCHAR(100) COMMENT 'Формат/маска (для валидации)',
  ref_link VARCHAR(50) COMMENT 'Ссылка на другой справочник',
  required TINYINT(1) DEFAULT 0 COMMENT 'Обязательное заполнение',
  description TEXT COMMENT 'Помощь для пользователя',
  sort_order INT DEFAULT 0 COMMENT 'Порядок отображения',
  deleted TINYINT(1) DEFAULT 0 COMMENT 'Признак удаления',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_field(ref_code, field_code),
  KEY idx_ref_code (ref_code),
  KEY idx_sort_order (ref_code, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Note: The following requires manual SQL execution or PHP script
-- because MySQL doesn't have good JSON_EXTRACT support in CREATE TABLE AS
-- See populate_syspl.php for the PHP script that handles this

-- The syspl table is ready to be populated via PHP script
-- Run: php /home/evge/Desktop/ims2/populate_syspl.php
