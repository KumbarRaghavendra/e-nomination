# Online Election Nomination

A PHP and MySQL application for candidate registration and nominations, party ticket review, election administration, and police-station review.

> This is a prototype. It is not connected to official identity, dues, or police systems. Do not deploy it for real election or personal data without a security and operational review.

## Requirements

- PHP 8.0 or later with PDO MySQL and OpenSSL enabled
- MySQL or MariaDB
- Apache with `mod_rewrite`/`.htaccess` support, or another PHP-capable web server
- Composer

## Local setup (XAMPP)

1. Clone the repository into `C:\xampp\htdocs\onlineNomination`.
2. From the project directory, install PHP dependencies:

   ```sh
   composer install
   ```

3. Create a MySQL database named `online_nomination_demo` (or configure a different name).
4. Import `database/schema.sql` using phpMyAdmin or the MySQL command line.
5. Optionally import `database/sample_data.sql` for demo records. The seed data is for local demonstration only.
6. Configure the database environment variables below for Apache/PHP.
7. Open `http://localhost/onlineNomination/`.

For the district/mandal data and existing database upgrade sequence, see [PROJECT_GUIDE.md](PROJECT_GUIDE.md). SQL migrations are applied manually; the application does not run them automatically.

## Configuration

The application loads configuration from the root `.env` file using `vlucas/phpdotenv`. Copy `.env.example` to `.env` if needed and set the values locally. Real `.env` files are ignored by Git; do not commit credentials or real user data.

### Database

| Variable | Default | Description |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_NAME` | `online_nomination_demo` | Database name |
| `DB_USER` | `root` | Database username |
| `DB_PASSWORD` | empty | Database password |

### SMTP (password-reset OTP email)

| Variable | Description |
|---|---|
| `SMTP_HOST` | SMTP server hostname |
| `SMTP_PORT` | SMTP port (defaults to `587`) |
| `SMTP_USERNAME` | SMTP account username |
| `SMTP_PASSWORD` | SMTP account password or provider app password |
| `SMTP_ENCRYPTION` | `tls` (default) or `ssl` |
| `SMTP_FROM_EMAIL` | Authorized sender email; defaults to `easyNominationnoreply@gmail.com` |
| `SMTP_FROM_NAME` | Sender display name; defaults to `Easy Nomination` |

For XAMPP, edit `.env` in the project root. Never put SMTP credentials in source files or commit `.env` to GitHub.

## Runtime files and Git

Uploaded nomination documents in `storage/nomination_documents/` and files in `uploads/` are excluded from Git. Keep these directories writable by PHP and do not add real documents to the repository. The storage directory includes access protection for Apache.

The `public copy/` directory and nested duplicate public folders are legacy copies, not the primary implementation. They are retained for reference and may not match the root-level application.

## Main portals

- Candidate: `/public/register.php` and `/public/login.php`
- Party administrator: `/party/login.php`
- Election administrator: `/admin/login.php`
- Police station: `/police/login.php`

See [PROJECT_GUIDE.md](PROJECT_GUIDE.md) for application structure, workflows, schema notes, and operational caveats.
