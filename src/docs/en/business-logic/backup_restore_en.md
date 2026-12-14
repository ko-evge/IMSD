# Backup and restore

IMS keeps all data in one ordinary database (MySQL on a server; a single
SQLite file in the desktop edition). Protecting that database is what
protects the business. This page says what to do, and what IMS does *not*
do for you.

## What IMS does not do

IMS has **no built-in backup scheduler** and no built-in off-site copy. The
action log (`logs/`) is a diagnostic record, not a backup: it is kept on the
same server, rotates monthly and cannot rebuild the database. Backup is the
duty of whoever runs the server.

## Server edition (MySQL)

1. **Regular dumps.** A consistent dump without stopping work:

   ```
   mysqldump --single-transaction --routines --triggers ims | gzip > ims_YYYYMMDD.sql.gz
   ```

   Schedule it (cron) at least daily. Keep several generations, not one.
2. **Keep a copy elsewhere.** A dump on the same disk dies with the disk. Copy
   it to another machine or storage; ideally one the people who work in IMS
   cannot delete.
3. **Point-in-time recovery (recommended).** Enable the MySQL binary log
   (`log_bin`). Restoring then means: load the last dump, then replay the
   binary log up to the moment before the failure (`mysqlbinlog … | mysql`).
   This is the same idea as "a dump plus replaying every operation since" —
   you lose nothing between the last dump and the accident. Copy the binary
   logs off the server too. Whether it is enabled depends on the server
   configuration; IMS does not turn it on for you.
4. **Test the restore.** A backup never tried is a hope, not a backup. Before
   go-live, and then from time to time, restore a dump into a spare database
   and open IMS against it.

A copy of the program folder alone is not a data backup; and a backup of the
data alone needs the same IMS version (or a newer one, see
[Updating and rolling back](update_rollback_en.md)).

## Restoring

1. Stop work (or put the server in maintenance).
2. Load the dump into an empty database:
   `gunzip < ims_YYYYMMDD.sql.gz | mysql ims`.
3. If you use the binary log, replay it up to the chosen moment.
4. Run the schema migrations (`php scripts/migrations/run_all.php`) — safe to
   repeat; it only applies what is missing.
5. Open IMS and check a few documents and the stock balances.

## Desktop edition (SQLite)

The whole database is one file (`data/ims.sqlite`). Copy it while IMS is idle
(or close the program first) to a USB drive or cloud folder. There is no
binary log: you can only go back to the last copy. Make copies a habit at
the end of each working day.

## What is not available today

An application-level operation journal (one line per processed operation,
kept off the server, replayable on top of any dump) does not exist. It is a
possible future addition; today point-in-time recovery relies on the
database's own binary log.
