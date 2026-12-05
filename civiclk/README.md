# CivicLK

CivicLK is an independent guide to Sri Lankan public services. It is not a
government service and does not determine eligibility.

For a complete beginner-friendly Windows installation and handover walkthrough,
see [PROJECT_SETUP_GUIDE.md](PROJECT_SETUP_GUIDE.md).

## Database foundation

The six MySQL tables preserve the workbook-derived records, their order, and
their original verification and source fields. Until a database is configured,
the existing portal continues to use `data/requirements.json` as its original
snapshot. Set `REQUIREMENTS_STORAGE=mysql` to switch the portal to MySQL via PHP
PDO; in that mode the database is the sole runtime source and database errors
do not fall back to the snapshot. The chatbot uses the same configured source,
not a separate knowledge base. The original workbook remains the
reference.

The importer creates tables in an already-created **dedicated, empty database**.
It refuses to import if any of the six tables contains records; it never
replaces existing records. InnoDB rolls back the rows if an import fails, but
MySQL DDL may leave empty tables behind. The importer is not an update or
synchronization tool. Review changes and make a backup before updating data.

## Local setup

Requirements: PHP 8.1 or later with `pdo_mysql` and `curl` (for Gemini), a running MySQL or MariaDB
server, and a dedicated database. Create the database and an appropriately
restricted database user using your database administrator tools. Use UTF-8
(`utf8mb4`). The importer needs permission to create tables and insert data;
the application should use a separate restricted database user.

Set these environment variables for the PHP process without placing credentials
in source files:

| Variable | Description |
| --- | --- |
| `DB_HOST` | Database server hostname |
| `DB_PORT` | Database server TCP port |
| `DB_NAME` | Dedicated database name (letters, digits and underscores) |
| `DB_USER` | Database user |
| `DB_PASSWORD` | Database password; it must be set, even if empty |
| `REQUIREMENTS_STORAGE` | Set to `mysql` for the portal to use the database; unset or `snapshot` keeps the existing portal in snapshot mode |
| `GEMINI_API_KEY` | Server-side Google Gemini API key; required only for Gemini features |
| `GEMINI_MODEL` | Optional Gemini model ID; defaults to `gemini-3.5-flash-lite` |

Set the database variables separately for your web server and command-line PHP.
In a local PowerShell session, configure them in that session and then run:

```powershell
php scripts\import_requirements.php
php tests\verify_requirements.php
php scripts\import_rule_mappings.php
php scripts\import_preparation_mappings.php
php scripts\install_chat.php
$env:REQUIREMENTS_STORAGE = 'mysql'
php -S 127.0.0.1:8000
```

Open `http://127.0.0.1:8000/`. In MySQL mode, if database configuration or
retrieval fails, the portal returns HTTP 503 and logs the error rather than
silently switching sources. For Laragon/Apache, configure the same variables
securely in the web server environment and restart it. For the web account,
grant SELECT on the requirements and mapping tables and SELECT, INSERT, UPDATE,
and DELETE on `chat_sessions` only. Never commit passwords or API keys, paste
them into the browser, or place them in publicly served files.

## Deterministic evaluation foundation

The optional mapping import adds five pilot rule mappings to `rule_mappings`.
The mappings were checked against the imported workbook wording, not
independently verified with the departments. They are data, not a second source
of government requirements; each is linked to an original rule and question.
An exact fingerprint of those records is checked on import and evaluation.
Changed source records disable the affected mapping until it is reviewed and
updated. The importer refuses to overwrite existing mappings.

`lib/evaluation.php` evaluates mapped rule conditions individually, using
`met`, `not_met`, or `unknown`. A false condition is not a departmental refusal,
and a met condition is not approval. Unmapped rules and missing inputs remain
unknown; overall eligibility always remains unknown because completeness has
not been established. Dates are evaluated in Sri Lanka time; elapsed calendar
months clamp to the last day of the destination month. On February 28 in a
non-leap year, a February 29 birth date yields an unknown age check. Answers
are self-reported, not document verification. Import the preparation mappings
before invoking the evaluator: it only uses answers to questions whose
conditions currently allow them, so answers left over after corrections cannot
produce a positive result.

## Pilot preparation mapping

The preparation import adds 11 question mappings, six document applicability
mappings, and one missing-document guidance link. These are conservative
interpretations of the workbook, not independently verified departmental
requirements. Source records and referenced questions are fingerprinted;
changed or unmapped records are unknown. The importer refuses to overwrite
existing mappings.

`evaluatePreparation()` in `lib/preparation.php` accepts a subcategory ID,
question answers keyed by question ID, document answers keyed by document ID
(`have`, `missing`, or `unsure`), and an as-of date. It returns question
statuses (`ready`, `not_applicable`, or `unknown`), document applicability
(`applicable`, `not_applicable`, or `unknown`), availability, and individual
rule results. Missing means both applicable and explicitly reported missing;
uncertain applicability or availability requires clarification. Mapped
guidance is returned only for an explicitly missing applicable document and
only while its source fingerprint matches. It includes the original source and
verification fields; no document-specific URLs are inferred.

Run `php tests\evaluation.php` and `php tests\preparation.php` only against a
**disposable test database** containing all imports and mappings. These tests
temporarily update records inside rolled-back transactions and require UPDATE
permission; the web application should not have that permission.

## Guided assistant and Gemini

Open the floating "Chat with us" button, select a pathway and ask questions.
The assistant works with either requirements source and uses Gemini to generate
guidance based on the pathway's records. Model output may be inaccurate; confirm
requirements with the department. Conversation history stays in the page until
the user ends the chat or reloads. Messages, recent history and public pathway
records are sent to Google Gemini. Do not send sensitive personal information.
Use HTTPS outside local development.

Configure `GEMINI_API_KEY` in the PHP web server's environment and restart the
server. A Windows user environment variable is not automatically inherited by
an already-running Apache or PHP process. The key never goes to the browser.
For snapshot mode, start a local server from PowerShell as follows (choose a
free port if 8000 is already in use):

```powershell
.\scripts\start_local_assistant.ps1 -Port 8000
```

For Laragon/Apache, configure the key securely outside the document root in
the server environment and restart Apache. Never put it in a web-accessible file.
PHP also needs a valid `curl.cainfo` certificate bundle for HTTPS; the local
startup script uses Laragon's bundle when available.
Gemini failures are shown as errors rather than invented answers.

For the locally provisioned `civiclk` database, `scripts\start_local_assistant.ps1`
reads the Gemini key from the Windows user environment. When
`REQUIREMENTS_STORAGE=mysql`, it also reads the Windows-user-encrypted database
credential from `%LOCALAPPDATA%\CivicLK`. It does not start MySQL. The legacy
local cleanup task runs `scripts\purge_local_assistant.ps1`
while the Windows user is logged in and MySQL is running.

The Gemini endpoint is anonymous and requests may incur charges. Set Google
API quotas and enforce rate limits at the web server or gateway before public
deployment. Run `php tests\chat.php` and `php tests\gemini.php` against a
**disposable test database** with all imports and the chat table installed.
The tests do not call Google; a real Gemini request requires a configured key.

## Current limitations

Only five of the 18 rules and a subset of questions and documents have pilot
mappings; other conditions and guidance remain unknown. Some subcategories have incomplete records and all
document-specific source URLs are blank in the import. Gemini does not
determine personal eligibility.
Confirm information with the relevant department before relying on it.
