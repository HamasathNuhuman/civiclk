# CivicLK: Complete Windows Setup and Handover Guide

This guide explains how to unpack and run the CivicLK Sri Lankan public
services website on a Windows computer, including its Gemini-powered chatbot.
No programming experience is assumed.

## 1. What you need

- A Windows computer and a modern browser such as Chrome, Edge, or Firefox.
- Internet access to download the software and use the chatbot.
- PHP 8.1 or later with the PHP **curl** extension enabled. This guide uses
  Laragon to install PHP.
- A Google account and a Gemini API key for the chatbot. Google may apply
  usage limits or charges.
- The project ZIP from the person sharing the project.

The recommended setup uses the included JSON data file. **MySQL, a database
import, Node.js, and Apache are not required** for this setup. The website can
be viewed without a Gemini key, but the chatbot needs one.

> CivicLK is an independent guide, not an official government website. Gemini
> can make mistakes. Always confirm requirements, fees, and procedures with
> the relevant department.

## 2. Before sending the ZIP

If you are the person preparing the ZIP:

1. Include the project folders `assets`, `data`, `lib`, `scripts`, `tests`,
   and `database`, as well as `index.php`, `chat.php`, `README.md`, and this
   guide. Include the entire `assets\media` folder for the images and video.
2. Do **not** include API keys, passwords, `.env` files containing secrets,
   private certificates, or web-server configuration containing secrets. Check
   hidden files too. Each recipient should create their own Gemini API key.
3. Old files such as `chat_old.php` and `data\requirements_backup.json` are
   backups and are not needed to run the current site. Some older summary
   documents describe previous versions; use this guide for setup.
4. Compress the project folder using Windows File Explorer: right-click the
   folder and choose **Compress to ZIP file** or **Send to > Compressed
   (zipped) folder**, depending on your Windows version.
5. Open the ZIP and check that `index.php`, `chat.php`, and the folders above
   are present. Do not send your personal Gemini key along with the ZIP.

If a key has been shared in chat, logs, or a file, revoke it in Google AI
Studio and create a replacement.

## 3. Extract the project

1. Save the ZIP on your computer.
2. Right-click it and select **Extract All**. Choose a location you can find
   again and complete the extraction.
3. Open the extracted folder. Find the folder that directly contains
   `index.php`, `chat.php`, and the `assets`, `data`, `lib`, and `scripts`
   folders. This is the **project folder**. Sometimes an extra folder is
   created during extraction; open it if necessary.
4. For the examples below, the project folder is
   `C:\laragon\www\SL services`. Your folder can be elsewhere, but replace
   that example path with your actual project folder.

Do not double-click `index.php` to run the site. PHP files need a web server.

## 4. Install PHP using Laragon

If PHP 8.1 or later is already installed and available in PowerShell, you can
skip to section 5.

1. Download Laragon from [laragon.org/download](https://laragon.org/download/)
   and follow its [installation instructions](https://laragon.org/docs/install).
2. Install it on Windows. The default location is typically `C:\laragon`.
   If you choose a different location, use that location in the steps below.
3. Check that the installation includes PHP 8.1 or later. Look inside
   `C:\laragon\bin\php` for a PHP version folder containing `php.exe`. If PHP
   is missing, install a compatible PHP version using Laragon's documentation.

You do not need to start Laragon's Apache or MySQL services for the recommended
setup. The PHP command below starts a separate local development server.

## 5. Open PowerShell and check PHP

1. Open the project folder in File Explorer.
2. Click the File Explorer address bar, type `powershell`, and press Enter.
   A PowerShell window should open in the project folder.
3. Run:

   ```powershell
   php --version
   php -m | Select-String '^curl$'
   ```

4. The first command must show PHP **8.1 or later**. The second should show
   `curl`. If it does, continue to section 6.

### If PowerShell says PHP is not recognized

1. Find the PHP folder containing `php.exe`, for example
   `C:\laragon\bin\php\php-8.3.26-Win32-vs16-x64`. The version folder name
   on your computer may be different.
2. In PowerShell, run the following command, replacing the example path with
   your actual PHP folder:

   ```powershell
   $env:Path = 'C:\laragon\bin\php\YOUR-PHP-FOLDER' + ';' + $env:Path
   ```

3. Repeat `php --version` and the curl check above. This PATH change applies
   only to the current PowerShell window. Repeat it in a new window, or add
   the PHP folder to your Windows user PATH for a permanent setting.

### If the curl check shows nothing

Run `php --ini` to see which `php.ini` is loaded. Enable the curl extension in
that configuration, ensure PHP's extension directory contains the curl
extension, then reopen PowerShell and repeat the checks. Refer to your PHP or
Laragon documentation if no configuration file is loaded.

## 6. Create and configure a Gemini API key

1. Visit [Google AI Studio API keys](https://aistudio.google.com/apikey) and
   sign in with your Google account.
2. Accept any requested terms. Create or select a Google Cloud project if
   prompted, then create a Gemini API key. Follow Google's
   [API key instructions](https://ai.google.dev/gemini-api/docs/api-key) if
   you need help. Your account or project may need additional permissions,
   verification, quota, or billing configuration.
3. Keep the key private. Do not paste it into the website, a chat message,
   the project files, or a ZIP.
4. In Windows, open **Start**, search for **Edit environment variables for
   your account**, and open it.
5. Under **User variables**, select **New**. Enter:
   - Variable name: `GEMINI_API_KEY`
   - Variable value: paste your Gemini API key.
6. Select **OK** to save. If `GEMINI_API_KEY` already exists, select it and
   use **Edit** instead of creating a duplicate.
7. Close any PowerShell window used for this project and open a **new** one.
   Return to the project folder, and repeat the temporary PHP PATH setup from
   section 5 if needed.
8. To check that the key exists without displaying it, run:

   ```powershell
   [bool][Environment]::GetEnvironmentVariable('GEMINI_API_KEY', 'User')
   ```

   The result should be `True`. This checks only that a value exists, not
   that Google accepts it. Never share the key itself when asking for help.

## 7. Start the website and chatbot

In the new PowerShell window, navigate to the project folder. For example:

```powershell
Set-Location -LiteralPath 'C:\laragon\www\SL services'
```

Replace the example with your actual extracted folder path. Then run:

```powershell
$env:REQUIREMENTS_STORAGE = 'snapshot'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File '.\scripts\start_local_assistant.ps1' -Port 8000
```

The command temporarily permits this script to run in the new PowerShell
process; it does not change the machine-wide execution policy. The script
reads the Gemini key from your Windows **user** environment, starts PHP, and
uses Laragon's certificate bundle if it exists at its standard location.

Leave the PowerShell window open. When you see a message that the PHP
development server has started, open this address in your browser:

**http://127.0.0.1:8000/**

Use the address above, not a `file://` address or a different `localhost`
site. A different web server may not have the same key and configuration.
This server is local to your computer.

If port 8000 is already in use, run the same command with `-Port 8001` instead
and open **http://127.0.0.1:8001/**.

To stop the site, return to its PowerShell window and press **Ctrl+C**. To use
the site later, repeat this section. Closing the PowerShell window also stops
the server.

### Optional: view the website without the chatbot

If you do not have a Gemini key yet, run these commands from the project
folder:

```powershell
$env:REQUIREMENTS_STORAGE = 'snapshot'
php -S 127.0.0.1:8000
```

Open **http://127.0.0.1:8000/**. The service guide should work, but chat
requests will report that the assistant is not configured. Press **Ctrl+C**
to stop this server before starting the configured server on the same port.

## 8. Check that everything works

1. The home page should show six service categories, including National
   Identity Card and Birth Certificate. Select a service to see its pathways.
2. Click **Chat with us** at the bottom of the page.
3. Select **First-time NIC** and click **Start conversation**.
4. Ask: `What documents do I need?` Wait for the thinking animation and reply.
5. Ask a follow-up such as `What should I do next?`. Both questions and both
   answers should remain visible. Closing and reopening the chat panel should
   keep the conversation while the page remains open.
6. Click **End** to start a new conversation. Reloading or closing the page
   also clears the current conversation.

Messages, recent conversation history, and public records for the selected
service are sent to Google Gemini to generate replies. Do not enter identity
numbers, upload documents, or provide other sensitive personal information.
The model may be inaccurate and does not determine eligibility.

For an additional local check, run this from the project folder in another
PowerShell window:

```powershell
php tests\conversation.php
```

It should print `Conversation context and history tests passed.` This test
checks the local data and request structure; it does not contact Google and
does not prove that the API key works. The chat test above checks the actual
Gemini connection.

## 9. Troubleshooting

### The page does not open

- Check that the PowerShell window is still running and that the server
  reported it started.
- Check the address and port in the browser. Use `127.0.0.1`, not a path to
  `index.php` on disk.
- If the port is occupied, start the script with another port and use that
  same port in the browser address.
- If `php` is not recognized, follow section 5.

### The website opens but the chatbot says it is not configured

- Make sure you opened the URL for the server started in section 7, not a
  different Apache or PHP server.
- Confirm the user environment key exists with the `True` check in section 6.
- Stop the server with Ctrl+C and start it again after changing the key. An
  already-running server does not automatically receive a new environment
  variable.
- Confirm PHP's curl extension is enabled using section 5.

### The chatbot says it is temporarily unavailable

- Check your internet connection and confirm your Gemini key and project are
  active in Google AI Studio. Check model availability, API quota, account
  restrictions, and billing if applicable. These are controlled by Google.
- Confirm the selected PHP installation has curl enabled. Look at the server
  window for errors; PHP may instead write errors to the log configured by
  `error_log` in `php.ini`. Do not share logs without checking them for
  sensitive information.
- A certificate error such as curl error 77 or 60 can mean PHP's certificate
  bundle is missing or incorrectly configured. Ensure `curl.cainfo` in the
  loaded `php.ini` points to a valid CA bundle. The startup script uses
  `C:\laragon\etc\ssl\cacert.pem` when that file exists. Do not disable TLS
  certificate verification to work around the problem.
- The default Gemini model is configured in `lib\gemini.php`; an optional
  `GEMINI_MODEL` environment variable can select a compatible model available
  to your Google project. If that variable is set incorrectly, correct it and
  restart the server. Google can change model availability.

### The page reports that service information is unavailable

- Verify `data\requirements.json` is present and the ZIP was fully extracted.
- Make sure `$env:REQUIREMENTS_STORAGE = 'snapshot'` was set before starting
  the server. MySQL mode requires separate database setup.

### Changes or a new key are not showing

Stop and restart the server, open the correct URL and refresh the browser.
Refreshing clears the current chat conversation.

## 10. Notes for developers and production deployment

- `data\requirements.json` is the default service data source. MySQL support
  is optional; database imports, mappings, and related tests are documented
  in `README.md`. Do not run database-mutating tests against production data.
- The PHP built-in server above is intended for local development only. It
  listens on `127.0.0.1` and is not a production hosting solution.
- For deployment, use a properly configured web server, HTTPS, protected
  server-side environment variables, API quotas, and rate limiting. Restrict
  access to files that should not be publicly served. Never place secrets
  under the web document root.
- The project includes third-party media and online fonts. Check the
  applicable licenses and attribution requirements before redistribution or
  public deployment.
