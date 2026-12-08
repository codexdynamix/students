# Hostinger backoffice setup

The public directory remains a static page, while edits are stored in MySQL and read by all visitors through the PHP API. Use PHP 8.1+ with the PDO MySQL extension and HTTPS.

1. Create a MySQL database and database user in Hostinger. Grant the user access to that database.
2. Import `api/schema.sql` into the new database using Hostinger's database tools.
3. Configure the API outside source control. Either set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and `BACKOFFICE_SETUP_KEY` as server environment variables, or copy `api/config.local.example.php` to `api/config.local.php` and replace every placeholder with private values. Use a randomly generated setup key of at least 32 characters. `api/config.local.php` is ignored by Git and denied by the API directory's `.htaccess`.
4. Upload the site files to the same web root without uploading any Git credentials or database secrets. Confirm that HTTPS is active.
5. Visit `backoffice.html`, enter the one-time setup key, and create an administrator password with at least 14 characters. Once the account exists, the setup endpoint refuses further account creation. Remove or rotate the setup key after initial setup.
6. Sign in, review the bundled baseline, and choose **Save and publish changes**. Until saved, the database has no content row; the public site uses its bundled baseline.

The admin session uses HTTP-only, SameSite cookies, password hashing, CSRF tokens, prepared SQL statements, request validation, and a short session-based sign-in throttle. Keep Hostinger and PHP updated, use HTTPS, and make regular private database backups. This backoffice does not collect applicant data or uploaded documents.

If the API reports a configuration error, check the PHP error log, database credentials, PDO MySQL availability, and that both schema tables were created. Never put live credentials in `config.local.example.php` or commit `api/config.local.php`.
