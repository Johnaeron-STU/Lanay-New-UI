# Database migrations

`database/schema.sql` is the initial schema baseline, recorded as `000_initial_schema` in `schema_migrations`. Add future changes as `NNN_short_description.sql` files in this directory, using the next three-digit version number. Write each migration for MySQL/MariaDB and make it safe to retry if an earlier run stopped before its ledger entry was written.

Run `php setup.php` from the application root to apply any pending files in order, refresh the idempotent catalog seed, and create only missing staff accounts. Existing staff passwords and operational records are not overwritten. For manual phpMyAdmin migrations, import the initial schema and seed once; apply each pending migration in order and record its filename in `schema_migrations` after it succeeds.

Migration `002_unified_catering_queue.sql` adds the source and follow-up notes fields and changes new inquiries to the `new` status. Existing `pending` inquiries become `new`; legacy `completed` records remain visible as completed.

Migration `003_catering_menu_items_delivery_status.sql` stores each catering inquiry's requested menu items and quantities, and adds explicit `out_for_delivery` and `delivered` delivery states. Existing `completed` delivery requests are preserved as `delivered`; legacy `ready` requests remain actionable as ready for dispatch.

Migration `004_customer_request_conversations.sql` stores messages exchanged between customers and the restaurant for online delivery and catering requests.
