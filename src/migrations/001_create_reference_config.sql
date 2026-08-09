-- ======================================================================================================
-- MIGRATION: Create reference_config table for Universal Reference System
-- Date: 2026-06-03
-- Purpose: Store configuration for all reference types (справочники)
-- ======================================================================================================

-- Create reference_config table
CREATE TABLE IF NOT EXISTS `reference_config` (
  `id` INT PRIMARY KEY AUTO_INCREMENT,

  -- Reference identification
  `ref_id` VARCHAR(50) UNIQUE NOT NULL COMMENT 'Unique reference ID (status, category, etc)',
  `ref_table` VARCHAR(100) NOT NULL COMMENT 'Database table name',
  `ref_title` VARCHAR(200) NOT NULL COMMENT 'Display title (Status, Category, etc)',

  -- Key fields
  `key_field` VARCHAR(50) NOT NULL DEFAULT 'kod' COMMENT 'Primary key field name',
  `display_field` VARCHAR(50) NOT NULL DEFAULT 'name' COMMENT 'Field to display in list',

  -- JSON configuration
  `config` LONGTEXT COMMENT 'Full config JSON: list_columns, record_fields, validation, etc',

  -- Permissions
  `allow_add` BOOLEAN DEFAULT TRUE COMMENT 'Can add new records',
  `allow_edit` BOOLEAN DEFAULT TRUE COMMENT 'Can edit records',
  `allow_delete` BOOLEAN DEFAULT FALSE COMMENT 'Can delete records',

  -- Optional features
  `has_notes` BOOLEAN DEFAULT FALSE COMMENT 'Has notes tab',
  `has_instructions` BOOLEAN DEFAULT FALSE COMMENT 'Has instructions tab',

  -- Metadata
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- Indexes
  INDEX `idx_ref_id` (`ref_id`),
  INDEX `idx_ref_table` (`ref_table`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Configuration for universal reference dialogs';

-- ======================================================================================================
-- Sample configurations for basic references
-- ======================================================================================================

-- Status reference (Простой - Simple)
INSERT INTO `reference_config`
(`ref_id`, `ref_table`, `ref_title`, `key_field`, `display_field`, `allow_add`, `allow_edit`, `allow_delete`, `config`)
VALUES (
  'status',
  'prset',
  'Status',
  'kod',
  'name',
  TRUE,
  TRUE,
  FALSE,
  JSON_OBJECT(
    'ref_id', 'status',
    'ref_table', 'prset',
    'ref_title', 'Status',
    'type', 'simple',
    'key_field', 'kod',
    'display_field', 'name',
    'list_columns', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'width', '100px'),
      JSON_OBJECT('key', 'name', 'label', 'Status', 'width', '200px')
    ),
    'record_fields', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text', 'required', TRUE),
      JSON_OBJECT('key', 'name', 'label', 'Status', 'type', 'text', 'required', TRUE)
    ),
    'search_fields', JSON_ARRAY('kod', 'name'),
    'allow_add', TRUE,
    'allow_edit', TRUE,
    'allow_delete', FALSE
  )
);

-- Category reference
INSERT INTO `reference_config`
(`ref_id`, `ref_table`, `ref_title`, `key_field`, `display_field`, `allow_add`, `allow_edit`, `allow_delete`, `config`)
VALUES (
  'category',
  'sprcat',
  'Category',
  'kod',
  'name',
  TRUE,
  TRUE,
  FALSE,
  JSON_OBJECT(
    'ref_id', 'category',
    'ref_table', 'sprcat',
    'ref_title', 'Category',
    'type', 'simple',
    'key_field', 'kod',
    'display_field', 'name',
    'list_columns', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'width', '100px'),
      JSON_OBJECT('key', 'name', 'label', 'Category', 'width', '250px')
    ),
    'record_fields', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text', 'required', TRUE),
      JSON_OBJECT('key', 'name', 'label', 'Category Name', 'type', 'text', 'required', TRUE)
    ),
    'search_fields', JSON_ARRAY('kod', 'name'),
    'allow_add', TRUE,
    'allow_edit', TRUE,
    'allow_delete', FALSE
  )
);

-- Unit reference
INSERT INTO `reference_config`
(`ref_id`, `ref_table`, `ref_title`, `key_field`, `display_field`, `allow_add`, `allow_edit`, `allow_delete`, `config`)
VALUES (
  'unit',
  'sprun',
  'Unit',
  'kod',
  'name',
  TRUE,
  TRUE,
  FALSE,
  JSON_OBJECT(
    'ref_id', 'unit',
    'ref_table', 'sprun',
    'ref_title', 'Unit of Measurement',
    'type', 'simple',
    'key_field', 'kod',
    'display_field', 'name',
    'list_columns', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'width', '100px'),
      JSON_OBJECT('key', 'name', 'label', 'Unit', 'width', '200px')
    ),
    'record_fields', JSON_ARRAY(
      JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text', 'required', TRUE),
      JSON_OBJECT('key', 'name', 'label', 'Unit Name', 'type', 'text', 'required', TRUE)
    ),
    'search_fields', JSON_ARRAY('kod', 'name'),
    'allow_add', TRUE,
    'allow_edit', TRUE,
    'allow_delete', FALSE
  )
);

-- ======================================================================================================
-- Table for reference images/files (optional - Phase 2)
-- ======================================================================================================

CREATE TABLE IF NOT EXISTS `reference_files` (
  `file_id` INT PRIMARY KEY AUTO_INCREMENT,

  -- Reference link
  `ref_id` VARCHAR(50) NOT NULL COMMENT 'Reference ID (products, partners, etc)',
  `record_key` VARCHAR(100) NOT NULL COMMENT 'Record key/kod',
  `field_key` VARCHAR(50) NOT NULL COMMENT 'Field name (image, document, etc)',

  -- File information
  `file_path` VARCHAR(255) NOT NULL COMMENT 'Path to file on server',
  `file_name` VARCHAR(100) COMMENT 'Original file name',
  `file_type` VARCHAR(50) COMMENT 'File extension (jpg, pdf, etc)',
  `file_size` INT COMMENT 'File size in bytes',

  -- Image metadata
  `image_width` INT COMMENT 'Image width in pixels',
  `image_height` INT COMMENT 'Image height in pixels',

  -- Multiple file support
  `file_order` INT DEFAULT 1 COMMENT 'Order in sequence',

  -- Metadata
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `uploaded_by` VARCHAR(50),

  -- Indexes
  INDEX `idx_ref` (`ref_id`, `record_key`),
  INDEX `idx_field` (`ref_id`, `record_key`, `field_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='File storage for reference records (images, documents)';

-- ======================================================================================================
-- Table for reference notes (optional - Phase 2)
-- ======================================================================================================

CREATE TABLE IF NOT EXISTS `reference_notes` (
  `note_id` INT PRIMARY KEY AUTO_INCREMENT,

  -- Reference link
  `ref_id` VARCHAR(50) NOT NULL,
  `record_key` VARCHAR(100) NOT NULL,

  -- Content
  `note_text` LONGTEXT,

  -- Metadata
  `created_by` VARCHAR(50),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- Indexes
  INDEX `idx_ref` (`ref_id`, `record_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Notes for reference records';
