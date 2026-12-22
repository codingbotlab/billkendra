# PIMS Irrigation Records Database

यह PIMS का पहला स्थानीय Database build है। मूल spreadsheets को बदले बिना archive और structured records बनाए गए हैं।

## Files
- database/PIMS_Irrigation_Records.sqlite — SQLite database with raw source archive, normalized record tables and summary views.
- database/PIMS_Schema.sql — SQL schema for PostgreSQL/SQLite migration planning.
- audit/PIMS_Database_Audit.md — import counts, totals and unresolved data-quality notes.
- source_backup/ — original workbook copies.

## Main tables
- chukis, canals, kulavas, villages
- irrigation_records (CCA, PPA-K, PPA-R)
- irrigation_yearly_details (1425–1432 K/R Tod-Dal)
- rojnamcha, staff_roster, menu_items
- source_workbooks, source_sheets, source_rows (full source-sheet archive)
- audit_issues
- record_kulava_links, record_village_links

## Summary views
- v_chuki_summary
- v_canal_summary
- v_kulava_summary
- v_village_summary

## Data totals imported from main workbook
- 63 CCA/PPA records
- CCA 1,615 ha; PPA-K 510 ha; PPA-R 614 ha
- 108 Kulava master records
- 33 roster canal records
- 504 seasonal detail rows (8 seasons x 63 records)
- 4 Rojnamcha entries
- All non-empty rows/formulas from 23 sheets across 4 workbooks archived.

## Important
1. This database is currently local on the user's PC at D:\PIMS. It is not yet a live cloud database.
2. No existing spreadsheet was overwritten or deleted.
3. The 16 village list entries have missing district/tehsil fields and remain marked for verification.
4. The photo-transcribed filled register contains unreadable columns 12–44. It is archived raw and not merged into official records.
5. The supplementary Canal Master register is archived separately and must be reconciled with roster before selecting the final authoritative canal master.
6. The Pansal sheet is empty but retained in raw archive.
7. Cloud deployment to Supabase/PostgreSQL requires an approved project/account configuration and secure credentials.

## Open the database
Use DB Browser for SQLite or another SQLite viewer. Open PIMS_Irrigation_Records.sqlite and browse tables/views. Keep the source_backup folder intact.
