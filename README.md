# CBAHI 2027 – FMS evidence portal

A portal for the **Facility Management and Safety (FMS)** chapter of the CBAHI National Hospital Standards (3rd edition). It lists all 39 FMS standards and their sub-standards, plus the LD standards shared with FMS from the 2026 internal survey (247 codes in all), and links each code to the OneDrive folder that holds its evidence.

It runs locally on **XAMPP** (Apache + PHP + MySQL). Folder links are stored in MySQL and edited from the **Manage links** page by signed-in admins.

## Setup on XAMPP (Windows)

1. **Get the code into htdocs.** Open a terminal and run:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/bangsamoro/cbahi2027.git
   ```
   If the folder `C:\xampp\htdocs\cbahi2027` already exists, go into it and run `git pull` instead.
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database.** Open http://localhost/phpmyadmin, click **Import**, choose `C:\xampp\htdocs\cbahi2027\database\schema.sql`, and press **Import** (called **Go** in older versions). This creates the `cbahi2027` database with the tables `codes` (247 rows), `links` and `admins`.
4. **Open the portal:** http://localhost/cbahi2027/
5. **Create your admin account.** Open http://localhost/cbahi2027/#admin (or click **Manage links**). The first time, the page asks you to create an admin account (password of at least 8 characters). After that it shows a normal sign-in form.

That's it. Anyone who opens the portal can see the links; only signed-in admins can save or delete them.

### Database settings

`config.sample.php` holds the XAMPP defaults: user `root`, no password, database `cbahi2027` on `127.0.0.1:3306`. If your MySQL is set up differently (for example you gave `root` a password), copy `config.sample.php` to `config.php` and edit `config.php`. `config.php` is ignored by git, so your password is never committed.

## Files

| File | What it is |
| --- | --- |
| `index.html` | The portal and the Manage links page (`#admin`). |
| `api.php` | JSON API: reads links, saves and deletes them (admins only), sign-in and sign-out. |
| `config.sample.php` | Database settings (XAMPP defaults). Copy to `config.php` to change them. |
| `database/schema.sql` | Creates the database, tables and all 247 codes. Safe to import again: saved links and admin accounts are kept. |
| `tools/build-sql.js` | Rebuilds `database/schema.sql` from `index.html` (`node tools/build-sql.js`) after standards are added. |
| `assets/` | KSUMC and CEA logos used in the header and as the faint background watermark. |
| `.htaccess` | Stops the browser from opening the settings, SQL and tool files. |

## Managing links

- **One at a time:** find the code, paste the OneDrive share link (it must start with `https://`) and press **Save**. **Delete** (press twice to confirm) removes it, and the folder goes back to "Temporary link".
- **Many at once:** open **Bulk add or update links** and paste one line per code, such as `FMS.20.4, https://…`. Two columns copied from Excel work too.
- **More admins:** the page only creates the first admin account. Adding more needs a small "add admin" page, which isn't built yet.
- **Forgot the password:** empty the `admins` table in phpMyAdmin, then create the account again from the Manage links page. Links are not affected.

## Where the links come from

The page looks for a link store in this order:

1. **claude.ai** – when the page runs as a Claude artifact, links are saved in the artifact's own database.
2. **Local server** – on XAMPP (or any PHP + MySQL host), links come from `api.php` and the `links` table.
3. **Built-in `LINKS` object** near the top of the `<script>` in `index.html`. A value of `"#"` means "no link yet". This is the fallback when neither store is reachable, for example when `index.html` is opened straight from disk or from GitHub Pages; Manage links can't save in that case.

Links saved in the store override the built-in ones. Links saved in the claude.ai version are **not** copied to MySQL automatically: paste them into the bulk box to move them across.

## Notes on the content

- Standards follow the CBAHI National Hospital Standards, 3rd edition, FMS chapter (ESRs: FMS.9 and FMS.32).
- Sub-standard wording is paraphrased and should be checked against the official CBAHI copy before a survey; FMS.8 and FMS.12 are the most likely to differ.
