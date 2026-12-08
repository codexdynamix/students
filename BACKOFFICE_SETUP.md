# Hostinger backoffice setup

The public directory remains a static page, while edits are stored in MySQL and read by all visitors through the PHP API. Use PHP 8.1+ with the PDO MySQL extension and HTTPS.

## Automatic deployment

The GitHub Actions workflow at `.github/workflows/deploy-hostinger.yml` deploys every push to `main` and also supports manual runs from the repository's Actions tab. It syncs the repository to the Hostinger FTP account root, which is already the site's `public_html` directory; do not change `server-dir: ./` to `public_html/` or files will go into a nested directory.

The workflow uses encrypted explicit FTPS on port 21. Hostinger presents an FTPS certificate for `*.hstgr.io`, but the configured FTP host is an IP, so strict hostname validation failed. The current workflow uses the FTP action's `security: loose` mode, which still encrypts FTPS traffic but does not verify the server certificate hostname. This is less resistant to a man-in-the-middle connection. For stronger protection, obtain a Hostinger FTP hostname that matches its certificate, update the `HOSTINGER_HOST` GitHub Actions secret, and change `security` back to `strict`.

The deployment credentials are stored in GitHub Actions secrets (`HOSTINGER_HOST`, `HOSTINGER_USERNAME`, and `HOSTINGER_PASSWORD`). Never put their values in the repository.

1. Create a MySQL database and database user in Hostinger. Grant the user access to that database. This site's Hostinger MySQL host is `srv498.hstgr.io`; the database uses port `3306`.
2. Import `api/schema.sql` into the new database using Hostinger's database tools.
3. Configure the API outside source control. Copy `api/config.local.example.php` to `api/config.local.php` and replace the database name, user, password, and setup-key placeholders with the values from Hostinger. The example already uses this site's MySQL host, `srv498.hstgr.io`. Use a randomly generated setup key of at least 32 characters. Local config values take precedence over environment variables; `DB_*` and `BACKOFFICE_SETUP_KEY` are fallbacks when a local value is missing. `api/config.local.php` is ignored by Git, excluded from deployment, and denied by the API directory's `.htaccess`.
4. The GitHub workflow publishes the project files automatically. Confirm that HTTPS is active.
5. Visit `backoffice.html`, enter the one-time setup key, and create an administrator password with at least 14 characters. Once the account exists, the setup endpoint refuses further account creation. Remove or rotate the setup key after initial setup.
6. Sign in, review the bundled baseline, and choose **Save and publish changes**. Until saved, the database has no content row; the public site uses its bundled baseline.

The admin session uses HTTP-only, SameSite cookies, password hashing, CSRF tokens, prepared SQL statements, request validation, and a short session-based sign-in throttle. Keep Hostinger and PHP updated, use HTTPS, and make regular private database backups. This backoffice does not collect applicant data or uploaded documents.

The website can serve its bundled public directory without a database. The backoffice API returns a configuration error until the MySQL credentials are configured and the schema is imported. If the API reports a configuration error, check the PHP error log, database credentials, PDO MySQL availability, and that both schema tables were created. Never put live credentials in `config.local.example.php` or commit `api/config.local.php`.
