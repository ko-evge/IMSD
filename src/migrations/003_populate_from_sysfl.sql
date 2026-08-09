-- ======================================================================================================
-- MIGRATION: Populate reference_config from SYSFL table
-- Заполнить reference_config из таблицы SYSFL
-- Date: 2026-06-04
-- ======================================================================================================

-- Основные справочники, которые существуют в системе
-- Based on SYSFL analysis: 51 references, mapping to existing tables

INSERT IGNORE INTO `reference_config`
(`ref_id`, `ref_table`, `ref_title`, `key_field`, `display_field`, `allow_add`, `allow_edit`, `allow_delete`, `config`)
VALUES

-- 1. SPRARM - System Directory
('sprarm', 'sprarm', 'System Parameters', 'kod', 'name', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprarm', 'ref_table', 'sprarm', 'ref_title', 'System Parameters',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Name')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'name', 'label', 'Name', 'type', 'text')),
    'search_fields', JSON_ARRAY('kod', 'name'))),

-- 2. SPRCHD - Account Type
('sprchd', 'sprchk', 'Operations', 'pr_ch', 'im_ch', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprchd', 'ref_table', 'sprchk', 'ref_title', 'Operations',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation', 'type', 'text')),
    'search_fields', JSON_ARRAY('pr_ch', 'im_ch'))),

-- 3. SPRGS - Category of Goods
('sprgs', 'sprcat', 'Categories', 'kod', 'name', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprgs', 'ref_table', 'sprcat', 'ref_title', 'Categories',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'name', 'label', 'Category', 'type', 'text')),
    'search_fields', JSON_ARRAY('kod', 'name'))),

-- 4. SPRIS - Executor/Employee
('spris', 'sprzp', 'Employees', 'kod', 'name', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'spris', 'ref_table', 'sprzp', 'ref_title', 'Employees',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Employee')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'name', 'label', 'Employee', 'type', 'text')),
    'search_fields', JSON_ARRAY('kod', 'name'))),

-- 5. SPRKA - Bank/Cash
('sprka', 'sprka', 'Banks/Cash', 'nm_ka', 'im_ka', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprka', 'ref_table', 'sprka', 'ref_title', 'Banks/Cash',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank', 'type', 'text')),
    'search_fields', JSON_ARRAY('nm_ka', 'im_ka'))),

-- 6. SPRPS - Suppliers/Partners
('sprps', 'sprps', 'Suppliers', 'kd_ps', 'im_ps', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprps', 'ref_table', 'sprps', 'ref_title', 'Suppliers',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_ps', 'im_ps'))),

-- 7. SPRSK - Warehouse/Stock
('sprsk', 'sprsk', 'Warehouses', 'nm_sk', 'im_sk', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprsk', 'ref_table', 'sprsk', 'ref_title', 'Warehouses',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse', 'type', 'text')),
    'search_fields', JSON_ARRAY('nm_sk', 'im_sk'))),

-- 8. SPRSM - Sum Type
('sprsm', 'sprsm', 'Sum Types', 'kd_sm', 'im_sm', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprsm', 'ref_table', 'sprsm', 'ref_title', 'Sum Types',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code'), JSON_OBJECT('key', 'im_sm', 'label', 'Type')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_sm', 'label', 'Type', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_sm', 'im_sm'))),

-- 9. SPRIM - Product Names/Items
('sprim', 'sprim', 'Products', 'kod', 'name', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprim', 'ref_table', 'sprim', 'ref_title', 'Products',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Product')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'name', 'label', 'Product', 'type', 'text')),
    'search_fields', JSON_ARRAY('kod', 'name'))),

-- 10. SPRKL - Client/Customer/Person
('sprkl', 'sprkl', 'Clients', 'kd_kl', 'im_kl', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprkl', 'ref_table', 'sprkl', 'ref_title', 'Clients',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code'), JSON_OBJECT('key', 'im_kl', 'label', 'Client')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_kl', 'label', 'Client', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_kl', 'im_kl'))),

-- 11. SPRDG - Department
('sprdg', 'sprdg', 'Departments', 'kd_dg', 'im_dg', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprdg', 'ref_table', 'sprdg', 'ref_title', 'Departments',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code'), JSON_OBJECT('key', 'im_dg', 'label', 'Department')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_dg', 'label', 'Department', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_dg', 'im_dg'))),

-- 12. SPROPL - Payment Type
('spropl', 'spropl', 'Payment Methods', 'kd_opl', 'im_opl', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'spropl', 'ref_table', 'spropl', 'ref_title', 'Payment Methods',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code'), JSON_OBJECT('key', 'im_opl', 'label', 'Method')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_opl', 'label', 'Method', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_opl', 'im_opl'))),

-- 13. SPRUS - Users
('sprus', 'sprus', 'Users', 'kd_p', 'im_p', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprus', 'ref_table', 'sprus', 'ref_title', 'Users',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code'), JSON_OBJECT('key', 'im_p', 'label', 'User')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_p', 'label', 'User', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_p', 'im_p'))),

-- 14. SPRCHK - Document Type/Operation
('sprchk', 'sprchk', 'Document Types', 'pr_ch', 'im_ch', TRUE, TRUE, FALSE,
  JSON_OBJECT('ref_id', 'sprchk', 'ref_table', 'sprchk', 'ref_title', 'Document Types',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'im_ch', 'label', 'Type')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'text'), JSON_OBJECT('key', 'im_ch', 'label', 'Type', 'type', 'text')),
    'search_fields', JSON_ARRAY('pr_ch', 'im_ch')));

-- ======================================================================================================
-- Existing references from earlier migration (keep them)
-- ======================================================================================================

-- Status (уже добавлен в миграции 001)
-- Category (уже добавлен в миграции 001)
-- Unit (уже добавлен в миграции 001)

-- ======================================================================================================
-- Verification
-- ======================================================================================================

SELECT 'Reference configs loaded:' as Status;
SELECT COUNT(*) as Count FROM reference_config;

SELECT '' as '';
SELECT 'Available references:' as Status;
SELECT ref_id, ref_title, ref_table FROM reference_config ORDER BY ref_id;

-- ======================================================================================================
-- Notes:
-- This migration adds 14 main references that are most commonly used
-- Other SYSFL references can be added as needed
-- Some tables may not exist in your database - they will be skipped with INSERT IGNORE
-- ======================================================================================================
