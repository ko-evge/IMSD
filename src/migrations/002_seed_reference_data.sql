-- ======================================================================================================
-- MIGRATION: Seed sample data for reference tables
-- Date: 2026-06-03
-- Purpose: Insert test data into prset, sprcat, sprun for Universal Reference System demo
-- ======================================================================================================

-- ======================================================================================================
-- PRSET Table: Status (Статус)
-- ======================================================================================================

-- Check if table exists and has data
-- If empty, insert sample statuses

INSERT IGNORE INTO `prset` (`kod`, `name`) VALUES
  ('1', 'Active'),
  ('2', 'Inactive'),
  ('3', 'Pending'),
  ('4', 'Archived'),
  ('5', 'On Hold');

-- ======================================================================================================
-- SPRCAT Table: Category (Категория)
-- ======================================================================================================

INSERT IGNORE INTO `sprcat` (`kod`, `name`) VALUES
  ('CAT001', 'Electronics'),
  ('CAT002', 'Clothing'),
  ('CAT003', 'Food & Beverages'),
  ('CAT004', 'Books'),
  ('CAT005', 'Home & Garden'),
  ('CAT006', 'Sports & Outdoors'),
  ('CAT007', 'Office Supplies');

-- ======================================================================================================
-- SPRUN Table: Unit (Единица измерения)
-- ======================================================================================================

INSERT IGNORE INTO `sprun` (`kod`, `name`) VALUES
  ('PCS', 'Piece'),
  ('KG', 'Kilogram'),
  ('LT', 'Liter'),
  ('M', 'Meter'),
  ('M2', 'Square Meter'),
  ('BOX', 'Box'),
  ('PACK', 'Pack'),
  ('DOZEN', 'Dozen'),
  ('TON', 'Ton'),
  ('HOUR', 'Hour');

-- ======================================================================================================
-- Verification
-- ======================================================================================================

-- Check reference_config
SELECT 'reference_config entries:' as 'Status';
SELECT ref_id, ref_title, ref_table FROM reference_config;

-- Check sample data
SELECT '' as '';
SELECT 'prset entries:' as 'Status';
SELECT kod, name FROM prset LIMIT 5;

SELECT '' as '';
SELECT 'sprcat entries:' as 'Status';
SELECT kod, name FROM sprcat LIMIT 5;

SELECT '' as '';
SELECT 'sprun entries:' as 'Status';
SELECT kod, name FROM sprun LIMIT 5;

-- ======================================================================================================
-- Notes:
-- These migrations use INSERT IGNORE to avoid errors if data already exists
-- In production, you may want to use:
-- - DELETE before INSERT to refresh data
-- - INSERT ... ON DUPLICATE KEY UPDATE to update existing records
-- ======================================================================================================
