# Updating and rolling back

IMS is plain PHP and JavaScript with no build step: updating means replacing
program files, plus applying any new database migrations. There is no
automatic updater and no automatic version rollback; both are manual and
simple.

## Before updating

1. Make a database dump (see [Backup and restore](backup_restore_en.md)).
2. Keep the current program folder (or a git tag) so you can go back.
3. Note which files are specific to your installation and must survive the
   update: `config/database.local.php` (database credentials), `logs/`,
   `logo.png`, `company_name.png`, and in the desktop edition the
   `data/` folder with the database.

## Updating

1. Replace the program files with the new version, leaving the installation
   files above untouched.
2. Apply schema migrations to the database:

   ```
   php scripts/migrations/run_all.php
   php scripts/migrations/run_all.php --status   # shows what is applied
   ```

   Run it against every database you have (for example a test copy too). It
   is idempotent: a migration already applied is skipped, and applied ones are
   recorded in the table `ms_schema_migrations`.
3. Ask users to reload the page completely (Ctrl+F5): browsers may keep
   older module files in their cache.
4. Open a few documents and a report to check.

## Rolling back

Code and data roll back separately.

- **Code:** put the previous program folder back (or check out the previous
  git tag). Nothing else is needed, because there is no build.
- **Data:** the migrations shipped so far only *add* things (indexes, a
  table), so the previous code normally runs on a migrated database. If it
  does not, restore the dump taken before the update.

There are no automatic "down" migrations and no automatic switch to the old
version when a new one misbehaves. The dump and the saved previous folder are
your safety net — which is why step 1 and 2 above are not optional.

## What changed between versions

IMS does not yet publish a version-by-version change list. The git history of
the repository is the record of changes.
