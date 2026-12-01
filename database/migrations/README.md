# Database migrations

`database/schema.sql` is the initial schema baseline, recorded as `000_initial_schema` in `schema_migrations`. Add future changes as `NNN_short_description.sql` files in this directory, using the next three-digit version number. Write each migration for MySQL/MariaDB and make it safe to retry if an earlier run stopped before its ledger entry was written.

Run `php setup.php` from the application root to apply any pending files in order, refresh the idempotent catalog seed, and create only missing staff accounts. Existing staff passwords and operational records are not overwritten. For manual phpMyAdmin migrations, import the initial schema and seed once; apply each pending migration in order and record its filename in `schema_migrations` after it succeeds.

Migration `002_unified_catering_queue.sql` adds the source and follow-up notes fields and changes new inquiries to the `new` status. Existing `pending` inquiries become `new`; legacy `completed` records remain visible as completed.
