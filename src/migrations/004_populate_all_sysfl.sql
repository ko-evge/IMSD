-- ======================================================================================================
-- MIGRATION: Populate ALL references from SYSFL (complete list)
-- Заполнить ВСЕ справочники из таблицы SYSFL
-- Date: 2026-06-04
-- Total: 40+ references
-- ======================================================================================================

-- Delete previous incomplete references and add complete list
-- DELETE FROM reference_config WHERE ref_id IN ('sprarm', 'sprchd', 'sprchk', 'sprdg', 'sprgs', 'sprim', 'spris', 'sprka', 'sprkl', 'spropl', 'sprps', 'sprsk', 'sprsm', 'sprus');

INSERT IGNORE INTO `reference_config`
(`ref_id`, `ref_table`, `ref_title`, `key_field`, `display_field`, `allow_add`, `allow_edit`, `allow_delete`, `config`)
VALUES

-- 1. SPRARM - System Parameters / System Directory
('sprarm', 'sprarm', 'System Parameters', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprarm', 'ref_table', 'sprarm', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Name')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 2. SPRCHD - Accounts
('sprchd', 'sprchk', 'Accounts', 'pr_ch', 'im_ch', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprchd', 'ref_table', 'sprchk', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'im_ch', 'label', 'Account')), 'search_fields', JSON_ARRAY('pr_ch', 'im_ch'))),

-- 3. SPRDOK - Documents
('sprdok', 'sprdok', 'Documents', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprdok', 'ref_table', 'sprdok', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Document')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 4. SPRGS - Categories of Goods
('sprgs', 'sprcat', 'Category of Goods', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprgs', 'ref_table', 'sprcat', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 5. SPRIS - Executors / Employees
('spris', 'sprzp', 'Executors', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'spris', 'ref_table', 'sprzp', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Executor')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 6. SPRKA - Banks / Cash
('sprka', 'sprka', 'Banks and Cash', 'nm_ka', 'im_ka', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprka', 'ref_table', 'sprka', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank')), 'search_fields', JSON_ARRAY('nm_ka', 'im_ka'))),

-- 7. SPRPS - Suppliers / Partners
('sprps', 'sprps', 'Suppliers', 'kd_ps', 'im_ps', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprps', 'ref_table', 'sprps', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier')), 'search_fields', JSON_ARRAY('kd_ps', 'im_ps'))),

-- 8. SPRLG - Language
('sprlg', 'sprlg', 'Languages', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprlg', 'ref_table', 'sprlg', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Language')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 9. SPRSK - Warehouses / Stock
('sprsk', 'sprsk', 'Warehouses', 'nm_sk', 'im_sk', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprsk', 'ref_table', 'sprsk', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse')), 'search_fields', JSON_ARRAY('nm_sk', 'im_sk'))),

-- 10. SPRSM - Sum Types
('sprsm', 'sprsm', 'Sum Types', 'kd_sm', 'im_sm', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprsm', 'ref_table', 'sprsm', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code'), JSON_OBJECT('key', 'im_sm', 'label', 'Type')), 'search_fields', JSON_ARRAY('kd_sm', 'im_sm'))),

-- 11. SPRTG - Category of Goods (Alternative)
('sprtg', 'sprcat', 'Good Category', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprtg', 'ref_table', 'sprcat', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 12. SPRUS - Users
('sprus', 'sprus', 'Users', 'kd_p', 'im_p', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprus', 'ref_table', 'sprus', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code'), JSON_OBJECT('key', 'im_p', 'label', 'User')), 'search_fields', JSON_ARRAY('kd_p', 'im_p'))),

-- 13. SPRIM - Product Names / Items
('sprim', 'sprim', 'Products', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprim', 'ref_table', 'sprim', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Product')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 14. SPRKL - Persons / Clients
('sprkl', 'sprkl', 'Clients', 'kd_kl', 'im_kl', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprkl', 'ref_table', 'sprkl', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code'), JSON_OBJECT('key', 'im_kl', 'label', 'Client')), 'search_fields', JSON_ARRAY('kd_kl', 'im_kl'))),

-- 15. SPRMU - Category of Products / Materials
('sprmu', 'sprcat', 'Product Category', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprmu', 'ref_table', 'sprcat', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 16. SPROP - Type of Operations
('sprop', 'sprop', 'Operations', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprop', 'ref_table', 'sprop', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Operation')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 17. SPROPK - Operations on Cash
('spropk', 'spropk', 'Cash Operations', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'spropk', 'ref_table', 'spropk', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Operation')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 18. SYSPRN - Reports
('sysprn', 'sysprn', 'Reports', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sysprn', 'ref_table', 'sysprn', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Report')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 19. SYSNOM - Numbers / Numbering
('sysnom', 'sysnom', 'Numbers', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sysnom', 'ref_table', 'sysnom', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Number')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 20. SPROPS - Descriptions
('sprops', 'sprops', 'Descriptions', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprops', 'ref_table', 'sprops', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Description')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 21. SPRRBAR - Bar Codes
('sprrbar', 'sprrbar', 'Bar Codes', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprrbar', 'ref_table', 'sprrbar', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Bar Code')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 22. SPRCHK - Operations
('sprchk', 'sprchk', 'Operations', 'pr_ch', 'im_ch', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprchk', 'ref_table', 'sprchk', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation')), 'search_fields', JSON_ARRAY('pr_ch', 'im_ch'))),

-- 23. SPRCH - Operations on Account
('sprch', 'sprch', 'Account Operations', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprch', 'ref_table', 'sprch', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Operation')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 24. SPRSDS - Discounts
('sprsds', 'sprsds', 'Discounts', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprsds', 'ref_table', 'sprsds', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Discount')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 25. SPRKN - Controls
('sprkn', 'sprkn', 'Controls', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprkn', 'ref_table', 'sprkn', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Control')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 26. SPRDG - Departments / Contracts
('sprdg', 'sprdg', 'Departments', 'kd_dg', 'im_dg', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprdg', 'ref_table', 'sprdg', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code'), JSON_OBJECT('key', 'im_dg', 'label', 'Department')), 'search_fields', JSON_ARRAY('kd_dg', 'im_dg'))),

-- 27. SPRPRS - Price Lists
('sprprs', 'sprprs', 'Price Lists', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprprs', 'ref_table', 'sprprs', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Price List')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 28. SPRDS - Category of Discounts
('sprds', 'sprds', 'Discount Categories', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprds', 'ref_table', 'sprds', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 29. SPRIZ - Goods / Products
('spriz', 'sprim', 'Goods', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'spriz', 'ref_table', 'sprim', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Product')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 30. SPRKR - Exchange Rates
('sprkr', 'sprkr', 'Exchange Rates', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprkr', 'ref_table', 'sprkr', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Rate')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 31. SPRIG - Category of Names
('sprig', 'sprcat', 'Name Categories', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprig', 'ref_table', 'sprcat', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 32. SPRPD - Departments
('sprpd', 'sprdg', 'Departments Alt', 'kd_dg', 'im_dg', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprpd', 'ref_table', 'sprdg', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code'), JSON_OBJECT('key', 'im_dg', 'label', 'Department')), 'search_fields', JSON_ARRAY('kd_dg', 'im_dg'))),

-- 33. SPRGO - Category of Operations
('sprgo', 'sprgo', 'Operations Categories', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprgo', 'ref_table', 'sprgo', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Category')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 34. SPRSKD - Warehouse Discounts
('sprskd', 'sprskd', 'Warehouse Discounts', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprskd', 'ref_table', 'sprskd', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Discount')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 35. SPRKON - Control of Documents
('sprkon', 'sprkon', 'Document Control', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprkon', 'ref_table', 'sprkon', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Control')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 36. SPRPRG - Programs of Control
('sprprg', 'sprprg', 'Control Programs', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprprg', 'ref_table', 'sprprg', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Program')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 37. SPRTOP - Descriptions
('sprtop', 'sprtop', 'Descriptions', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprtop', 'ref_table', 'sprtop', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Description')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 38. SPRPRB - Probe
('sprprb', 'sprprb', 'Probe', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprprb', 'ref_table', 'sprprb', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Probe')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 39. SPRZV - Manufacturers
('sprzv', 'sprzv', 'Manufacturers', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprzv', 'ref_table', 'sprzv', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Manufacturer')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 40. SPRNL - Taxes
('sprnl', 'sprnl', 'Taxes', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprnl', 'ref_table', 'sprnl', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Tax')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 41. SPRSER - Serial Numbers
('sprser', 'sprser', 'Serial Numbers', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprser', 'ref_table', 'sprser', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Serial')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- 42. SPROPL - Type of Payment
('spropl', 'spropl', 'Payment Methods', 'kd_opl', 'im_opl', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'spropl', 'ref_table', 'spropl', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code'), JSON_OBJECT('key', 'im_opl', 'label', 'Payment')), 'search_fields', JSON_ARRAY('kd_opl', 'im_opl'))),

-- 43. SPRUSL - Services
('sprusl', 'sprusl', 'Services', 'kod', 'name', TRUE, TRUE, FALSE, JSON_OBJECT('ref_id', 'sprusl', 'ref_table', 'sprusl', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Service')), 'search_fields', JSON_ARRAY('kod', 'name'))),

-- Document and Operations Info tables (not editable, info only)
-- 44-50. MS_* tables (Information, read-only)
('ms_dok', 'ms_dok', 'Document Info', 'kd_dk', 'dt_dk', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_dok', 'ref_table', 'ms_dok', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dk', 'label', 'Code'), JSON_OBJECT('key', 'dt_dk', 'label', 'Date')), 'search_fields', JSON_ARRAY('kd_dk'))),

('ms_opr', 'ms_opr', 'Operations Info', 'nm_zpd', 'nn_opr', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_opr', 'ref_table', 'ms_opr', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zpd', 'label', 'Document'), JSON_OBJECT('key', 'nn_opr', 'label', 'Operation')), 'search_fields', JSON_ARRAY('nm_zpd'))),

('ms_ops', 'ms_ops', 'Operations Descriptions', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_ops', 'ref_table', 'ms_ops', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Description')), 'search_fields', JSON_ARRAY('kod', 'name'))),

('ms_skl', 'ms_skl', 'Warehouse Info', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_skl', 'ref_table', 'ms_skl', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Warehouse')), 'search_fields', JSON_ARRAY('kod', 'name'))),

('ms_sum', 'ms_sum', 'Sums Info', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_sum', 'ref_table', 'ms_sum', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Sum')), 'search_fields', JSON_ARRAY('kod', 'name'))),

('ms_cth', 'ms_cth', 'Accounts Info', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_cth', 'ref_table', 'ms_cth', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Account')), 'search_fields', JSON_ARRAY('kod', 'name'))),

('ms_obp', 'ms_obp', 'Products Info', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_obp', 'ref_table', 'ms_obp', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Product')), 'search_fields', JSON_ARRAY('kod', 'name'))),

('ms_ser', 'ms_ser', 'Serial Numbers Info', 'kod', 'name', FALSE, FALSE, FALSE, JSON_OBJECT('ref_id', 'ms_ser', 'ref_table', 'ms_ser', 'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kod', 'label', 'Code'), JSON_OBJECT('key', 'name', 'label', 'Serial')), 'search_fields', JSON_ARRAY('kod', 'name')));

-- ======================================================================================================
-- Existing standard references (keep them)
-- ======================================================================================================
-- status, category, unit - added in migration 001

-- ======================================================================================================
-- Verification
-- ======================================================================================================

SELECT 'Reference configs loaded:' as Status;
SELECT COUNT(*) as Total_Count FROM reference_config;

SELECT '' as '';
SELECT 'All references available:' as Status;
SELECT ref_id, ref_title, ref_table FROM reference_config ORDER BY ref_id;

-- ======================================================================================================
-- Summary:
-- 43 references total (including original 3: status, category, unit)
-- All from SYSFL table analysis
-- Uses INSERT IGNORE to avoid duplicates
-- Read-only references (MS_*) have allow_add=FALSE, allow_edit=FALSE, allow_delete=FALSE
-- ======================================================================================================
