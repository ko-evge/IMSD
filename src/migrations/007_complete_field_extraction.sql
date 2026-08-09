-- Complete field configurations with ALL fields
-- Date: 2026-06-04

-- ms_dok: 46 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'ms_dok',
    'ref_table', 'ms_dok',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'dt_dk', 'label', 'Dt Dk')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'dt_dk', 'label', 'Dt Dk', 'type', 'date'), JSON_OBJECT('key', 'kd_op', 'label', 'Kd Op', 'type', 'text'), JSON_OBJECT('key', 'kd_dk', 'label', 'Kd Dk', 'type', 'text'), JSON_OBJECT('key', 'st_dk', 'label', 'St Dk', 'type', 'text'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'ou_ps', 'label', 'Ou Ps', 'type', 'number'), JSON_OBJECT('key', 'nm_sk', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'ou_sk', 'label', 'Ou Sk', 'type', 'number'), JSON_OBJECT('key', 'nm_ka', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_dg', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kr_kr', 'label', 'Kr Kr', 'type', 'decimal'), JSON_OBJECT('key', 'nm_zak', 'label', 'Nm Zak', 'type', 'text'), JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_opl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'text', 'label', 'Description', 'type', 'text'), JSON_OBJECT('key', 'dt_ob', 'label', 'Dt Ob', 'type', 'date'), JSON_OBJECT('key', 'pr_us', 'label', 'Pr Us', 'type', 'number'), JSON_OBJECT('key', 'dt_us', 'label', 'Dt Us', 'type', 'date'), JSON_OBJECT('key', 'ch_us', 'label', 'Ch Us', 'type', 'text'), JSON_OBJECT('key', 'pr_aa', 'label', 'Pr Aa', 'type', 'number'), JSON_OBJECT('key', 'kd_dis', 'label', 'Kd Dis', 'type', 'number'), JSON_OBJECT('key', 'nm_par', 'label', 'Nm Par', 'type', 'number'), JSON_OBJECT('key', 'pr_prd', 'label', 'Pr Prd', 'type', 'number'), JSON_OBJECT('key', 'pr_prz', 'label', 'Pr Prz', 'type', 'number'), JSON_OBJECT('key', 'pr_zp', 'label', 'Pr Zp', 'type', 'number'), JSON_OBJECT('key', 'ps_pd', 'label', 'Ps Pd', 'type', 'number'), JSON_OBJECT('key', 'sk_pd', 'label', 'Sk Pd', 'type', 'number'), JSON_OBJECT('key', 'kl_pd', 'label', 'Kl Pd', 'type', 'number'), JSON_OBJECT('key', 'ou_pd', 'label', 'Ou Pd', 'type', 'number'), JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go', 'type', 'number'), JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'sm_zd', 'label', 'Sm Zd', 'type', 'decimal'), JSON_OBJECT('key', 'sm_zddl', 'label', 'Sm Zddl', 'type', 'decimal'), JSON_OBJECT('key', 'dt_zd', 'label', 'Dt Zd', 'type', 'date'), JSON_OBJECT('key', 'sm1', 'label', 'Sm1', 'type', 'decimal'), JSON_OBJECT('key', 'sm2', 'label', 'Sm2', 'type', 'decimal'), JSON_OBJECT('key', 'sm3', 'label', 'Sm3', 'type', 'decimal'), JSON_OBJECT('key', 'sm4', 'label', 'Sm4', 'type', 'decimal'), JSON_OBJECT('key', 'kd_p', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_re', 'label', 'Kd Re', 'type', 'number'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo', 'type', 'number'), JSON_OBJECT('key', 'kd_vl', 'label', 'Kd Vl', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'pr_dl')
  )
WHERE ref_id = 'ms_dok';

-- ms_opr: 72 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'ms_opr',
    'ref_table', 'ms_opr',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'dt_dk', 'label', 'Dt Dk')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'dt_dk', 'label', 'Dt Dk', 'type', 'date'), JSON_OBJECT('key', 'kd_op', 'label', 'Kd Op', 'type', 'text'), JSON_OBJECT('key', 'kd_dk', 'label', 'Kd Dk', 'type', 'text'), JSON_OBJECT('key', 'st_dk', 'label', 'St Dk', 'type', 'text'), JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'nm_sk', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'ou_sk', 'label', 'Ou Sk', 'type', 'number'), JSON_OBJECT('key', 'nm_ka', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_opk', 'label', 'Kd Opk', 'type', 'number'), JSON_OBJECT('key', 'kd_dkk', 'label', 'Kd Dkk', 'type', 'text'), JSON_OBJECT('key', 'dt_dkk', 'label', 'Dt Dkk', 'type', 'date'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'kd_chk', 'label', 'Kd Chk', 'type', 'number'), JSON_OBJECT('key', 'kd_p', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_st', 'label', 'Kd St', 'type', 'text'), JSON_OBJECT('key', 'kd_md', 'label', 'Kd Md', 'type', 'text'), JSON_OBJECT('key', 'kd_im', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_tg', 'label', 'Kd Tg', 'type', 'number'), JSON_OBJECT('key', 'kd_iz', 'label', 'Kd Iz', 'type', 'number'), JSON_OBJECT('key', 'kd_ds', 'label', 'Kd Ds', 'type', 'number'), JSON_OBJECT('key', 'kd_ig', 'label', 'Kd Ig', 'type', 'number'), JSON_OBJECT('key', 'nm_ser', 'label', 'Nm Ser', 'type', 'text'), JSON_OBJECT('key', 'br_kod', 'label', 'Br Kod', 'type', 'text'), JSON_OBJECT('key', 'ed_iz', 'label', 'Ed Iz', 'type', 'text'), JSON_OBJECT('key', 'bs_iz', 'label', 'Bs Iz', 'type', 'decimal'), JSON_OBJECT('key', 'kol_op', 'label', 'Kol Op', 'type', 'decimal'), JSON_OBJECT('key', 'sm_op', 'label', 'Sm Op', 'type', 'decimal'), JSON_OBJECT('key', 'sm_opdl', 'label', 'Sm Opdl', 'type', 'decimal'), JSON_OBJECT('key', 'sm_op1', 'label', 'Sm Op1', 'type', 'decimal'), JSON_OBJECT('key', 'sm_op1dl', 'label', 'Sm Op1Dl', 'type', 'decimal'), JSON_OBJECT('key', 'kol_op1', 'label', 'Kol Op1', 'type', 'decimal'), JSON_OBJECT('key', 'pr_op', 'label', 'Pr Op', 'type', 'text'), JSON_OBJECT('key', 'nm_zps', 'label', 'Nm Zps', 'type', 'number'), JSON_OBJECT('key', 'nm_zpd', 'label', 'Nm Zpd', 'type', 'number'), JSON_OBJECT('key', 'nm_zpp', 'label', 'Nm Zpp', 'type', 'number'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo', 'type', 'number'), JSON_OBJECT('key', 'nm_zpg', 'label', 'Nm Zpg', 'type', 'number'), JSON_OBJECT('key', 'nm_zpr', 'label', 'Nm Zpr', 'type', 'number'), JSON_OBJECT('key', 'nm_zpa', 'label', 'Nm Zpa', 'type', 'number'), JSON_OBJECT('key', 'pr_aa', 'label', 'Pr Aa', 'type', 'number'), JSON_OBJECT('key', 'pr_us', 'label', 'Pr Us', 'type', 'number'), JSON_OBJECT('key', 'dt_us', 'label', 'Dt Us', 'type', 'date'), JSON_OBJECT('key', 'ch_us', 'label', 'Ch Us', 'type', 'text'), JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go', 'type', 'number'), JSON_OBJECT('key', 'sk_pd', 'label', 'Sk Pd', 'type', 'number'), JSON_OBJECT('key', 'ou_pd', 'label', 'Ou Pd', 'type', 'number'), JSON_OBJECT('key', 'ps_pd', 'label', 'Ps Pd', 'type', 'number'), JSON_OBJECT('key', 'nm_kap', 'label', 'Nm Kap', 'type', 'number'), JSON_OBJECT('key', 'kd_dis', 'label', 'Kd Dis', 'type', 'number'), JSON_OBJECT('key', 'dt_ms', 'label', 'Dt Ms', 'type', 'text'), JSON_OBJECT('key', 'nm_st', 'label', 'Nm St', 'type', 'number'), JSON_OBJECT('key', 'pr_dis', 'label', 'Pr Dis', 'type', 'number'), JSON_OBJECT('key', 'nm_par', 'label', 'Nm Par', 'type', 'number'), JSON_OBJECT('key', 'pr_prd', 'label', 'Pr Prd', 'type', 'number'), JSON_OBJECT('key', 'pr_prz', 'label', 'Pr Prz', 'type', 'number'), JSON_OBJECT('key', 'nm_zak', 'label', 'Nm Zak', 'type', 'text'), JSON_OBJECT('key', 'pr_rzm', 'label', 'Pr Rzm', 'type', 'number'), JSON_OBJECT('key', 'pr_rzs', 'label', 'Pr Rzs', 'type', 'number'), JSON_OBJECT('key', 'pr_zp', 'label', 'Pr Zp', 'type', 'number'), JSON_OBJECT('key', 'pr_1', 'label', 'Pr 1', 'type', 'number'), JSON_OBJECT('key', 'pr_2', 'label', 'Pr 2', 'type', 'number'), JSON_OBJECT('key', 'dt_s', 'label', 'Dt S', 'type', 'date'), JSON_OBJECT('key', 'dt_p', 'label', 'Dt P', 'type', 'date'), JSON_OBJECT('key', 'kd_re', 'label', 'Kd Re', 'type', 'number'), JSON_OBJECT('key', 'kd_lc', 'label', 'Kd Lc', 'type', 'text'), JSON_OBJECT('key', 'mark', 'label', 'Mark', 'type', 'number'), JSON_OBJECT('key', 'textp', 'label', 'Textp', 'type', 'text'), JSON_OBJECT('key', 'kd_si', 'label', 'Kd Si', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'pr_dl')
  )
WHERE ref_id = 'ms_opr';

-- sprarm: 42 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprarm',
    'ref_table', 'sprarm',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_m', 'label', 'Nm M'), JSON_OBJECT('key', 'im_m', 'label', 'Im M'), JSON_OBJECT('key', 'ad_m', 'label', 'Ad M')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_m', 'label', 'Nm M', 'type', 'number'), JSON_OBJECT('key', 'im_m', 'label', 'Im M', 'type', 'text'), JSON_OBJECT('key', 'ad_m', 'label', 'Ad M', 'type', 'text'), JSON_OBJECT('key', 'in_m', 'label', 'In M', 'type', 'text'), JSON_OBJECT('key', 'pr_bx', 'label', 'Pr Bx', 'type', 'text'), JSON_OBJECT('key', 'dt_ot', 'label', 'Dt Ot', 'type', 'date'), JSON_OBJECT('key', 'dt_tk', 'label', 'Dt Tk', 'type', 'date'), JSON_OBJECT('key', 'dt_zk', 'label', 'Dt Zk', 'type', 'date'), JSON_OBJECT('key', 'ms_tk', 'label', 'Ms Tk', 'type', 'number'), JSON_OBJECT('key', 'st_m', 'label', 'St M', 'type', 'number'), JSON_OBJECT('key', 'kr_dol', 'label', 'Kr Dol', 'type', 'decimal'), JSON_OBJECT('key', 'pr_aa', 'label', 'Pr Aa', 'type', 'number'), JSON_OBJECT('key', 'pr_lg', 'label', 'Pr Lg', 'type', 'number'), JSON_OBJECT('key', 'pr_cth', 'label', 'Pr Cth', 'type', 'number'), JSON_OBJECT('key', 'pr_izd', 'label', 'Pr Izd', 'type', 'number'), JSON_OBJECT('key', 'pr_rab', 'label', 'Pr Rab', 'type', 'number'), JSON_OBJECT('key', 'pr_sum', 'label', 'Pr Sum', 'type', 'number'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_prd', 'label', 'Kd Prd', 'type', 'number'), JSON_OBJECT('key', 'kd_pri', 'label', 'Kd Pri', 'type', 'number'), JSON_OBJECT('key', 'kd_ras', 'label', 'Kd Ras', 'type', 'number'), JSON_OBJECT('key', 'kd_mov', 'label', 'Kd Mov', 'type', 'number'), JSON_OBJECT('key', 'kd_srv', 'label', 'Kd Srv', 'type', 'number'), JSON_OBJECT('key', 'kd_acc', 'label', 'Kd Acc', 'type', 'number'), JSON_OBJECT('key', 'kd_bnk', 'label', 'Kd Bnk', 'type', 'number'), JSON_OBJECT('key', 'kd_ord', 'label', 'Kd Ord', 'type', 'number'), JSON_OBJECT('key', 'kd_mnf', 'label', 'Kd Mnf', 'type', 'number'), JSON_OBJECT('key', 'kd_sto', 'label', 'Kd Sto', 'type', 'number'), JSON_OBJECT('key', 'kd_dsk', 'label', 'Kd Dsk', 'type', 'number'), JSON_OBJECT('key', 'nm_opt', 'label', 'Nm Opt', 'type', 'number'), JSON_OBJECT('key', 'nm_opw', 'label', 'Nm Opw', 'type', 'number'), JSON_OBJECT('key', 'nm_opq', 'label', 'Nm Opq', 'type', 'number'), JSON_OBJECT('key', 'nm_opp', 'label', 'Nm Opp', 'type', 'number'), JSON_OBJECT('key', 'nm_opr', 'label', 'Nm Opr', 'type', 'number'), JSON_OBJECT('key', 'tn_quo', 'label', 'Tn Quo', 'type', 'number'), JSON_OBJECT('key', 'tn_wko', 'label', 'Tn Wko', 'type', 'number'), JSON_OBJECT('key', 'ns_st', 'label', 'Ns St', 'type', 'text'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo', 'type', 'number'), JSON_OBJECT('key', 'nm_opo', 'label', 'Nm Opo', 'type', 'number'), JSON_OBJECT('key', 'tl_m', 'label', 'Tl M', 'type', 'text'), JSON_OBJECT('key', 'fx_m', 'label', 'Fx M', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_m', 'im_m')
  )
WHERE ref_id = 'sprarm';

-- sprch: 14 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprch',
    'ref_table', 'sprch',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'pr_ch', 'label', 'Code')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_pr', 'label', 'Kd Pr', 'type', 'number'), JSON_OBJECT('key', 'im_pr', 'label', 'Im Pr', 'type', 'text'), JSON_OBJECT('key', 'im_pr2', 'label', 'Im Pr2', 'type', 'text'), JSON_OBJECT('key', 'nm_zps', 'label', 'Nm Zps', 'type', 'number'), JSON_OBJECT('key', 'kd_zp', 'label', 'Kd Zp', 'type', 'number'), JSON_OBJECT('key', 'kd_chd', 'label', 'Kd Chd', 'type', 'number'), JSON_OBJECT('key', 'kd_chk', 'label', 'Kd Chk', 'type', 'number'), JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_sm', 'label', 'Pr Sm', 'type', 'number'), JSON_OBJECT('key', 'opr_ch', 'label', 'Opr Ch', 'type', 'text'), JSON_OBJECT('key', 'sb_chd', 'label', 'Sb Chd', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'pr_dl')
  )
WHERE ref_id = 'sprch';

-- sprchk: 29 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprchk',
    'ref_table', 'sprchk',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'pr_ch', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ch', 'label', 'Operation', 'type', 'text'), JSON_OBJECT('key', 'im_ch2', 'label', 'Operation (Alt)', 'type', 'text'), JSON_OBJECT('key', 'im_dk', 'label', 'Document Type', 'type', 'text'), JSON_OBJECT('key', 'im_dk2', 'label', 'Im Dk2', 'type', 'text'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'sb_ch', 'label', 'Sb Ch', 'type', 'number'), JSON_OBJECT('key', 'st_ch', 'label', 'St Ch', 'type', 'number'), JSON_OBJECT('key', 'nm_dok', 'label', 'Nm Dok', 'type', 'number'), JSON_OBJECT('key', 'tp_opr', 'label', 'Tp Opr', 'type', 'text'), JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go', 'type', 'number'), JSON_OBJECT('key', 'pr_knk', 'label', 'Pr Knk', 'type', 'number'), JSON_OBJECT('key', 'kd_kon', 'label', 'Kd Kon', 'type', 'number'), JSON_OBJECT('key', 'kd_kons', 'label', 'Kd Kons', 'type', 'number'), JSON_OBJECT('key', 'pr_prd', 'label', 'Pr Prd', 'type', 'number'), JSON_OBJECT('key', 'pr_prz', 'label', 'Pr Prz', 'type', 'number'), JSON_OBJECT('key', 'pr_zpp', 'label', 'Pr Zpp', 'type', 'number'), JSON_OBJECT('key', 'kd_n1', 'label', 'Kd N1', 'type', 'number'), JSON_OBJECT('key', 'kd_n2', 'label', 'Kd N2', 'type', 'number'), JSON_OBJECT('key', 'kd_n3', 'label', 'Kd N3', 'type', 'number'), JSON_OBJECT('key', 'kd_in', 'label', 'Kd In', 'type', 'number'), JSON_OBJECT('key', 'kd_ou', 'label', 'Kd Ou', 'type', 'number'), JSON_OBJECT('key', 'kd_ks', 'label', 'Kd Ks', 'type', 'number'), JSON_OBJECT('key', 'dos_ch', 'label', 'Dos Ch', 'type', 'text'), JSON_OBJECT('key', 'text', 'label', 'Description', 'type', 'text'), JSON_OBJECT('key', 'in_ops', 'label', 'In Ops', 'type', 'number'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'kd_si', 'label', 'Kd Si', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('pr_ch', 'pr_dl')
  )
WHERE ref_id = 'sprchk';

-- sprdg: 8 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprdg',
    'ref_table', 'sprdg',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_dg', 'label', 'Department')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_dg', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_dg', 'label', 'Department', 'type', 'text'), JSON_OBJECT('key', 'im_dg2', 'label', 'Department (Alt)', 'type', 'text'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'nm_zak', 'label', 'Nm Zak', 'type', 'text'), JSON_OBJECT('key', 'nm_dg', 'label', 'Nm Dg', 'type', 'text'), JSON_OBJECT('key', 'dt_dg', 'label', 'Date', 'type', 'date'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_dg', 'pr_dl')
  )
WHERE ref_id = 'sprdg';

-- sprds: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprds',
    'ref_table', 'sprds',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ds', 'label', 'Kd Ds'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ds', 'label', 'Im Ds')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ds', 'label', 'Kd Ds', 'type', 'number'), JSON_OBJECT('key', 'im_ds', 'label', 'Im Ds', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_ds', 'pr_dl')
  )
WHERE ref_id = 'sprds';

-- sprgo: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprgo',
    'ref_table', 'sprgo',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_go', 'label', 'Im Go')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go', 'type', 'number'), JSON_OBJECT('key', 'im_go', 'label', 'Im Go', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_go', 'pr_dl')
  )
WHERE ref_id = 'sprgo';

-- sprgs: 4 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprgs',
    'ref_table', 'sprgs',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_gs', 'label', 'Kd Gs'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_gs', 'label', 'Im Gs')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_gs', 'label', 'Kd Gs', 'type', 'number'), JSON_OBJECT('key', 'im_gs', 'label', 'Im Gs', 'type', 'text'), JSON_OBJECT('key', 'im_gs2', 'label', 'Im Gs2', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_gs', 'pr_dl')
  )
WHERE ref_id = 'sprgs';

-- sprig: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprig',
    'ref_table', 'sprig',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ig', 'label', 'Kd Ig'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ig', 'label', 'Im Ig')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ig', 'label', 'Kd Ig', 'type', 'number'), JSON_OBJECT('key', 'im_ig', 'label', 'Im Ig', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_ig', 'pr_dl')
  )
WHERE ref_id = 'sprig';

-- sprim: 18 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprim',
    'ref_table', 'sprim',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_im', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_tb', 'label', 'Product Name')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_im', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_tb', 'label', 'Product Name', 'type', 'text'), JSON_OBJECT('key', 'im_tb2', 'label', 'Product (Alt)', 'type', 'text'), JSON_OBJECT('key', 'kd_tg', 'label', 'Kd Tg', 'type', 'number'), JSON_OBJECT('key', 'kd_ds', 'label', 'Kd Ds', 'type', 'number'), JSON_OBJECT('key', 'kd_ig', 'label', 'Kd Ig', 'type', 'number'), JSON_OBJECT('key', 'kl_ed', 'label', 'Unit Qty', 'type', 'decimal'), JSON_OBJECT('key', 'im_vd', 'label', 'Im Vd', 'type', 'text'), JSON_OBJECT('key', 'kl_os', 'label', 'Remainder', 'type', 'decimal'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'kd_st', 'label', 'Kd St', 'type', 'text'), JSON_OBJECT('key', 'kd_md', 'label', 'Kd Md', 'type', 'text'), JSON_OBJECT('key', 'br_kod', 'label', 'Br Kod', 'type', 'text'), JSON_OBJECT('key', 'tx_op', 'label', 'Tx Op', 'type', 'textarea'), JSON_OBJECT('key', 'kd_n1', 'label', 'Kd N1', 'type', 'number'), JSON_OBJECT('key', 'kd_n2', 'label', 'Kd N2', 'type', 'number'), JSON_OBJECT('key', 'kd_n3', 'label', 'Kd N3', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_im', 'pr_dl')
  )
WHERE ref_id = 'sprim';

-- sprka: 12 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprka',
    'ref_table', 'sprka',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_ka', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ka', 'label', 'Bank', 'type', 'text'), JSON_OBJECT('key', 'im_ka2', 'label', 'Bank (Alt)', 'type', 'text'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'sb_ch', 'label', 'Sb Ch', 'type', 'number'), JSON_OBJECT('key', 'pr_ka', 'label', 'Pr Ka', 'type', 'number'), JSON_OBJECT('key', 'dt_os', 'label', 'Date', 'type', 'date'), JSON_OBJECT('key', 'os_sm', 'label', 'Os Sm', 'type', 'decimal'), JSON_OBJECT('key', 'os_dl', 'label', 'Os Dl', 'type', 'decimal'), JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd', 'type', 'number'), JSON_OBJECT('key', 'nm_ras', 'label', 'Nm Ras', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_ka', 'pr_dl')
  )
WHERE ref_id = 'sprka';

-- sprkl: 16 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprkl',
    'ref_table', 'sprkl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_kl', 'label', 'Client')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_kl', 'label', 'Client', 'type', 'text'), JSON_OBJECT('key', 'im_kl2', 'label', 'Client (Alt)', 'type', 'text'), JSON_OBJECT('key', 'ps_kl', 'label', 'Ps Kl', 'type', 'text'), JSON_OBJECT('key', 'ad_kl', 'label', 'Address', 'type', 'text'), JSON_OBJECT('key', 'ad_kl2', 'label', 'Ad Kl2', 'type', 'text'), JSON_OBJECT('key', 'kd_nl', 'label', 'Kd Nl', 'type', 'text'), JSON_OBJECT('key', 'tl_kl', 'label', 'Phone', 'type', 'text'), JSON_OBJECT('key', 'pr_kl', 'label', 'Pr Kl', 'type', 'number'), JSON_OBJECT('key', 'dt_os', 'label', 'Date', 'type', 'date'), JSON_OBJECT('key', 'sm_os', 'label', 'Sm Os', 'type', 'decimal'), JSON_OBJECT('key', 'sm_osd', 'label', 'Sm Osd', 'type', 'decimal'), JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd', 'type', 'number'), JSON_OBJECT('key', 'fx_kl', 'label', 'Fx Kl', 'type', 'text'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_kl', 'pr_dl')
  )
WHERE ref_id = 'sprkl';

-- sprkn: 5 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprkn',
    'ref_table', 'sprkn',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_kon', 'label', 'Kd Kon'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_kon', 'label', 'Im Kon')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_kon', 'label', 'Kd Kon', 'type', 'number'), JSON_OBJECT('key', 'im_kon', 'label', 'Im Kon', 'type', 'text'), JSON_OBJECT('key', 'im_kon2', 'label', 'Im Kon2', 'type', 'text'), JSON_OBJECT('key', 'dt_kon', 'label', 'Dt Kon', 'type', 'date'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_kon', 'pr_dl')
  )
WHERE ref_id = 'sprkn';

-- sprkon: 5 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprkon',
    'ref_table', 'sprkon',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'kd_kon', 'label', 'Kd Kon'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_kon', 'label', 'Kd Kon', 'type', 'number'), JSON_OBJECT('key', 'nm_kon', 'label', 'Nm Kon', 'type', 'number'), JSON_OBJECT('key', 'kd_prg', 'label', 'Kd Prg', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'kd_kon')
  )
WHERE ref_id = 'sprkon';

-- sprkr: 8 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprkr',
    'ref_table', 'sprkr',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'in_vl', 'label', 'In Vl'), JSON_OBJECT('key', 'in_vl2', 'label', 'In Vl2')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'in_vl', 'label', 'In Vl', 'type', 'text'), JSON_OBJECT('key', 'in_vl2', 'label', 'In Vl2', 'type', 'text'), JSON_OBJECT('key', 'dt_kr', 'label', 'Dt Kr', 'type', 'date'), JSON_OBJECT('key', 'kd_vl', 'label', 'Kd Vl', 'type', 'number'), JSON_OBJECT('key', 'kr_vls', 'label', 'Kr Vls', 'type', 'decimal'), JSON_OBJECT('key', 'kr_vln', 'label', 'Kr Vln', 'type', 'decimal'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'in_vl')
  )
WHERE ref_id = 'sprkr';

-- sprlg: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprlg',
    'ref_table', 'sprlg',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'lgk', 'label', 'Lgk'), JSON_OBJECT('key', 'lg1', 'label', 'Lg1')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'lgk', 'label', 'Lgk', 'type', 'text'), JSON_OBJECT('key', 'lg1', 'label', 'Lg1', 'type', 'text')),
    'search_fields', JSON_ARRAY('nm_zp', 'lgk')
  )
WHERE ref_id = 'sprlg';

-- sprmod: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprmod',
    'ref_table', 'sprmod',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'kd_md', 'label', 'Kd Md'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_md', 'label', 'Kd Md', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'kd_md')
  )
WHERE ref_id = 'sprmod';

-- sprmu: 4 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprmu',
    'ref_table', 'sprmu',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_mu', 'label', 'Kd Mu'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_mu', 'label', 'Im Mu')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_mu', 'label', 'Kd Mu', 'type', 'number'), JSON_OBJECT('key', 'im_mu', 'label', 'Im Mu', 'type', 'text'), JSON_OBJECT('key', 'im_mu2', 'label', 'Im Mu2', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_mu', 'pr_dl')
  )
WHERE ref_id = 'sprmu';

-- sprnl: 6 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprnl',
    'ref_table', 'sprnl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_nl', 'label', 'Kd Nl'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_nl', 'label', 'Im Nl')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_nl', 'label', 'Kd Nl', 'type', 'number'), JSON_OBJECT('key', 'im_nl', 'label', 'Im Nl', 'type', 'text'), JSON_OBJECT('key', 'im_nl2', 'label', 'Im Nl2', 'type', 'text'), JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_nl', 'label', 'Pr Nl', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_nl', 'pr_dl')
  )
WHERE ref_id = 'sprnl';

-- spropk: 7 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'spropk',
    'ref_table', 'spropk',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_opk', 'label', 'Kd Opk'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_op', 'label', 'Im Op')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_opk', 'label', 'Kd Opk', 'type', 'number'), JSON_OBJECT('key', 'im_op', 'label', 'Im Op', 'type', 'text'), JSON_OBJECT('key', 'im_op2', 'label', 'Im Op2', 'type', 'text'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'sb_ch', 'label', 'Sb Ch', 'type', 'number'), JSON_OBJECT('key', 'kd_go', 'label', 'Kd Go', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_opk', 'pr_dl')
  )
WHERE ref_id = 'spropk';

-- spropl: 7 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'spropl',
    'ref_table', 'spropl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_opl', 'label', 'Payment Method')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_opl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_opl', 'label', 'Payment Method', 'type', 'text'), JSON_OBJECT('key', 'im_opl2', 'label', 'Method (Alt)', 'type', 'text'), JSON_OBJECT('key', 'kl_dn', 'label', 'Kl Dn', 'type', 'number'), JSON_OBJECT('key', 'pr_dk', 'label', 'Pr Dk', 'type', 'number'), JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_opl', 'pr_dl')
  )
WHERE ref_id = 'spropl';

-- sprops: 11 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprops',
    'ref_table', 'sprops',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'nm_pl', 'label', 'Nm Pl', 'type', 'number'), JSON_OBJECT('key', 'kd_tg', 'label', 'Kd Tg', 'type', 'number'), JSON_OBJECT('key', 'kd_im', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'tp_zn', 'label', 'Tp Zn', 'type', 'text'), JSON_OBJECT('key', 'tp_sv', 'label', 'Tp Sv', 'type', 'text'), JSON_OBJECT('key', 'ft_pl', 'label', 'Ft Pl', 'type', 'text'), JSON_OBJECT('key', 'kl_sv', 'label', 'Kl Sv', 'type', 'number'), JSON_OBJECT('key', 'zn_svs', 'label', 'Zn Svs', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'tp_ops')
  )
WHERE ref_id = 'sprops';

-- sprpd: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprpd',
    'ref_table', 'sprpd',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_pd', 'label', 'Im Pd')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd', 'type', 'number'), JSON_OBJECT('key', 'im_pd', 'label', 'Im Pd', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_pd', 'pr_dl')
  )
WHERE ref_id = 'sprpd';

-- sprprb: 4 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprprb',
    'ref_table', 'sprprb',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_prb', 'label', 'Kd Prb'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_prb', 'label', 'Im Prb')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_prb', 'label', 'Kd Prb', 'type', 'number'), JSON_OBJECT('key', 'im_prb', 'label', 'Im Prb', 'type', 'text'), JSON_OBJECT('key', 'im_prb2', 'label', 'Im Prb2', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_prb', 'pr_dl')
  )
WHERE ref_id = 'sprprb';

-- sprprg: 4 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprprg',
    'ref_table', 'sprprg',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_prg', 'label', 'Kd Prg'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_prg', 'label', 'Im Prg')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_prg', 'label', 'Kd Prg', 'type', 'number'), JSON_OBJECT('key', 'im_prg', 'label', 'Im Prg', 'type', 'text'), JSON_OBJECT('key', 'im_prg2', 'label', 'Im Prg2', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_prg', 'pr_dl')
  )
WHERE ref_id = 'sprprg';

-- sprprs: 6 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprprs',
    'ref_table', 'sprprs',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_prs', 'label', 'Kd Prs'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_prs', 'label', 'Im Prs')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_prs', 'label', 'Kd Prs', 'type', 'number'), JSON_OBJECT('key', 'im_prs', 'label', 'Im Prs', 'type', 'text'), JSON_OBJECT('key', 'im_prs2', 'label', 'Im Prs2', 'type', 'text'), JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'dt_prs', 'label', 'Dt Prs', 'type', 'date'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_prs', 'pr_dl')
  )
WHERE ref_id = 'sprprs';

-- sprps: 33 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprps',
    'ref_table', 'sprps',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ps', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_ps', 'label', 'Supplier', 'type', 'text'), JSON_OBJECT('key', 'im_ps2', 'label', 'Supplier (Alt)', 'type', 'text'), JSON_OBJECT('key', 'ad_ps', 'label', 'Ad Ps', 'type', 'text'), JSON_OBJECT('key', 'ad_ps2', 'label', 'Ad Ps2', 'type', 'text'), JSON_OBJECT('key', 'in_ps', 'label', 'In Ps', 'type', 'text'), JSON_OBJECT('key', 'tl_ps', 'label', 'Tl Ps', 'type', 'text'), JSON_OBJECT('key', 'tl_fx', 'label', 'Tl Fx', 'type', 'text'), JSON_OBJECT('key', 'kn_ps', 'label', 'Kn Ps', 'type', 'text'), JSON_OBJECT('key', 'kd_psf', 'label', 'Kd Psf', 'type', 'text'), JSON_OBJECT('key', 'kd_opl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'dt_os', 'label', 'Date', 'type', 'date'), JSON_OBJECT('key', 'sm_os', 'label', 'Sm Os', 'type', 'decimal'), JSON_OBJECT('key', 'sm_osd', 'label', 'Sm Osd', 'type', 'decimal'), JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd', 'type', 'number'), JSON_OBJECT('key', 'bnk_ps', 'label', 'Bnk Ps', 'type', 'text'), JSON_OBJECT('key', 'kdb_ps', 'label', 'Kdb Ps', 'type', 'text'), JSON_OBJECT('key', 'chb_ps', 'label', 'Chb Ps', 'type', 'text'), JSON_OBJECT('key', 'inn_ps', 'label', 'Inn Ps', 'type', 'text'), JSON_OBJECT('key', 'par_ps', 'label', 'Par Ps', 'type', 'text'), JSON_OBJECT('key', 'bop_ps', 'label', 'Bop Ps', 'type', 'text'), JSON_OBJECT('key', 'otb_ps', 'label', 'Otb Ps', 'type', 'text'), JSON_OBJECT('key', 'kd_dis', 'label', 'Kd Dis', 'type', 'number'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'sb_ch', 'label', 'Sb Ch', 'type', 'number'), JSON_OBJECT('key', 'con_ps', 'label', 'Con Ps', 'type', 'text'), JSON_OBJECT('key', 'sta_ps', 'label', 'Sta Ps', 'type', 'text'), JSON_OBJECT('key', 'eml_ps', 'label', 'Eml Ps', 'type', 'text'), JSON_OBJECT('key', 'fx_kl', 'label', 'Fx Kl', 'type', 'text'), JSON_OBJECT('key', 'txi_op', 'label', 'Txi Op', 'type', 'textarea'), JSON_OBJECT('key', 'txn_op', 'label', 'Txn Op', 'type', 'textarea'), JSON_OBJECT('key', 'sh_ps', 'label', 'Sh Ps', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_ps', 'pr_dl')
  )
WHERE ref_id = 'sprps';

-- sprser: 6 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprser',
    'ref_table', 'sprser',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo'), JSON_OBJECT('key', 'nm_zpr', 'label', 'Nm Zpr')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo', 'type', 'number'), JSON_OBJECT('key', 'nm_zpr', 'label', 'Nm Zpr', 'type', 'number'), JSON_OBJECT('key', 'nm_ser', 'label', 'Nm Ser', 'type', 'text'), JSON_OBJECT('key', 'nm_srp', 'label', 'Nm Srp', 'type', 'text'), JSON_OBJECT('key', 'st_dk', 'label', 'St Dk', 'type', 'text')),
    'search_fields', JSON_ARRAY('nm_zp', 'nm_zpo')
  )
WHERE ref_id = 'sprser';

-- sprsk: 11 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprsk',
    'ref_table', 'sprsk',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_sk', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_sk', 'label', 'Warehouse', 'type', 'text'), JSON_OBJECT('key', 'im_sk2', 'label', 'Warehouse (Alt)', 'type', 'text'), JSON_OBJECT('key', 'st_sk', 'label', 'St Sk', 'type', 'number'), JSON_OBJECT('key', 'dt_os', 'label', 'Date', 'type', 'date'), JSON_OBJECT('key', 'os_sm', 'label', 'Os Sm', 'type', 'decimal'), JSON_OBJECT('key', 'os_dl', 'label', 'Os Dl', 'type', 'decimal'), JSON_OBJECT('key', 'kd_kl', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'kd_pd', 'label', 'Kd Pd', 'type', 'number'), JSON_OBJECT('key', 'dos_sk', 'label', 'Dos Sk', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_sk', 'pr_dl')
  )
WHERE ref_id = 'sprsk';

-- sprskd: 9 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprskd',
    'ref_table', 'sprskd',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_skd', 'label', 'Kd Skd'), JSON_OBJECT('key', 'dt_sks', 'label', 'Dt Sks'), JSON_OBJECT('key', 'dt_skd', 'label', 'Dt Skd')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_skd', 'label', 'Kd Skd', 'type', 'number'), JSON_OBJECT('key', 'dt_sks', 'label', 'Dt Sks', 'type', 'date'), JSON_OBJECT('key', 'dt_skd', 'label', 'Dt Skd', 'type', 'date'), JSON_OBJECT('key', 'st_skd', 'label', 'St Skd', 'type', 'number'), JSON_OBJECT('key', 'kd_zp', 'label', 'Kd Zp', 'type', 'number'), JSON_OBJECT('key', 'sm_skd', 'label', 'Sm Skd', 'type', 'decimal'), JSON_OBJECT('key', 'sp_grc', 'label', 'Sp Grc', 'type', 'decimal'), JSON_OBJECT('key', 'sp_grd', 'label', 'Sp Grd', 'type', 'decimal'), JSON_OBJECT('key', 'sm_grc', 'label', 'Sm Grc', 'type', 'decimal')),
    'search_fields', JSON_ARRAY('kd_skd', 'dt_sks')
  )
WHERE ref_id = 'sprskd';

-- sprsm: 9 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprsm',
    'ref_table', 'sprsm',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_sm', 'label', 'Sum Type')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_sm', 'label', 'Sum Type', 'type', 'text'), JSON_OBJECT('key', 'im_sm2', 'label', 'Sum Type (Alt)', 'type', 'text'), JSON_OBJECT('key', 'pr_sm', 'label', 'Pr Sm', 'type', 'number'), JSON_OBJECT('key', 'kd_ch', 'label', 'Kd Ch', 'type', 'number'), JSON_OBJECT('key', 'kd_n1', 'label', 'Kd N1', 'type', 'number'), JSON_OBJECT('key', 'kd_n2', 'label', 'Kd N2', 'type', 'number'), JSON_OBJECT('key', 'kd_n3', 'label', 'Kd N3', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_sm', 'pr_dl')
  )
WHERE ref_id = 'sprsm';

-- sprst: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprst',
    'ref_table', 'sprst',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_ss', 'label', 'Kd Ss'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ss', 'label', 'Im Ss')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_ss', 'label', 'Kd Ss', 'type', 'number'), JSON_OBJECT('key', 'im_ss', 'label', 'Im Ss', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_ss', 'pr_dl')
  )
WHERE ref_id = 'sprst';

-- sprtop: 3 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprtop',
    'ref_table', 'sprtop',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_ops', 'label', 'Im Ops')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'im_ops', 'label', 'Im Ops', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('tp_ops', 'pr_dl')
  )
WHERE ref_id = 'sprtop';

-- sprus: 8 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprus',
    'ref_table', 'sprus',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'pr_p', 'label', 'Password')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_p', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'pr_p', 'label', 'Password', 'type', 'text'), JSON_OBJECT('key', 'im_p', 'label', 'User', 'type', 'text'), JSON_OBJECT('key', 'im_p2', 'label', 'Im P2', 'type', 'text'), JSON_OBJECT('key', 'st_p', 'label', 'St P', 'type', 'number'), JSON_OBJECT('key', 'dos_sk', 'label', 'Dos Sk', 'type', 'text'), JSON_OBJECT('key', 'dos_ch', 'label', 'Dos Ch', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_p', 'pr_dl')
  )
WHERE ref_id = 'sprus';

-- sprusl: 8 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprusl',
    'ref_table', 'sprusl',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_usl', 'label', 'Im Usl')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'nm_zp', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'im_usl', 'label', 'Im Usl', 'type', 'text'), JSON_OBJECT('key', 'im_usl2', 'label', 'Im Usl2', 'type', 'text'), JSON_OBJECT('key', 'kd_sm', 'label', 'Code', 'type', 'number'), JSON_OBJECT('key', 'st_usl', 'label', 'St Usl', 'type', 'decimal'), JSON_OBJECT('key', 'tp_ops', 'label', 'Tp Ops', 'type', 'number'), JSON_OBJECT('key', 'nm_zpo', 'label', 'Nm Zpo', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('nm_zp', 'pr_dl')
  )
WHERE ref_id = 'sprusl';

-- sprzp: 7 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprzp',
    'ref_table', 'sprzp',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_zp', 'label', 'Kd Zp'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_zp', 'label', 'Employee')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_zp', 'label', 'Kd Zp', 'type', 'number'), JSON_OBJECT('key', 'im_zp', 'label', 'Employee', 'type', 'text'), JSON_OBJECT('key', 'im_zp2', 'label', 'Employee (Alt)', 'type', 'text'), JSON_OBJECT('key', 'tx_zp', 'label', 'Tx Zp', 'type', 'textarea'), JSON_OBJECT('key', 'op_zp', 'label', 'Op Zp', 'type', 'textarea'), JSON_OBJECT('key', 'pr_zp', 'label', 'Pr Zp', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_zp', 'pr_dl')
  )
WHERE ref_id = 'sprzp';

-- sprzv: 4 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sprzv',
    'ref_table', 'sprzv',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_zv', 'label', 'Kd Zv'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'im_zv', 'label', 'Im Zv')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_zv', 'label', 'Kd Zv', 'type', 'number'), JSON_OBJECT('key', 'im_zv', 'label', 'Im Zv', 'type', 'text'), JSON_OBJECT('key', 'im_zv2', 'label', 'Im Zv2', 'type', 'text'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_zv', 'pr_dl')
  )
WHERE ref_id = 'sprzv';

-- sysprn: 8 fields
UPDATE reference_config SET
  config = JSON_OBJECT(
    'ref_id', 'sysprn',
    'ref_table', 'sysprn',
    'list_columns', JSON_ARRAY(JSON_OBJECT('key', 'kd_prn', 'label', 'Kd Prn'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status'), JSON_OBJECT('key', 'tp_prn', 'label', 'Tp Prn')),
    'record_fields', JSON_ARRAY(JSON_OBJECT('key', 'kd_prn', 'label', 'Kd Prn', 'type', 'number'), JSON_OBJECT('key', 'tp_prn', 'label', 'Tp Prn', 'type', 'number'), JSON_OBJECT('key', 'im_prn', 'label', 'Im Prn', 'type', 'text'), JSON_OBJECT('key', 'im_prn2', 'label', 'Im Prn2', 'type', 'text'), JSON_OBJECT('key', 'pr_prn', 'label', 'Pr Prn', 'type', 'text'), JSON_OBJECT('key', 'st_prn', 'label', 'St Prn', 'type', 'number'), JSON_OBJECT('key', 'nm_dok', 'label', 'Nm Dok', 'type', 'number'), JSON_OBJECT('key', 'pr_dl', 'label', 'Status', 'type', 'checkbox')),
    'search_fields', JSON_ARRAY('kd_prn', 'pr_dl')
  )
WHERE ref_id = 'sysprn';

-- Summary:
-- Updated 39 references
-- Total fields: 455