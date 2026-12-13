# Database

Import `schema.sql` as a migration operator on fresh MySQL 8.4. Apply `migrations/003_authentication.sql` and `migrations/004_operations.sql` in that order using `php scripts/migrate.php`. The runner checks for already applied statements. Existing rows retain their data and historical visits without a generated pass remain readable.

`seed.sql` is an optional one-time import for a fresh development database. Its fictional records use reserved `.example` addresses. No administrator credentials are seeded. See the root README for accounts, permissions and backup guidance.
