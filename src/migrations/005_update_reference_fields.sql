-- ======================================================================================================
-- MIGRATION: Update reference configurations with actual database field mappings
-- Обновление конфигов справочников с реальными полями из БД
-- Date: 2026-06-04
-- Extracted from old FmSeek*.pas form analysis (Delphi system)
-- ======================================================================================================

-- Update configurations with list_columns and record_fields based on database schema

-- sprchk: Operations
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprchk',
    'ref_table', 'sprchk',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation', 'type', 'text'), JSON_OBJECT('key', 'im_ch2', 'label', 'Operation Alt', 'type', 'text'), JSON_OBJECT('key', 'text', 'label', 'Description', 'type', 'textarea')),
    'search_fields', JSON_ARRAY('pr_ch', 'im_ch')
  )
WHERE ref_id = 'sprchk';

-- sprdg: Departments
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprdg',
    'ref_table', 'sprdg',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code'), JSON_OBJECT('key', 'im_dg', 'label', 'Department')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_dg', 'label', 'Department', 'type', 'text'), JSON_OBJECT('key', 'im_dg2', 'label', 'Department Alt', 'type', 'text'), JSON_OBJECT('key', 'dt_dg', 'label', 'Date', 'type', 'date')),
    'search_fields', JSON_ARRAY('kd_dg', 'im_dg')
  )
WHERE ref_id = 'sprdg';

-- sprim: Products
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprim',
    'ref_table', 'sprim',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_im', 'label', 'Code'), JSON_OBJECT('key', 'im_tb', 'label', 'Product Name')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_im', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_tb', 'label', 'Product Name', 'type', 'text'), JSON_OBJECT('key', 'im_tb2', 'label', 'Product Name Alt', 'type', 'text'), JSON_OBJECT('key', 'kl_ed', 'label', 'Unit Qty', 'type', 'number'), JSON_OBJECT('key', 'kl_os', 'label', 'Remainder', 'type', 'number')),
    'search_fields', JSON_ARRAY('kd_im', 'im_tb')
  )
WHERE ref_id = 'sprim';

-- sprka: Banks/Cash
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprka',
    'ref_table', 'sprka',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank', 'type', 'text'), JSON_OBJECT('key', 'im_ka2', 'label', 'Bank Alt', 'type', 'text'), JSON_OBJECT('key', 'dt_os', 'label', 'Date', 'type', 'date')),
    'search_fields', JSON_ARRAY('nm_ka', 'im_ka')
  )
WHERE ref_id = 'sprka';

-- sprkl: Clients
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprkl',
    'ref_table', 'sprkl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code'), JSON_OBJECT('key', 'im_kl', 'label', 'Client')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_kl', 'label', 'Client', 'type', 'text'), JSON_OBJECT('key', 'im_kl2', 'label', 'Client Alt', 'type', 'text'), JSON_OBJECT('key', 'ad_kl', 'label', 'Address', 'type', 'text'), JSON_OBJECT('key', 'tl_kl', 'label', 'Phone', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_kl', 'im_kl')
  )
WHERE ref_id = 'sprkl';

-- spropl: Payment Methods
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'spropl',
    'ref_table', 'spropl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code'), JSON_OBJECT('key', 'im_opl', 'label', 'Method')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_opl', 'label', 'Method', 'type', 'text'), JSON_OBJECT('key', 'im_opl2', 'label', 'Method Alt', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_opl', 'im_opl')
  )
WHERE ref_id = 'spropl';

-- sprps: Suppliers
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprps',
    'ref_table', 'sprps',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier Name')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier Name', 'type', 'text'), JSON_OBJECT('key', 'im_ps2', 'label', 'Supplier Name Alt', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_ps', 'im_ps')
  )
WHERE ref_id = 'sprps';

-- sprsk: Warehouses
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprsk',
    'ref_table', 'sprsk',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse Name')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse', 'type', 'text'), JSON_OBJECT('key', 'im_sk2', 'label', 'Warehouse Alt', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_sk', 'im_sk')
  )
WHERE ref_id = 'sprsk';

-- sprsm: Sum Types
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprsm',
    'ref_table', 'sprsm',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code'), JSON_OBJECT('key', 'im_sm', 'label', 'Sum Type')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_sm', 'label', 'Sum Type', 'type', 'text'), JSON_OBJECT('key', 'im_sm2', 'label', 'Sum Type Alt', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_sm', 'im_sm')
  )
WHERE ref_id = 'sprsm';

-- sprus: Users
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprus',
    'ref_table', 'sprus',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code'), JSON_OBJECT('key', 'im_p', 'label', 'User')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_p', 'label', 'User', 'type', 'text'), JSON_OBJECT('key', 'pr_p', 'label', 'Password', 'type', 'text')),
    'search_fields', JSON_ARRAY('kd_p', 'im_p')
  )
WHERE ref_id = 'sprus';

-- sprzp: Employees
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprzp',
    'ref_table', 'sprzp',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'im_zp', 'label', 'Employee')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_zp', 'label', 'Employee', 'type', 'text'), JSON_OBJECT('key', 'im_zp2', 'label', 'Employee Alt', 'type', 'text')),
    'search_fields', JSON_ARRAY('nm_zp', 'im_zp')
  )
WHERE ref_id = 'sprzp';

-- ======================================================================================================
-- Verification: Check updated configurations
-- ======================================================================================================

SELECT 'Updated references:' as Status;
SELECT ref_id, ref_title, JSON_EXTRACT(config, '$.list_columns[0].key') as first_column
FROM reference_config
WHERE ref_id IN ('sprchk', 'sprdg', 'sprim', 'sprka', 'sprkl', 'spropl', 'sprps', 'sprsk', 'sprsm', 'sprus', 'sprzp')
ORDER BY ref_id;

-- ======================================================================================================
-- Summary:
-- Updated 11 reference configurations with field mappings from old FmSeek*.pas forms
-- Each reference now has list_columns (for grid display) and record_fields (for form editing)
-- Field types: text, number, date, textarea, checkbox
-- ======================================================================================================
