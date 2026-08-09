# IMS2 Full Database Dictionary

Auto-generated from the live DB schema and data (`scripts/gen_db_dictionary.php --lang=en`).
For fields with a small number of distinct values in the data — those values are listed
as fact (not a guess). For the general prefix system (`nm_`, `kd_`, `pr_` etc.) see `docs/en/database/db_fields.md`.

**Snapshot as of 2026-07-31** (99 tables). This file is not
auto-updated on migrations — if new tables/fields appear, rerun
`php scripts/gen_db_dictionary.php --lang=en` and recommit; until then
the document's accuracy is limited to the date above.

---

## `access_control`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ac` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | '1' (12) |
| `object_type` | `varchar(20)` |  |  |
| `object_id` | `int` |  | '1' (2), '2' (2), '3' (2), '4' (2), '5' (1), '7' (1), '8' (1), '9' (1) |
| `pr_ch` | `char(1)` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | 'Y' (12) |
| `pr_dz` | `char(1)` | flag | 'Y' (11), 'N' (1) |
| `pr_iz` | `char(1)` | flag | 'Y' (11), 'N' (1) |
| `pr_ud` | `char(1)` | flag | 'Y' (7), 'N' (5) |

## `cache`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `key` | `varchar(255)` | primary key |  |
| `value` | `mediumtext` |  |  |
| `expiration` | `bigint` |  |  |

## `cache_locks`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `key` | `varchar(255)` | primary key |  |
| `owner` | `varchar(255)` |  |  |
| `expiration` | `bigint` |  |  |

## `dl_dok`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nmzp` | `int unsigned` | primary key | '1' (1) |
| `nm_zp` | `int` | record number (internal PK/FK, auto-increment) | '8' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '1' (1) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | NULL (1) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '90' (1) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (1) |
| `ou_sk` | `int` | "out" — source on transfer | '0' (1) |
| `nm_ka` | `int` | record number (internal PK/FK, auto-increment) | '0' (1) |
| `kd_dg` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `kr_kr` | `decimal(12,4)` |  |  |
| `nm_zak` | `varchar(10)` | record number (internal PK/FK, auto-increment) |  |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | '10' (1) |
| `text` | `varchar(100)` |  |  |
| `dt_ob` | `date` | date |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | '1' (1) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `pr_aa` | `int` | flag | NULL (1) |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `nm_par` | `int` | record number (internal PK/FK, auto-increment) | NULL (1) |
| `pr_prd` | `int` | flag | NULL (1) |

## `dl_opr`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nmzp` | `int unsigned` | primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `nm_zp` | `int` | record number (internal PK/FK, auto-increment) | '120' (1), '121' (1), '122' (1), '123' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (4) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '2' (4) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | '1' (2), '7' (1), NULL (1) |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | '20' (4) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (4) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '116' (4) |
| `ou_sk` | `int` | "out" — source on transfer | '0' (4) |
| `nm_ka` | `int` | record number (internal PK/FK, auto-increment) | '0' (4) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | '0' (4) |
| `kd_opk` | `int` | code — foreign key into a reference table (spr*) | '0' (4) |
| `kd_dkk` | `varchar(15)` | code — foreign key into a reference table (spr*) |  |
| `dt_dkk` | `date` | date |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_chk` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '54' (4) |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_ds` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_iz` | `int` | code — foreign key into a reference table (spr*) | '0' (4) |
| `kd_ig` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `nm_ser` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `br_kod` | `varchar(20)` | barcode |  |
| `ed_iz` | `varchar(5)` | unit of measure |  |
| `bs_iz` | `decimal(12,4)` | base value |  |
| `kol_op` | `decimal(12,4)` | quantity |  |
| `sm_op` | `decimal(12,4)` | amount (money) |  |
| `sm_opdl` | `decimal(12,4)` | amount (money) |  |
| `sm_op1` | `decimal(12,4)` | amount (money) |  |
| `sm_op1dl` | `decimal(12,4)` | amount (money) |  |
| `kol_op1` | `decimal(12,4)` | quantity |  |
| `pr_op` | `char(1)` | line movement direction: '+'=receiving, '-'=expenditure | NULL (4) |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | '34' (4) |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) | '8' (4) |
| `nm_zpp` | `int` | record number (internal PK/FK, auto-increment) | '0' (4) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | '193' (4) |
| `nm_zpg` | `int` | record number (internal PK/FK, auto-increment) | '0' (4) |
| `nm_zpr` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `nm_zpa` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `pr_aa` | `int` | flag | NULL (4) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | '1' (4) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `kd_go` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `sk_pd` | `int` |  | NULL (4) |
| `ou_pd` | `int` | "out" — source on transfer | NULL (4) |
| `ps_pd` | `int` |  | NULL (4) |
| `nm_kap` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `dt_ms` | `varchar(10)` | date |  |
| `nm_st` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `pr_prd` | `int` | flag | NULL (4) |
| `pr_dis` | `int` | flag | NULL (4) |
| `nm_par` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `pr_rzm` | `int` | flag | NULL (4) |
| `pr_rzs` | `int` | flag | NULL (4) |
| `kd_re` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |

## `migrations`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `id` | `int unsigned` | primary key | (many distinct values — not a switch) |
| `migration` | `varchar(255)` |  |  |
| `batch` | `int` |  | '1' (79), '4' (3), '3' (2), '2' (1) |

## `modules`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ml` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1), '8' (1), '9' (1), '10' (1) |
| `nm_ob` | `int` | record number (internal PK/FK, auto-increment) | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1), '8' (1), '9' (1), '10' (1) |
| `nm_ml` | `varchar(50)` | record number (internal PK/FK, auto-increment) |  |
| `im_ml` | `varchar(25)` | name/title |  |
| `st_ml` | `int` | status | '1' (10) |
| `pr_dl` | `int` | soft-delete flag: 1=deleted, NULL/other=active | '1' (10) |

## `ms_api_key`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `api_key` | `varchar(64)` |  |  |
| `partner_name` | `varchar(100)` |  |  |
| `scope` | `varchar(255)` |  |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `dt_created` | `date` | date |  |

## `ms_cth`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation |  |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_chd` | `int` | code — foreign key into a reference table (spr*) |  |
| `sb_chd` | `int` |  |  |
| `kd_chk` | `int` | code — foreign key into a reference table (spr*) |  |
| `sb_chk` | `int` |  |  |
| `sm_db` | `decimal(12,4)` | amount (money) |  |
| `sm_dbdl` | `decimal(12,4)` | amount (money) |  |
| `sm_kr` | `decimal(12,4)` | amount (money) |  |
| `sm_krdl` | `decimal(12,4)` | amount (money) |  |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) |  |

## `ms_dis`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_zp` | `int` | code — foreign key into a reference table (spr*) |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_rs` | `int` | code — foreign key into a reference table (spr*) |  |
| `pr_kd` | `int` | flag |  |
| `bs_dis` | `decimal(12,4)` | base value |  |
| `sc_dis` | `decimal(12,4)` |  |  |
| `sd_dis` | `decimal(12,4)` |  |  |
| `pr_ps` | `char(1)` | flag |  |
| `pr_kl` | `char(1)` | flag |  |

## `ms_dog`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (4) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kd_dg` | `int` | code — foreign key into a reference table (spr*) | '1' (2), '2' (2) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '30' (1), '25' (1), '91' (1), '86' (1) |
| `sm_dg` | `decimal(12,4)` | amount (money) |  |
| `sm_dgdl` | `decimal(12,4)` | amount (money) |  |
| `kl_dg` | `decimal(12,4)` | quantity |  |
| `kl_op` | `decimal(12,4)` | quantity |  |
| `bs_dg` | `decimal(12,4)` | base value |  |
| `bs_op` | `decimal(12,4)` | base value |  |

## `ms_dok` — Document headers (all types, distinguished by kd_op)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (57) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '1' (16), '7' (11), '2' (10), '3' (9), '5' (7), '9' (4) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | '0' (37), '1' (20) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `ou_ps` | `int` | "out" — source on transfer | NULL (29), '0' (27), '90' (1) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (44), NULL (7), '0' (4), '2' (2) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (29), '0' (27), '1' (1) |
| `ou_sk` | `int` | "out" — source on transfer | NULL (30), '0' (24), '1' (2), '2' (1) |
| `nm_ka` | `int` | record number (internal PK/FK, auto-increment) | '0' (25), NULL (19), '1' (10), '3' (3) |
| `kd_dg` | `int` | code — foreign key into a reference table (spr*) | NULL (30), '0' (27) |
| `kr_kr` | `decimal(12,4)` |  |  |
| `nm_zak` | `varchar(10)` | record number (internal PK/FK, auto-increment) |  |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | (many distinct values — not a switch) |
| `kd_opl` | `int` | code — foreign key into a reference table (spr*) | NULL (29), '0' (25), '1' (1), '2' (1), '4' (1) |
| `text` | `varchar(100)` |  |  |
| `dt_ob` | `date` | date |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | '1' (49), NULL (8) |
| `dt_us` | `datetime` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `pr_aa` | `int` | flag | NULL (57) |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (30), '0' (27) |
| `nm_par` | `int` | record number (internal PK/FK, auto-increment) | NULL (57) |
| `pr_prd` | `int` | flag | '0' (40), NULL (14), '1' (3) |
| `pr_prz` | `int` | flag | '0' (36), NULL (14), '1' (7) |
| `pr_zp` | `int` | flag | NULL (36), '1' (14), '0' (7) |
| `ps_pd` | `int` |  | '0' (29), NULL (28) |
| `sk_pd` | `int` |  | NULL (30), '3' (23), '0' (4) |
| `kl_pd` | `int` | quantity | NULL (57) |
| `ou_pd` | `int` | "out" — source on transfer | NULL (30), '0' (26), '3' (1) |
| `kd_go` | `int` | code — foreign key into a reference table (spr*) | NULL (30), '0' (27) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (57) |
| `sm_zd` | `decimal(12,4)` | amount (money) |  |
| `sm_zddl` | `decimal(12,4)` | amount (money) |  |
| `dt_zd` | `date` | date |  |
| `sm1` | `decimal(12,4)` |  |  |
| `sm2` | `decimal(12,4)` |  |  |
| `sm3` | `decimal(12,4)` |  |  |
| `sm4` | `decimal(12,4)` |  |  |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | NULL (57) |
| `kd_re` | `int` | code — foreign key into a reference table (spr*) | NULL (30), '0' (27) |
| `tp_ops` | `int` | type | NULL (53), '2' (4) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | NULL (53), '203' (1), '260' (1), '240' (1), '259' (1) |
| `kd_vl` | `int` | code — foreign key into a reference table (spr*) | NULL (57) |
| `color` | `varchar(20)` |  |  |
| `pr_pcm` | `int` | flag — Manufacture pricing mode: NULL/0=auto-calculate, 1=manual (locked) | NULL (56), '0' (1) |

## `ms_eve` — System events/notifications (generated by sprev rules)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `nm_ev` | `int` | record number (internal PK/FK, auto-increment) |  |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) |  |
| `nm_zpe` | `int` | record number (internal PK/FK, auto-increment) |  |
| `dt_ev` | `date` | date |  |
| `st_ev` | `int` | status |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) |  |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix |  |
| `kd_opk` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) |  |
| `kl_op` | `decimal(12,4)` | quantity |  |
| `sm_op` | `decimal(12,4)` | amount (money) |  |
| `kl_ev` | `decimal(12,4)` | quantity |  |
| `sm_ev` | `decimal(12,4)` | amount (money) |  |
| `pr_ev` | `int` | flag |  |
| `dt_ob` | `date` | date |  |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_s` | `int` | code — foreign key into a reference table (spr*) |  |

## `ms_ext_map`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `kd_api` | `int` | code — foreign key into a reference table (spr*) |  |
| `entity_type` | `varchar(20)` |  |  |
| `external_id` | `varchar(100)` |  |  |
| `internal_id` | `int` |  |  |
| `dt_created` | `date` | date |  |

## `ms_file`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1) |
| `kd_fl` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `im_fl` | `varchar(31)` | name/title |  |
| `st_fl` | `int` | status | NULL (2) |
| `nm_bb` | `int` | record number (internal PK/FK, auto-increment) | '1' (1), '2' (1) |
| `select` | `varchar(200)` |  |  |

## `ms_itg`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `dt_os` | `date` | date |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) |  |
| `nm_ka` | `int` | record number (internal PK/FK, auto-increment) |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) |  |
| `sm_os` | `decimal(12,4)` | amount (money) |  |
| `sm_osdl` | `decimal(12,4)` | amount (money) |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) |  |

## `ms_izd` — Products (finished goods) — composition/spec

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zpi` | `int` | record number (internal PK/FK, auto-increment) | '1' (44), '14' (32), '2' (32), '11' (16), '15' (4) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (128) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_ig` | `int` | code — foreign key into a reference table (spr*) | '0' (124), NULL (4) |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '8' (80), '5' (43), NULL (4), '0' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_iz` | `decimal(12,4)` | quantity |  |
| `st_izs` | `decimal(12,4)` | status |  |
| `st_izd` | `decimal(12,4)` | status |  |
| `dt_s` | `date` | date |  |
| `dt_p` | `date` | date |  |
| `sb_izs` | `decimal(12,4)` |  |  |
| `sb_izd` | `decimal(12,4)` |  |  |
| `kd_sti` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_sto` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (99), '104' (11), '108' (7), '107' (6), '105' (4), '106' (1) |
| `kd_zv` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `text` | `varchar(200)` |  |  |

## `ms_lab`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `dt_zak` | `date` | date |  |
| `st_zak` | `char(1)` | status | NULL (11) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (11) |
| `dt_lab` | `date` | date |  |
| `nm_st` | `int` | record number (internal PK/FK, auto-increment) | NULL (11) |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) | NULL (11) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (11) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (10), '3' (1) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | NULL (11) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_lb` | `decimal(12,4)` | quantity |  |
| `st_lb` | `decimal(12,4)` | status |  |
| `kl_s1` | `decimal(12,4)` | quantity |  |
| `kl_s2` | `decimal(12,4)` | quantity |  |
| `st_iz` | `char(1)` | status | NULL (11) |
| `dt_ob` | `date` | date |  |
| `text2` | `varchar(200)` |  |  |
| `pr_pr` | `int` | flag | NULL (11) |

## `ms_loc`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (12), '1' (1) |
| `nm_sr` | `int` | record number (internal PK/FK, auto-increment) | NULL (13) |
| `kd_lc` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (13) |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | NULL (13) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | NULL (10), '0' (3) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | NULL (9), '0' (2), '21' (1), '81' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `br_kod` | `varchar(20)` | barcode |  |
| `kol_lc` | `decimal(12,4)` | quantity |  |
| `kol_bx` | `decimal(12,4)` | quantity |  |
| `kol_ed` | `decimal(12,4)` | quantity |  |
| `pr_st` | `int` | flag | NULL (13) |

## `ms_lop`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `kd_lc` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (3) |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) | '8' (1), '11' (1), '12' (1) |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | '44' (3) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | '204' (3) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '21' (3) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kol_lc` | `decimal(12,4)` | quantity |  |
| `kol_bx` | `decimal(12,4)` | quantity |  |
| `kol_ed` | `decimal(12,4)` | quantity |  |
| `pr_st` | `int` | flag | NULL (3) |

## `ms_ntz`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1), '8' (1) |
| `pr_zp` | `char(1)` | flag | NULL (8) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `st_nt` | `char(1)` | status | NULL (8) |
| `dt_obs` | `date` | date |  |
| `dt_obe` | `date` | date |  |
| `text` | `varchar(200)` |  |  |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | NULL (8) |
| `pr_aa` | `int` | flag | NULL (8) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (8) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `nm_zpz` | `int` | record number (internal PK/FK, auto-increment) | NULL (8) |
| `textn` | `text` |  |  |

## `ms_obp` — Products tied to documents (BOM in manufacture)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1) |
| `nm_izm` | `int` | record number (internal PK/FK, auto-increment) | '2' (4), '1' (1) |
| `nm_zpd` | `int unsigned` | record number (internal PK/FK, auto-increment) | '4' (1), '19' (1), '23' (1), '29' (1), '55' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (5) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '7' (3), '2' (1), NULL (1) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '143' (3), '0' (1), '144' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_iz` | `decimal(12,4)` | quantity |  |
| `st_izs` | `decimal(12,4)` | status |  |
| `st_izd` | `decimal(12,4)` | status |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | NULL (4), '1' (1) |
| `pr_pr` | `int` | flag | NULL (5) |

## `ms_opr` — Document operation lines (goods/money movements)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (184) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '7' (167), '5' (8), '3' (5), '9' (3), '1' (1) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | '1' (173), '0' (11) |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | NULL (184) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (174), NULL (10) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (175), '922' (4), '83' (2), '542' (1), '86' (1), '679' (1) |
| `ou_sk` | `int` | "out" — source on transfer | NULL (184) |
| `nm_ka` | `int` | record number (internal PK/FK, auto-increment) | NULL (179), '3' (4), '2' (1) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (176), '0' (7), '1' (1) |
| `kd_opk` | `int` | code — foreign key into a reference table (spr*) | NULL (183), '2' (1) |
| `kd_dkk` | `varchar(15)` | code — foreign key into a reference table (spr*) |  |
| `dt_dkk` | `date` | date |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `kd_chk` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_md` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | NULL (177), '0' (6), '8' (1) |
| `kd_iz` | `int` | code — foreign key into a reference table (spr*) | '3757' (44), '3724' (32), '3802' (32), '3885' (32), NULL (24), '3835' (16), '4245' (4) |
| `kd_ds` | `int` | code — foreign key into a reference table (spr*) | NULL (177), '0' (7) |
| `kd_ig` | `int` | code — foreign key into a reference table (spr*) | NULL (177), '0' (7) |
| `nm_ser` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `br_kod` | `varchar(20)` | barcode |  |
| `ed_iz` | `varchar(5)` | unit of measure |  |
| `bs_iz` | `decimal(12,4)` | base value |  |
| `kol_op` | `decimal(12,4)` | quantity |  |
| `sm_op` | `decimal(12,4)` | amount (money) |  |
| `sm_opdl` | `decimal(12,4)` | amount (money) |  |
| `sm_op1` | `decimal(12,4)` | amount (money) |  |
| `sm_op1dl` | `decimal(12,4)` | amount (money) |  |
| `kol_op1` | `decimal(12,4)` | quantity |  |
| `pr_op` | `char(1)` | line movement direction: '+'=receiving, '-'=expenditure | '-' (169), '+' (10), NULL (5) |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `nm_zpd` | `int unsigned` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `nm_zpp` | `int` | record number (internal PK/FK, auto-increment) | NULL (184) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | NULL (175), '211' (1), '275' (1), '267' (1), '266' (1), '255' (1), '250' (1), '251' (1), '247' (1), '0' (1) |
| `nm_zpg` | `int` | record number (internal PK/FK, auto-increment) | NULL (184) |
| `nm_zpr` | `int` | record number (internal PK/FK, auto-increment) | NULL (177), '0' (2), '339' (1), '338' (1), '301' (1), '252' (1), '253' (1) |
| `nm_zpa` | `int` | record number (internal PK/FK, auto-increment) | NULL (184) |
| `pr_aa` | `int` | flag | NULL (172), '0' (12) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (174), '1' (10) |
| `dt_us` | `datetime` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `kd_go` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `sk_pd` | `int` |  | NULL (184) |
| `ou_pd` | `int` | "out" — source on transfer | NULL (184) |
| `ps_pd` | `int` |  | NULL (184) |
| `nm_kap` | `int` | record number (internal PK/FK, auto-increment) | NULL (183), '1' (1) |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `dt_ms` | `varchar(10)` | date |  |
| `nm_st` | `int` | record number (internal PK/FK, auto-increment) | NULL (184) |
| `pr_dis` | `int` | flag | NULL (184) |
| `nm_par` | `int` | record number (internal PK/FK, auto-increment) | NULL (184) |
| `pr_prd` | `int` | flag | NULL (177), '1' (7) |
| `pr_prz` | `int` | flag | NULL (184) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `pr_rzm` | `int` | flag | NULL (184) |
| `pr_rzs` | `int` | flag | NULL (184) |
| `pr_zp` | `int` | flag | NULL (184) |
| `pr_1` | `int` | in ms_opr (kd_op=5): POS receipt number (sprarm.nm_chk) | NULL (177), '1' (3), '3' (2), '4' (1), '5' (1) |
| `pr_2` | `int` | in ms_opr (kd_op=5): unix timestamp of the sale moment (for display) | NULL (177), '1784393440' (3), '1784394022' (2), '1784849721' (1), '1784851166' (1) |
| `dt_s` | `date` | date |  |
| `dt_p` | `date` | date |  |
| `kd_re` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `kd_lc` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `mark` | `tinyint` |  | NULL (184) |
| `textp` | `varchar(50)` |  |  |
| `kd_si` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `kd_so` | `int` | code — foreign key into a reference table (spr*) | NULL (184) |
| `dt_god` | `date` | date — Дата годности — снимок с партии на момент движения |  |
| `kd_prs` | `int` | code — foreign key into a reference table (spr*) | NULL (182), '0' (2) |

## `ms_opr_ver`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) |  |
| `ver_num` | `int` |  |  |
| `ver_name` | `varchar(100)` |  |  |
| `ver_date` | `datetime` |  |  |
| `ver_data` | `json` |  |  |
| `ver_total` | `decimal(12,4)` |  |  |

## `ms_ops` — Item movement between lots (receiving↔expenditure link)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | '0' (117), NULL (20) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '1' (107), NULL (20), '7' (10) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `kl_pr` | `decimal(12,4)` | quantity |  |
| `sm_pr` | `decimal(12,4)` | amount (money) |  |
| `sm_prdl` | `decimal(12,4)` | amount (money) |  |
| `kd_gs` | `int` | code — foreign key into a reference table (spr*) | NULL (137) |
| `kd_dg` | `int` | code — foreign key into a reference table (spr*) | NULL (137) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (137) |
| `kd_zv` | `int` | code — foreign key into a reference table (spr*) | NULL (137) |
| `vd_dg` | `int` |  | NULL (137) |
| `dt_gd` | `date` | date |  |
| `pr_gl` | `int` | flag | NULL (137) |
| `pr_st` | `int` | flag | NULL (137) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (137) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |

## `ms_ops1`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int` | record number (internal PK/FK, auto-increment), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_gs` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_dg` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_zv` | `int` | code — foreign key into a reference table (spr*) |  |
| `vd_dg` | `int` |  |  |
| `dt_gd` | `date` | date |  |
| `kl_pr` | `decimal(12,4)` | quantity |  |
| `sm_pr` | `decimal(12,4)` | amount (money) |  |
| `sm_prdl` | `decimal(12,4)` | amount (money) |  |
| `kl_re` | `decimal(12,4)` | quantity |  |
| `sm_zd` | `decimal(12,4)` | amount (money) |  |
| `sm_zddl` | `decimal(12,4)` | amount (money) |  |
| `st_grc` | `decimal(12,4)` | status |  |
| `st_grd` | `decimal(12,4)` | status |  |
| `sp_grc` | `decimal(12,4)` |  |  |
| `sp_grd` | `decimal(12,4)` |  |  |
| `pr_gl` | `int` | flag |  |
| `pr_pr` | `int` | flag |  |
| `text` | `varchar(100)` |  |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) |  |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `ops1` | `varchar(30)` |  |  |
| `ops2` | `varchar(30)` |  |  |
| `ops3` | `varchar(30)` |  |  |
| `ops4` | `varchar(30)` |  |  |
| `ops5` | `varchar(30)` |  |  |
| `rz1` | `int` |  |  |
| `rz2` | `int` |  |  |
| `rz3` | `int` |  |  |

## `ms_opv`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_md` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '8' (235), '13' (219), '12' (179), '9' (146), '11' (127), '0' (4) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kl_sv` | `int` | quantity | NULL (910) |
| `zn_svs` | `varchar(20)` |  |  |
| `zn_svf` | `varchar(20)` |  |  |
| `tp_zn` | `varchar(10)` | type |  |
| `tp_sv` | `varchar(10)` | type |  |
| `zn_pl` | `varchar(200)` |  |  |
| `nm_pl` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |

## `ms_opz` — Order lines (Orders, F3) — what was ordered

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `st_zak` | `char(1)` | status | NULL (15) |
| `nm_zpz` | `int` | record number (internal PK/FK, auto-increment) | NULL (10), '2' (2), '1' (2), '11' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (15) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (15) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | NULL (6), '143' (3), '144' (2), '145' (1), '130' (1), '146' (1), '13' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_zk` | `decimal(12,4)` | quantity |  |
| `st_zk` | `decimal(12,4)` | status |  |
| `kl_sk` | `decimal(12,4)` | quantity |  |
| `kl_ps` | `decimal(12,4)` | quantity |  |
| `st_iz` | `char(1)` | status | '1' (9), '2' (3), NULL (3) |
| `dt_ob` | `date` | date |  |
| `text` | `varchar(200)` |  |  |
| `pr_pr` | `int` | flag | '1' (9), '0' (5), NULL (1) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (7), '2' (5), '5' (2), '4' (1) |
| `dt_zak` | `date` | date |  |
| `kd_un` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |

## `ms_prj`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '2' (1), '3' (1), '5' (1), '6' (1), '7' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (5) |
| `nm_prj` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `dt_dks` | `date` | date |  |
| `dt_dke` | `date` | date |  |
| `st_prj` | `char(1)` | status | '1' (4), '0' (1) |
| `text` | `varchar(200)` |  |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (5) |
| `dt_us` | `date` | date |  |

## `ms_prjp` — Project lines (Projects, F4) — what we order from a supplier

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '3' (1), '4' (1), '5' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `nm_prj` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '143' (1), '146' (1), '163' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_zk` | `decimal(12,4)` | quantity |  |
| `kl_sk` | `decimal(12,4)` | quantity |  |
| `st_iz` | `char(1)` | status | '1' (3) |
| `text` | `varchar(200)` |  |  |
| `dt_zak` | `date` | date |  |

## `ms_prs`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zpp` | `int` | record number (internal PK/FK, auto-increment) | NULL (99) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (98), '1' (1) |
| `kd_prs` | `int` | code — foreign key into a reference table (spr*) | '8' (42), '5' (32), NULL (15), '10' (6), '1' (3), '9' (1) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | NULL (98), '1' (1) |
| `sm_sp` | `decimal(12,4)` | amount (money) |  |
| `sm_spdl` | `decimal(12,4)` | amount (money) |  |
| `dt_prs` | `date` | date |  |
| `pr_prs` | `int` | flag | NULL (99) |
| `kd_gs` | `int` | code — foreign key into a reference table (spr*) | NULL (99) |
| `kd_zv` | `int` | code — foreign key into a reference table (spr*) | NULL (99) |
| `dt_gd` | `date` | date |  |

## `ms_rab` — Personnel labor cost per document

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1) |
| `nm_zpd` | `int unsigned` | record number (internal PK/FK, auto-increment) | '51' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '1' (1) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | '3' (1) |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | '3' (1) |
| `kl_op` | `decimal(12,4)` | quantity |  |
| `pr_rab` | `int` | flag | NULL (1) |
| `text` | `varchar(100)` |  |  |

## `ms_res`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zpd` | `int` | record number (internal PK/FK, auto-increment) | '22' (32), '7' (7), '51' (3) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | NULL (42) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | NULL (42) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_rs` | `decimal(12,4)` | quantity |  |
| `kl_is` | `decimal(12,4)` | quantity |  |
| `tp_rs` | `int` | type | '1' (42) |
| `st_rs` | `int` | status | '0' (42) |
| `dt_rs` | `date` | date |  |
| `st_p` | `int` | status | '9' (39), NULL (3) |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | '1' (42) |

## `ms_ser`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '2' (1), '3' (1) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | '321' (2) |
| `nm_zpr` | `int` | record number (internal PK/FK, auto-increment) | '51' (2) |
| `nm_ser` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `nm_srp` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | '1' (2) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '20' (2) |

## `ms_sessions`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `token` | `char(64)` | primary key | (many distinct values — not a switch) |
| `user_id` | `int unsigned` |  | '1' (262), '2' (2) |
| `created_at` | `datetime` |  |  |
| `expires_at` | `datetime` |  |  |

## `ms_skl` — Stock on hand (item lots)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_zp` | `char(1)` | flag | '1' (53), '0' (2) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | '0' (48), NULL (4), '44' (1), '45' (1), '48' (1) |
| `nm_zpr` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (55) |
| `nm_sk` | `int unsigned` | record number (internal PK/FK, auto-increment) | '1' (51), '2' (4) |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '0' (37), NULL (11), '8' (7) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_md` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `br_kod` | `varchar(20)` | barcode |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | '0' (40), NULL (15) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '542' (32), '0' (7), '922' (5), '122' (3), '83' (2), '86' (2), '1' (2), '679' (1), '111' (1) |
| `ed_iz` | `varchar(5)` | unit of measure |  |
| `kd_ig` | `int` | code — foreign key into a reference table (spr*) | '0' (44), NULL (11) |
| `kd_ds` | `int` | code — foreign key into a reference table (spr*) | '0' (44), NULL (11) |
| `sm_tk` | `decimal(12,4)` | amount (money) |  |
| `sm_tkdl` | `decimal(12,4)` | amount (money) |  |
| `kol_tk` | `decimal(12,4)` | quantity |  |
| `kol_ms` | `decimal(12,4)` | quantity |  |
| `kol_rzm` | `decimal(12,4)` | quantity |  |
| `kol_rzs` | `decimal(12,4)` | quantity |  |
| `bs_iz` | `decimal(12,4)` | base value |  |
| `pr_aa` | `int` | flag | '0' (42), NULL (13) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (44), '1' (11) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `dt_prs` | `date` | date |  |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | '0' (37), NULL (11), '3' (7) |
| `ps_pd` | `int` |  | '0' (44), NULL (11) |
| `kl_pd` | `int` | quantity | NULL (55) |
| `pr_prz` | `int` | flag | NULL (55) |
| `nm_par` | `int` | record number (internal PK/FK, auto-increment) | '0' (44), NULL (11) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `kd_lc` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `kd_ss` | `int` | code — foreign key into a reference table (spr*) | NULL (55) |
| `dt_god` | `date` | date — Дата годности партии (expiry date) |  |

## `ms_skz`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_zp` | `char(1)` | flag | NULL (206) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `st_zak` | `char(1)` | status | '1' (206) |
| `nm_zpz` | `int` | record number (internal PK/FK, auto-increment) | '35' (54), '2' (44), '4' (44), '1' (32), '3' (32) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '748' (108), '814' (54), '760' (44) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_zk` | `decimal(12,4)` | quantity |  |
| `kl_sk` | `decimal(12,4)` | quantity |  |
| `kl_skz` | `decimal(12,4)` | quantity |  |
| `kl_ps` | `decimal(12,4)` | quantity |  |
| `dt_ob` | `date` | date |  |
| `text` | `varchar(200)` |  |  |
| `pr_aa` | `int` | flag | NULL (206) |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (206) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `kl_rs` | `decimal(12,4)` | quantity |  |
| `kl_rr` | `decimal(12,4)` | quantity |  |
| `textp` | `varchar(50)` |  |  |

## `ms_sum` — Extra document amounts: services/taxes/total (pr_sum)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `nm_zpd` | `int unsigned` | record number (internal PK/FK, auto-increment) | '213' (4), '225' (4), '7' (2), '22' (2), '20' (1), '51' (1), '55' (1), '169' (1), '171' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (17) |
| `dt_dk` | `date` | date |  |
| `kd_op` | `char(1)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation | '5' (8), '1' (5), NULL (4) |
| `kd_dk` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | NULL (17) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (9), '2' (4), '13' (4) |
| `pr_sum` | `int` | flag | '1' (12), '0' (5) |
| `sm_op` | `decimal(12,4)` | amount (money) |  |
| `sm_opdl` | `decimal(12,4)` | amount (money) |  |
| `pr_pr` | `int` | flag | NULL (17) |
| `kd_n1` | `int` | code — foreign key into a reference table (spr*) | '0' (8), '1' (4), '2' (4), NULL (1) |
| `kd_n2` | `int` | code — foreign key into a reference table (spr*) | NULL (9), '0' (8) |
| `dt_s` | `date` | date |  |
| `dt_p` | `date` | date |  |
| `kl_op` | `decimal(12,4)` | quantity |  |
| `st_op` | `decimal(12,4)` | status |  |
| `st_opdl` | `decimal(12,4)` | status |  |
| `nm_skz` | `int` | POS receipt number (not unique across the whole table — filter together with kd_op) | '1' (7), NULL (4), '3' (2), '4' (2), '5' (2) |
| `text` | `varchar(100)` |  |  |
| `text2` | `text` |  |  |

## `ms_zak`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (12) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `dt_dks` | `date` | date |  |
| `dt_dke` | `date` | date |  |
| `st_zak` | `char(1)` | status | '1' (10), '0' (2) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '748' (3), '95' (3), '90' (2), '760' (1), '84' (1), '814' (1), '770' (1) |
| `ou_ps` | `int` | "out" — source on transfer | '0' (6), NULL (6) |
| `text` | `varchar(200)` |  |  |
| `dt_ob` | `date` | date |  |
| `pr_us` | `int` | id of the user who processed/edited the record (FK → sprus) | NULL (6), '1' (3), '0' (3) |
| `dt_us` | `date` | date |  |
| `ch_us` | `varchar(10)` | changed by (audit) |  |
| `pr_aa` | `int` | flag | NULL (12) |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `tp_ops` | `int` | type | '2' (6), NULL (6) |
| `st_zks` | `decimal(12,4)` | status |  |
| `st_zkd` | `decimal(12,4)` | status |  |
| `op_zks` | `decimal(12,4)` |  |  |
| `op_zkd` | `decimal(12,4)` |  |  |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | NULL (9), '159' (1), '244' (1), '262' (1) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (6), '0' (5), '2' (1) |
| `tp_opq` | `int` | type | '3' (6), NULL (6) |
| `nm_zpq` | `int` | record number (internal PK/FK, auto-increment) | NULL (6), '158' (1), '242' (1), '207' (1), '245' (1), '253' (1), '254' (1) |
| `dt_quo` | `date` | date |  |
| `nm_quo` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `kr_kr` | `decimal(12,4)` |  |  |
| `kd_vl` | `int` | code — foreign key into a reference table (spr*) | NULL (11), '2' (1) |

## `ref_fields`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_fd` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '10' (1), '11' (1), '12' (1), '13' (1) |
| `nm_ob` | `int` | record number (internal PK/FK, auto-increment) | '200' (1), '201' (1), '202' (1), '203' (1), '210' (1), '211' (1), '212' (1), '213' (1) |
| `kd_tb` | `int` | code — foreign key into a reference table (spr*) | '1' (4), '2' (4) |
| `nm_fd` | `varchar(50)` | record number (internal PK/FK, auto-increment) |  |
| `im_fd` | `varchar(25)` | name/title |  |
| `tp_fd` | `varchar(20)` | type |  |
| `st_fd` | `int` | status | '1' (8) |

## `ref_tables`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_tb` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `nm_ob` | `int` | record number (internal PK/FK, auto-increment) | '100' (1), '101' (1), '102' (1), '103' (1) |
| `nm_tb` | `varchar(50)` | record number (internal PK/FK, auto-increment) |  |
| `im_tb` | `varchar(25)` | name/title |  |
| `kd_ml` | `int` | code — foreign key into a reference table (spr*) | '8' (2), '1' (1), '7' (1) |
| `st_tb` | `int` | status | '1' (4) |

## `reference_config` — Legacy universal reference config (see syspl)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `id` | `int` | primary key | (many distinct values — not a switch) |
| `ref_id` | `varchar(50)` | Unique reference ID (status, category, etc) |  |
| `ref_table` | `varchar(100)` | Database table name |  |
| `ref_title` | `varchar(200)` | Display title (Status, Category, etc) |  |
| `key_field` | `varchar(50)` | Primary key field name |  |
| `display_field` | `varchar(50)` | Field to display in list |  |
| `config` | `longtext` | Full config JSON: list_columns, record_fields, validation, etc |  |
| `allow_add` | `tinyint(1)` | Can add new records | '1' (46), '0' (8) |
| `allow_edit` | `tinyint(1)` | Can edit records | '1' (46), '0' (8) |
| `allow_delete` | `tinyint(1)` | Can delete records | '0' (54) |
| `has_notes` | `tinyint(1)` | Has notes tab | '0' (54) |
| `has_instructions` | `tinyint(1)` | Has instructions tab | '0' (54) |
| `created_at` | `timestamp` |  |  |
| `updated_at` | `timestamp` |  |  |

## `reference_files`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `file_id` | `int` | primary key |  |
| `ref_id` | `varchar(50)` | Reference ID (products, partners, etc) |  |
| `record_key` | `varchar(100)` | Record key/kod |  |
| `field_key` | `varchar(50)` | Field name (image, document, etc) |  |
| `file_path` | `varchar(255)` | Path to file on server |  |
| `file_name` | `varchar(100)` | Original file name |  |
| `file_type` | `varchar(50)` | File extension (jpg, pdf, etc) |  |
| `file_size` | `int` | File size in bytes |  |
| `image_width` | `int` | Image width in pixels |  |
| `image_height` | `int` | Image height in pixels |  |
| `file_order` | `int` | Order in sequence |  |
| `uploaded_at` | `timestamp` |  |  |
| `uploaded_by` | `varchar(50)` |  |  |

## `reference_notes`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `note_id` | `int` | primary key |  |
| `ref_id` | `varchar(50)` |  |  |
| `record_key` | `varchar(100)` |  |  |
| `note_text` | `longtext` |  |  |
| `created_by` | `varchar(50)` |  |  |
| `created_at` | `timestamp` |  |  |
| `updated_at` | `timestamp` |  |  |

## `sprarm` — Global system parameters (1 row)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_m` | `int` | record number (internal PK/FK, auto-increment), primary key | '1' (1) |
| `im_m` | `varchar(50)` | name/title |  |
| `ad_m` | `varchar(50)` | address |  |
| `in_m` | `varchar(20)` | extra identifier |  |
| `pr_bx` | `varchar(20)` | flag |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | '1' (1) |
| `dt_ot` | `date` | date |  |
| `dt_tk` | `date` | date |  |
| `dt_zk` | `date` | period close date (sprarm) — documents before this date cannot be edited |  |
| `ms_tk` | `int` |  | '29' (1) |
| `st_m` | `int` | status | '0' (1) |
| `kr_dol` | `decimal(12,4)` | exchange rate (local currency / USD) |  |
| `pr_aa` | `int` | flag | NULL (1) |
| `pr_lg` | `int` | flag | '0' (1) |
| `pr_cth` | `int` | flag | '1' (1) |
| `pr_izd` | `int` | flag | '1' (1) |
| `pr_rab` | `int` | flag | '1' (1) |
| `pr_sum` | `int` | flag | '1' (1) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '111' (1) |
| `kd_prd` | `int` | code — foreign key into a reference table (spr*) | '50' (1) |
| `kd_pri` | `int` | code — foreign key into a reference table (spr*) | '10' (1) |
| `kd_ras` | `int` | code — foreign key into a reference table (spr*) | '20' (1) |
| `kd_mov` | `int` | code — foreign key into a reference table (spr*) | '21' (1) |
| `kd_srv` | `int` | code — foreign key into a reference table (spr*) | '31' (1) |
| `kd_acc` | `int` | code — foreign key into a reference table (spr*) | '40' (1) |
| `kd_bnk` | `int` | code — foreign key into a reference table (spr*) | '30' (1) |
| `kd_ord` | `int` | code — foreign key into a reference table (spr*) | '41' (1) |
| `kd_mnf` | `int` | code — foreign key into a reference table (spr*) | '71' (1) |
| `kd_sto` | `int` | code — foreign key into a reference table (spr*) | '70' (1) |
| `kd_dsk` | `int` | code — foreign key into a reference table (spr*) | '90' (1) |
| `nm_opt` | `int` | record number (internal PK/FK, auto-increment) | '1' (1) |
| `nm_opw` | `int` | record number (internal PK/FK, auto-increment) | '2' (1) |
| `nm_opq` | `int` | record number (internal PK/FK, auto-increment) | '3' (1) |
| `nm_opp` | `int` | record number (internal PK/FK, auto-increment) | '2' (1) |
| `nm_opr` | `int` | record number (internal PK/FK, auto-increment) | '2' (1) |
| `tn_quo` | `int` |  | '20' (1) |
| `tn_wko` | `int` |  | NULL (1) |
| `ns_st` | `varchar(20)` |  |  |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | NULL (1) |
| `nm_opo` | `int` | record number (internal PK/FK, auto-increment) | '3' (1) |
| `tl_m` | `varchar(50)` | phone |  |
| `fx_m` | `varchar(50)` |  |  |
| `pst_m` | `varchar(20)` |  |  |
| `kd_pos` | `int` | default operation code for a POS sale (FK → sprchk.pr_ch) — default sprchk.pr_ch used by POS when creating ms_dok (Sale operation) | '51' (1) |
| `nm_chk` | `int unsigned` | running POS receipt counter (sprarm) — last issued number — последний выданный сквозной номер чека POS | '5' (1) |

## `sprbar`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `nm_bl` | `int` | record number (internal PK/FK, auto-increment) |  |
| `nm_sbl` | `int` | record number (internal PK/FK, auto-increment) |  |
| `kd_pl` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `im_pl` | `varchar(30)` | name/title |  |
| `kd_pl2` | `varchar(10)` | code — foreign key into a reference table (spr*) |  |
| `im_pl2` | `varchar(30)` | name/title |  |
| `pr_poz` | `int` | flag |  |

## `sprch`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1) |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | '40' (1) |
| `kd_pr` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `im_pr` | `varchar(50)` | name/title |  |
| `im_pr2` | `varchar(50)` | name/title |  |
| `nm_zps` | `int` | record number (internal PK/FK, auto-increment) | NULL (1) |
| `kd_zp` | `int` | code — foreign key into a reference table (spr*) | '0' (1) |
| `kd_chd` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `kd_chk` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `pr_sm` | `int` | flag | NULL (1) |
| `opr_ch` | `varchar(80)` |  |  |
| `sb_chd` | `int` |  | NULL (1) |
| `sb_chk` | `int` |  | NULL (1) |

## `sprchd`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ch` | `int` | code — foreign key into a reference table (spr*), primary key |  |
| `im_ch` | `varchar(50)` | name/title |  |
| `im_ch2` | `varchar(50)` | name/title |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `dt_os` | `date` | date |  |
| `sm_os` | `decimal(12,4)` | amount (money) |  |
| `sm_osd` | `decimal(12,4)` | amount (money) |  |
| `sb_ch` | `int` |  |  |

## `sprchk` — Operations reference (document kinds)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix, primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (10), '1' (2) |
| `im_ch` | `varchar(50)` | name/title |  |
| `im_ch2` | `varchar(50)` | name/title |  |
| `im_dk` | `varchar(20)` | name/title |  |
| `im_dk2` | `varchar(20)` | name/title |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `sb_ch` | `int` |  | NULL (12) |
| `st_ch` | `int` | status | NULL (12) |
| `nm_dok` | `int` | record number (internal PK/FK, auto-increment) | NULL (11), '6038' (1) |
| `tp_opr` | `char(1)` | type | '2' (2), '3' (2), '4' (2), '5' (2), '7' (2), '1' (1), '9' (1) |
| `kd_go` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `pr_knk` | `int` | flag | NULL (12) |
| `kd_kon` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `kd_kons` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `pr_prd` | `int` | flag | '0' (8), '1' (3), NULL (1) |
| `pr_prz` | `int` | flag | '0' (10), NULL (1), '1' (1) |
| `pr_zpp` | `int` | flag | '0' (10), '1' (1), NULL (1) |
| `kd_n1` | `int` | code — foreign key into a reference table (spr*) | NULL (11), '1' (1) |
| `kd_n2` | `int` | code — foreign key into a reference table (spr*) | NULL (11), '2' (1) |
| `kd_n3` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `kd_in` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `kd_ou` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `kd_ks` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `dos_ch` | `varchar(10)` |  |  |
| `text` | `varchar(200)` |  |  |
| `in_ops` | `int` | extra identifier | (many distinct values — not a switch) |
| `tp_ops` | `int` | type | NULL (12) |
| `kd_si` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |
| `kd_so` | `int` | code — foreign key into a reference table (spr*) | NULL (12) |

## `sprctl`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ctl` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1) |
| `kd_op` | `varchar(2)` | document type: 1=receiving, 2=expenditure/transfer, 3=cash/bank, 4=order, 5=selling, 7=manufacture/correction, 9=discount/revaluation |  |
| `im_ctl` | `varchar(100)` | name/title |  |
| `fn_name` | `varchar(100)` |  |  |
| `pr_akt` | `tinyint` | flag | '1' (2) |

## `sprdg` — Contracts reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_dg` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (2) |
| `im_dg` | `varchar(50)` | name/title |  |
| `im_dg2` | `varchar(50)` | name/title |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '748' (1), '843' (1) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `nm_dg` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `dt_dg` | `date` | date |  |
| `pr_dg` | `int` | flag | NULL (2) |

## `sprdis` — Discounts/price lists reference (header)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `kd_dis1` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_dis2` | `int` | code — foreign key into a reference table (spr*) |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `kd_zp` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) |  |
| `kd_rs` | `int` | code — foreign key into a reference table (spr*) |  |
| `pr_dis` | `int` | flag |  |

## `sprdok`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_dk` | `int unsigned` | code — foreign key into a reference table (spr*), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_dk` | `varchar(50)` | name/title |  |
| `im_dk2` | `varchar(50)` | name/title |  |
| `tp_dk` | `int` | type |  |
| `tx_dk` | `varchar(250)` |  |  |
| `tx_dk2` | `varchar(250)` |  |  |

## `sprds` — Price lists reference (header)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ds` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '4' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | '1' (2), NULL (1) |
| `im_ds` | `varchar(50)` | name/title |  |
| `im_ds2` | `varchar(50)` | name/title |  |
| `dt_from` | `date` | date |  |
| `dt_to` | `date` | date |  |
| `pr_skd` | `decimal(6,2)` | flag |  |

## `sprev` — Event generation rules (stock thresholds etc.)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (4) |
| `nm_ev` | `int` | record number (internal PK/FK, auto-increment) | NULL (3), '0' (1) |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '748' (1), '746' (1), NULL (1), '116' (1) |
| `nm_zak` | `varchar(15)` | record number (internal PK/FK, auto-increment) |  |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | '10' (3), NULL (1) |
| `kd_opk` | `int` | code — foreign key into a reference table (spr*) | '0' (3), NULL (1) |
| `pe_ev` | `varchar(50)` |  |  |
| `dt_st` | `date` | date |  |
| `dt_en` | `date` | date |  |
| `dt_ev` | `date` | date |  |
| `dt_el` | `date` | date |  |
| `kl_dn` | `int` | quantity | '0' (3), NULL (1) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '0' (3), NULL (1) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `kl_op` | `decimal(12,4)` | quantity |  |
| `sm_op` | `decimal(12,4)` | amount (money) |  |
| `pr_ev` | `int` | flag | '0' (4) |
| `st_ev` | `int` | status | '0' (3), NULL (1) |
| `dt_ob` | `date` | date |  |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | '1' (3), NULL (1) |
| `kd_s` | `int` | code — foreign key into a reference table (spr*) | '9' (3), NULL (1) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | NULL (4) |

## `sprgo`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_go` | `int unsigned` | code — foreign key into a reference table (spr*), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_go` | `varchar(50)` | name/title |  |
| `im_go2` | `varchar(50)` | name/title |  |

## `sprgs`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_gs` | `int unsigned` | code — foreign key into a reference table (spr*), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_gs` | `varchar(50)` | name/title |  |
| `im_gs2` | `varchar(50)` | name/title |  |
| `pr_gs` | `int` | flag |  |

## `sprig` — Item groups reference (for reporting)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ig` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (2) |
| `im_ig` | `varchar(50)` | name/title |  |
| `im_ig2` | `varchar(50)` | name/title |  |

## `sprim` — Items reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_im` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (121) |
| `im_tb` | `varchar(70)` | name/title |  |
| `im_tb2` | `varchar(70)` | name/title |  |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '8' (93), '13' (8), '12' (6), NULL (5), '9' (4), '11' (4), '10' (1) |
| `kd_ds` | `int` | code — foreign key into a reference table (spr*) | '0' (113), NULL (8) |
| `kd_ig` | `int` | code — foreign key into a reference table (spr*) | '0' (113), NULL (8) |
| `kl_ed` | `decimal(12,4)` | quantity |  |
| `im_vd` | `varchar(20)` | name/title |  |
| `kl_os` | `decimal(12,4)` | quantity |  |
| `tp_ops` | `int` | type | NULL (84), '0' (33), '1' (4) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_md` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `br_kod` | `varchar(20)` | barcode |  |
| `tx_op` | `text` |  |  |
| `kd_n1` | `int` | code — foreign key into a reference table (spr*) | NULL (84), '0' (37) |
| `kd_n2` | `int` | code — foreign key into a reference table (spr*) | NULL (84), '0' (37) |
| `kd_n3` | `int` | code — foreign key into a reference table (spr*) | NULL (121) |
| `vd_op` | `blob` |  |  |

## `spriz` — Products reference (BOM/spec header)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '11' (1), '14' (1), '15' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (5) |
| `nm_sk` | `int` | record number (internal PK/FK, auto-increment) | '1' (4), NULL (1) |
| `kd_mu` | `int` | code — foreign key into a reference table (spr*) | '1' (4), NULL (1) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '144' (1), '143' (1), '146' (1), '145' (1), '163' (1) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `km_iz` | `varchar(50)` |  |  |
| `st_izs` | `decimal(12,4)` | status |  |
| `st_izd` | `decimal(12,4)` | status |  |
| `pr_bl` | `int` | flag | NULL (5) |
| `sb_izs` | `decimal(12,4)` |  |  |
| `sb_izd` | `decimal(12,4)` |  |  |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '1' (4), NULL (1) |
| `kl_bl` | `decimal(12,4)` | quantity |  |

## `sprka` — Bank/cash accounts reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_ka` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `im_ka` | `varchar(50)` | name/title |  |
| `im_ka2` | `varchar(50)` | name/title |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | '0' (2), '1000000' (1) |
| `sb_ch` | `int` |  | NULL (3) |
| `pr_ka` | `int` | flag | NULL (3) |
| `dt_os` | `date` | date |  |
| `os_sm` | `decimal(12,4)` |  |  |
| `os_dl` | `decimal(12,4)` |  |  |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | '0' (3) |
| `nm_ras` | `int` | record number (internal PK/FK, auto-increment) | NULL (3) |
| `nm_pri` | `int` | record number (internal PK/FK, auto-increment) | NULL (3) |

## `sprkl` — Individuals reference (customer contacts)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_kl` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1), '8' (1), '9' (1), '10' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (10) |
| `im_kl` | `varchar(50)` | name/title |  |
| `im_kl2` | `varchar(50)` | name/title |  |
| `ps_kl` | `varchar(20)` |  |  |
| `ad_kl` | `varchar(100)` | address |  |
| `ad_kl2` | `varchar(100)` | address |  |
| `kd_nl` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `tl_kl` | `varchar(20)` | phone |  |
| `pr_kl` | `int` | flag | '0' (10) |
| `dt_os` | `date` | date |  |
| `sm_os` | `decimal(12,4)` | amount (money) |  |
| `sm_osd` | `decimal(12,4)` | amount (money) |  |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | '1' (5), '0' (5) |
| `fx_kl` | `varchar(20)` |  |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '122' (2), '86' (1), '922' (1), '684' (1), '682' (1), '1042' (1), '162' (1), '1049' (1), '1050' (1) |
| `eml_kl` | `varchar(50)` |  |  |

## `sprkn`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_kon` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1) |
| `im_kon` | `varchar(50)` | name/title |  |
| `im_kon2` | `varchar(50)` | name/title |  |
| `dt_kon` | `date` | date |  |
| `pr_kon` | `int` | flag | NULL (1) |

## `sprkon`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '4' (1), '5' (1) |
| `kd_kon` | `int` | code — foreign key into a reference table (spr*) | '3' (2) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (2) |
| `nm_kon` | `int` | record number (internal PK/FK, auto-increment) | '1' (1), '2' (1) |
| `kd_prg` | `int` | code — foreign key into a reference table (spr*) | '1' (1), '8' (1) |
| `pr_kon` | `int` | flag | NULL (2) |

## `sprkr`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '2' (1) |
| `in_vl` | `varchar(50)` | extra identifier |  |
| `in_vl2` | `varchar(50)` | extra identifier |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1) |
| `dt_kr` | `date` | date |  |
| `kd_vl` | `int` | code — foreign key into a reference table (spr*) | NULL (1) |
| `kr_vls` | `decimal(12,4)` |  |  |
| `kr_vln` | `decimal(12,4)` |  |  |
| `kr_raz` | `decimal(12,4)` |  |  |

## `sprlab`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (11) |
| `nm_st` | `int` | record number (internal PK/FK, auto-increment) | NULL (11) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | NULL (11) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | NULL (11) |
| `kd_st` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kl_lb` | `decimal(12,4)` | quantity |  |
| `st_lb` | `decimal(12,4)` | status |  |
| `kl_s1` | `decimal(12,4)` | quantity |  |
| `kl_s2` | `decimal(12,4)` | quantity |  |
| `text2` | `varchar(200)` |  |  |
| `pr_pr` | `int` | flag | NULL (11) |

## `sprlg` — Markets reference (lg) — NOT language, sales market

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `lgk` | `varchar(50)` |  |  |
| `lg1` | `varchar(50)` |  |  |
| `lg2` | `varchar(50)` |  |  |

## `sprmod`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `kd_md` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) |  |

## `sprmu` — Units of measure reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_mu` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `im_mu` | `varchar(50)` | name/title |  |
| `im_mu2` | `varchar(50)` | name/title |  |
| `pr_mu` | `int` | flag | NULL (3) |

## `sprnl` — Tax rates reference, with effective periods

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_nl` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1) |
| `kd_nl` | `int` | code — foreign key into a reference table (spr*) | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1) |
| `dt_from` | `date` | date |  |
| `dt_to` | `date` | date |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (7) |
| `im_nl` | `varchar(50)` | name/title |  |
| `im_nl2` | `varchar(50)` | name/title |  |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (7) |
| `pr_nl` | `decimal(8,3)` | flag |  |
| `pr_pr` | `int` | flag | NULL (7) |
| `tp_ur` | `int` | tax calc level: 0=per line, 1=for the whole document (sprnl) | '0' (7) |
| `nm_prd` | `int` | tax apply order relative to others (sprnl) | '2' (4), '1' (3) |
| `kd_baz` | `int` | tax base: 0=on the original amount, 1=on amount+taxes with a lower nm_prd (sprnl) | '0' (6), '1' (1) |

## `sprnom`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1) |
| `im_nab` | `char(10)` | name/title | 'OPS' (1) |
| `nm_zpt` | `int` | record number (internal PK/FK, auto-increment) | '264' (1) |

## `spropk`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_opk` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (4) |
| `im_op` | `varchar(50)` | name/title |  |
| `im_op2` | `varchar(50)` | name/title |  |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | '0' (2), '10' (1), NULL (1) |
| `sb_ch` | `int` |  | NULL (4) |
| `kd_go` | `int` | code — foreign key into a reference table (spr*) | NULL (2), '0' (2) |
| `pr_opz` | `int` | flag | NULL (4) |

## `spropl`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_opl` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (4) |
| `im_opl` | `varchar(50)` | name/title |  |
| `im_opl2` | `varchar(50)` | name/title |  |
| `kl_dn` | `int` | quantity | NULL (4) |
| `pr_dk` | `int` | flag | NULL (4) |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) | NULL (4) |
| `pr_ds` | `int` | flag | NULL (4) |

## `sprops` — Operation description templates reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `tp_ops` | `int` | type | '2' (23), '3' (9) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (32) |
| `nm_pl` | `int` | record number (internal PK/FK, auto-increment) | (many distinct values — not a switch) |
| `kd_tg` | `int` | code — foreign key into a reference table (spr*) | '8' (8), '13' (8), '9' (6), '12' (6), '11' (4) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | (many distinct values — not a switch) |
| `tp_zn` | `varchar(10)` | type |  |
| `tp_sv` | `varchar(10)` | type |  |
| `ft_pl` | `varchar(200)` |  |  |
| `kl_sv` | `int` | quantity | NULL (32) |
| `zn_svs` | `varchar(20)` |  |  |
| `zn_svf` | `varchar(20)` |  |  |

## `sprpd` — Departments reference (storage cells/divisions)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_pd` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `im_pd` | `varchar(50)` | name/title |  |
| `im_pd2` | `varchar(50)` | name/title |  |
| `tp_pd` | `char(1)` | type — 1=Person, 2=Warehouse | NULL (3) |

## `sprprb`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_prb` | `int` | code — foreign key into a reference table (spr*), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_prb` | `varchar(50)` | name/title |  |
| `im_prb2` | `varchar(50)` | name/title |  |
| `pr_prb` | `int` | flag |  |

## `sprprg`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_prg` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1), '6' (1), '7' (1), '8' (1), '9' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (9) |
| `im_prg` | `varchar(50)` | name/title |  |
| `im_prg2` | `varchar(50)` | name/title |  |
| `pr_prg` | `int` | flag | NULL (9) |

## `sprprs`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_prs` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1), '4' (1), '5' (1), '7' (1), '8' (1), '9' (1), '10' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (8) |
| `im_prs` | `varchar(50)` | name/title |  |
| `im_prs2` | `varchar(50)` | name/title |  |
| `kd_ps` | `int` | code — foreign key into a reference table (spr*) | '103' (1), '96' (1), '764' (1), '979' (1), '84' (1), '542' (1), '115' (1), '922' (1) |
| `dt_prs` | `date` | date |  |
| `pr_prs` | `int` | flag | NULL (8) |

## `sprps` — Partners reference (suppliers/customers)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ps` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (969), '1' (2) |
| `im_ps` | `varchar(50)` | name/title |  |
| `im_ps2` | `varchar(50)` | name/title |  |
| `ad_ps` | `varchar(50)` | address |  |
| `ad_ps2` | `varchar(50)` | address |  |
| `in_ps` | `varchar(15)` | extra identifier |  |
| `tl_ps` | `varchar(20)` | phone |  |
| `tl_fx` | `varchar(20)` | phone |  |
| `kn_ps` | `varchar(20)` |  |  |
| `kd_psf` | `varchar(20)` | code — foreign key into a reference table (spr*) |  |
| `kd_opl` | `int` | code — foreign key into a reference table (spr*) | NULL (971) |
| `dt_os` | `date` | date |  |
| `sm_os` | `decimal(12,4)` | amount (money) |  |
| `sm_osd` | `decimal(12,4)` | amount (money) |  |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | NULL (964), '1' (4), '0' (3) |
| `bnk_ps` | `varchar(50)` |  |  |
| `kdb_ps` | `varchar(20)` |  |  |
| `chb_ps` | `varchar(20)` |  |  |
| `inn_ps` | `varchar(20)` |  |  |
| `par_ps` | `varchar(20)` |  |  |
| `bop_ps` | `varchar(50)` |  |  |
| `otb_ps` | `varchar(50)` |  |  |
| `kd_dis` | `int` | code — foreign key into a reference table (spr*) | NULL (971) |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | NULL (971) |
| `sb_ch` | `int` |  | NULL (971) |
| `con_ps` | `varchar(20)` |  |  |
| `sta_ps` | `varchar(20)` |  |  |
| `eml_ps` | `varchar(50)` |  |  |
| `fx_kl` | `varchar(20)` |  |  |
| `txi_op` | `text` |  |  |
| `txn_op` | `text` |  |  |
| `sh_ps` | `varchar(50)` |  |  |
| `pr_iso` | `int` | flag | NULL (968), '0' (3) |

## `sprrek`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `tx_rk` | `text` |  |  |
| `vd_rk` | `blob` |  |  |
| `pr_rk` | `int` | flag |  |

## `sprsds`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `dt_sks` | `date` | date |  |
| `dt_skd` | `date` | date |  |
| `st_sds` | `int` | status |  |
| `kd_zp` | `int` | code — foreign key into a reference table (spr*) |  |
| `bs_s1` | `decimal(12,4)` | base value |  |
| `bs_s2` | `decimal(12,4)` | base value |  |
| `sm_d1` | `decimal(12,4)` | amount (money) |  |
| `sm_d2` | `decimal(12,4)` | amount (money) |  |
| `sm_s1` | `decimal(12,4)` | amount (money) |  |
| `sm_s2` | `decimal(12,4)` | amount (money) |  |
| `sm_skd` | `decimal(12,4)` | amount (money) |  |

## `sprser`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1) |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) | '321' (2), '999' (1) |
| `nm_zpr` | `int` | record number (internal PK/FK, auto-increment) | '51' (2), '1' (1) |
| `nm_ser` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `nm_srp` | `varchar(30)` | record number (internal PK/FK, auto-increment) |  |
| `st_dk` | `char(1)` | document status: 1=draft (not processed), 0=processed | '0' (2), '1' (1) |
| `kd_im` | `int` | code — foreign key into a reference table (spr*) | '20' (2), '1' (1) |

## `sprset`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1), '3' (1), '4' (1), '5' (1) |
| `st_s` | `int` | status | '9' (5) |
| `st_p` | `int` | status | '1' (2), '2' (2), '5' (1) |
| `kd_p` | `int` | code — foreign key into a reference table (spr*) | '1' (5) |
| `kd_pf` | `int` | code — foreign key into a reference table (spr*) | '0' (5) |
| `st_rl` | `varchar(200)` | status |  |
| `st_tp` | `varchar(20)` | status |  |
| `st_fr` | `varchar(50)` | status |  |
| `st_ft` | `varchar(20)` | status |  |

## `sprsk` — Warehouses reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_sk` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key | '1' (1), '2' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (2) |
| `im_sk` | `varchar(50)` | name/title |  |
| `im_sk2` | `varchar(50)` | name/title |  |
| `st_sk` | `int` | status | NULL (2) |
| `dt_os` | `date` | date |  |
| `os_sm` | `decimal(12,4)` |  |  |
| `os_dl` | `decimal(12,4)` |  |  |
| `kd_kl` | `int` | code — foreign key into a reference table (spr*) | '0' (2) |
| `kd_pd` | `int` | code — foreign key into a reference table (spr*) | '3' (2) |
| `dos_sk` | `varchar(10)` |  |  |
| `dt_zk` | `date` | period close date (sprarm) — documents before this date cannot be edited |  |

## `sprskd`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_skd` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1) |
| `dt_sks` | `date` | date |  |
| `dt_skd` | `date` | date |  |
| `st_skd` | `int` | status | NULL (1) |
| `kd_zp` | `int` | code — foreign key into a reference table (spr*) | '2' (1) |
| `sm_skd` | `decimal(12,4)` | amount (money) |  |
| `sp_grc` | `decimal(12,4)` |  |  |
| `sp_grd` | `decimal(12,4)` |  |  |
| `sm_grc` | `decimal(12,4)` | amount (money) |  |
| `sm_grd` | `decimal(12,4)` | amount (money) |  |

## `sprsm` — Extra-amount kinds reference (services/taxes/total)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_sm` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (25) |
| `im_sm` | `varchar(50)` | name/title |  |
| `im_sm2` | `varchar(50)` | name/title |  |
| `pr_sm` | `int` | flag | '0' (12), '2' (12), '1' (1) |
| `kd_ch` | `int` | code — foreign key into a reference table (spr*) | '0' (25) |
| `kd_n1` | `int` | code — foreign key into a reference table (spr*) | '0' (25) |
| `kd_n2` | `int` | code — foreign key into a reference table (spr*) | '0' (25) |
| `kd_n3` | `int` | code — foreign key into a reference table (spr*) | NULL (25) |
| `sb_ch` | `int` |  | NULL (25) |

## `sprst` — Item states/categories reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_ss` | `int unsigned` | code — foreign key into a reference table (spr*), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_ss` | `varchar(50)` | name/title |  |
| `im_ss2` | `varchar(50)` | name/title |  |

## `sprtg` — Item tax groups reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_tg` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (13) |
| `im_tg` | `varchar(50)` | name/title |  |
| `im_tg2` | `varchar(50)` | name/title |  |
| `kd_n1` | `int` | code — foreign key into a reference table (spr*) | '1' (6), '0' (5), '6' (1), '7' (1) |
| `kd_n2` | `int` | code — foreign key into a reference table (spr*) | '0' (5), NULL (3), '2' (2), '3' (1), '4' (1), '5' (1) |
| `kd_n3` | `int` | code — foreign key into a reference table (spr*) | NULL (13) |
| `pr_nl` | `int` | flag | NULL (13) |
| `kd_tr` | `int` | code — foreign key into a reference table (spr*) | NULL (8), '0' (5) |

## `sprtop`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `tp_ops` | `int` | type, primary key | '1' (1), '2' (1), '3' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (3) |
| `im_ops` | `varchar(50)` | name/title |  |
| `im_ops2` | `varchar(50)` | name/title |  |

## `sprtr`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `im_tr` | `varchar(255)` | name/title |  |
| `im_tr2` | `varchar(255)` | name/title |  |
| `im_tr3` | `varchar(255)` | name/title |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (1031) |

## `sprus` — System users reference

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_p` | `int` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | 'Y' (2) |
| `pr_p` | `varchar(255)` | flag |  |
| `im_p` | `varchar(25)` | name/title |  |
| `im_p2` | `varchar(25)` | name/title |  |
| `st_p` | `int` | status | '9' (1), '1' (1) |
| `dos_sk` | `varchar(10)` |  |  |
| `dos_ch` | `varchar(10)` |  |  |
| `dos_ss` | `varchar(10)` |  |  |
| `kd_lg` | `int` | code — foreign key into a reference table (spr*) | '1' (2) |

## `sprusl`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_zp` | `int unsigned` | record number (internal PK/FK, auto-increment), primary key |  |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active |  |
| `im_usl` | `varchar(50)` | name/title |  |
| `im_usl2` | `varchar(50)` | name/title |  |
| `kd_sm` | `int` | code — foreign key into a reference table (spr*) |  |
| `st_usl` | `decimal(12,4)` | status |  |
| `tp_ops` | `int` | type |  |
| `nm_zpo` | `int` | record number (internal PK/FK, auto-increment) |  |
| `pr_usl` | `int` | flag |  |

## `sprzp`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_zp` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | '1' (1), '2' (1) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (2) |
| `im_zp` | `varchar(50)` | name/title |  |
| `im_zp2` | `varchar(50)` | name/title |  |
| `tx_zp` | `text` |  |  |
| `op_zp` | `text` |  |  |
| `pr_zp` | `int` | flag | NULL (2) |
| `rr_zp` | `varchar(40)` |  |  |

## `sprzv`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_zv` | `int unsigned` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (24) |
| `im_zv` | `varchar(50)` | name/title |  |
| `im_zv2` | `varchar(50)` | name/title |  |
| `pr_zv` | `int` | flag | NULL (24) |

## `sys_field_ref` — "field → reference" links for the universal editor

| Field | Type | Meaning | Values |
|---|---|---|---|
| `id` | `int` | primary key | (many distinct values — not a switch) |
| `field_name` | `varchar(50)` | имя поля в исходной записи (kd_tg, ou_ps) |  |
| `ref_table` | `varchar(50)` | справочник (sprtg, sprps) |  |
| `ref_key` | `varchar(50)` | поле ключа в справочнике (kd_tg, kd_ps) |  |
| `ref_display` | `varchar(50)` | поле расшифровки в справочнике (im_tg, im_ps) |  |

## `sysfl`

| Field | Type | Meaning | Values |
|---|---|---|---|
| `nm_fl` | `int` | record number (internal PK/FK, auto-increment), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (52) |
| `im_fe` | `varchar(10)` | name/title |  |
| `im_fl` | `varchar(50)` | name/title |  |
| `im_fl2` | `varchar(50)` | name/title |  |
| `ds_fl` | `varchar(10)` |  |  |

## `syspl` — Field metadata for the universal reference editor

| Field | Type | Meaning | Values |
|---|---|---|---|
| `id` | `int` | primary key — Уникальный ID | (many distinct values — not a switch) |
| `ref_code` | `varchar(50)` | Код справочника (im_fe из sysfl) |  |
| `field_code` | `varchar(50)` | Код поля |  |
| `field_name` | `varchar(255)` | Имя поля |  |
| `field_type` | `varchar(30)` | Тип: text, number, date, reference, bool |  |
| `field_format` | `varchar(100)` | Формат/маска |  |
| `ref_link` | `varchar(50)` | Ссылка на другой справочник |  |
| `required` | `tinyint(1)` | Обязательное заполнение | '0' (591), '1' (14) |
| `description` | `text` | Описание поля |  |
| `sort_order` | `int` | Порядок отображения | (many distinct values — not a switch) |
| `deleted` | `tinyint(1)` | Удалено | '0' (600), '1' (5) |
| `created_at` | `timestamp` |  |  |
| `updated_at` | `timestamp` |  |  |
| `readonly` | `tinyint(1)` |  | '0' (604), '1' (1) |

## `sysprn` — Printed reports registry (Reports F5)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_prn` | `int` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `pr_dl` | `char(1)` | soft-delete flag: 1=deleted, NULL/other=active | NULL (89), '1' (4) |
| `tp_prn` | `int` | type | '10' (26), '2' (24), '3' (18), '5' (7), '7' (7), '6' (5), '8' (4), '11' (2) |
| `im_prn` | `varchar(50)` | name/title |  |
| `im_prn2` | `varchar(50)` | name/title |  |
| `pr_prn` | `varchar(20)` | flag |  |
| `st_prn` | `int` | status | '0' (92), '1' (1) |
| `nm_dok` | `int` | record number (internal PK/FK, auto-increment) | '0' (39), NULL (26), '1' (6), '2' (6), '4' (6), '7' (6), '9' (1), '3' (1), '99' (1), '5' (1) |
| `pr_ch` | `int` | operation code (FK → sprchk.pr_ch), NOT a flag despite the pr_ prefix | NULL (88), '71' (3), '70' (2) |
| `excl_pr_ch` | `int` |  | NULL (93) |
| `ns_prn` | `varchar(40)` |  |  |
| `php_path` | `varchar(200)` |  |  |
| `excl_nm_dok` | `int` |  | NULL (92), '9' (1) |

## `sysprn_params` — Printed report parameters (dates/radio/combo etc.)

| Field | Type | Meaning | Values |
|---|---|---|---|
| `kd_prn` | `int` | code — foreign key into a reference table (spr*), primary key | (many distinct values — not a switch) |
| `param_key` | `varchar(30)` | primary key |  |
| `label` | `varchar(50)` |  |  |
| `param_type` | `varchar(20)` |  |  |
| `param_group` | `varchar(30)` |  |  |
| `ref_table` | `varchar(30)` |  |  |
| `ref_code` | `varchar(30)` |  |  |
| `ref_name` | `varchar(30)` |  |  |
| `options_json` | `varchar(500)` |  |  |
| `default_val` | `varchar(50)` |  |  |
| `ord` | `int` |  | '1' (66), '2' (48), '3' (19), '4' (12), '0' (8), '5' (4), '6' (3), '7' (3), '8' (2), '9' (1) |
| `required` | `int` |  | NULL (115), '0' (28), '1' (23) |

