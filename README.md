# CBAHI 2027 – FMS evidence portal

A portal for the **Facility Management and Safety (FMS)** chapter of the CBAHI National Hospital Standards (3rd edition). It lists all 39 FMS standards and their sub-standards, plus the LD standards shared with FMS from the 2026 internal survey (247 codes in all), and links each code to the OneDrive folder that holds its evidence.

It runs locally on **XAMPP** (Apache + PHP + MySQL). The standards list and the folder links are stored in MySQL and managed from the **Admin** page by signed-in admins.

## Setup on XAMPP (Windows)

1. **Get the code into htdocs.** Open a terminal and run:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/bangsamoro/cbahi2027.git
   ```
   If the folder `C:\xampp\htdocs\cbahi2027` already exists, go into it and run `git pull` instead.
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database.** Open http://localhost/phpmyadmin, click **Import**, choose `C:\xampp\htdocs\cbahi2027\database\schema.sql`, and press **Import** (called **Go** in older versions). This creates the `cbahi2027` database and its tables. The 247 standards are loaded automatically the first time the portal opens.
4. **Open the portal:** http://localhost/cbahi2027/
5. **Create your admin account.** Open http://localhost/cbahi2027/#admin (or click **Admin**). The first time, the page asks you to create an admin account (password of at least 8 characters). After that it shows a normal sign-in form.

That's it. Anyone who opens the portal can see the standards and links. Admins can change everything; taskforce members can change links only for the standards assigned to them.

## Updating an existing install

1. In `C:\xampp\htdocs\cbahi2027`, run `git pull`.
2. Refresh http://localhost/cbahi2027/ in the browser.

Database changes are applied automatically the first time the page loads after an update. Saved links, admin accounts, members and your standards edits are kept. You don't need to import `schema.sql` again (doing so is harmless).

### Database settings

`config.sample.php` holds the XAMPP defaults: user `root`, no password, database `cbahi2027` on `127.0.0.1:3306`. If your MySQL is set up differently (for example you gave `root` a password), copy `config.sample.php` to `config.php` and edit `config.php`. `config.php` is ignored by git, so your password is never committed.

## Files

| File | What it is |
| --- | --- |
| `index.html` | The portal and the Admin page (`#admin` for folder links, `#admin/standards` for the standards list). |
| `api.php` | JSON API: standards, links, taskforce members and their assignments, sign-in and passwords, automatic database upgrades. |
| `config.sample.php` | Database settings (XAMPP defaults). Copy to `config.php` to change them. |
| `database/schema.sql` | Creates the database and tables. Safe to import again: it never deletes anything. |
| `database/standards.json` | The original 247 standards, loaded into an empty database on first use. |
| `tools/build-seed.js` | Rebuilds `database/standards.json` from the built-in list in `index.html`. Only needed for new installs; day-to-day changes are made on the Admin page. |
| `assets/` | KSUMC and CEA logos used in the header and as the faint background watermark. |
| `.htaccess` | Stops the browser from opening the settings, SQL and tool files. |

## Managing standards

Open **Admin → Standards** (http://localhost/cbahi2027/#admin/standards) and sign in. Each row has flat icon buttons:

| Button | What it does |
| --- | --- |
| Blue pencil | Edit the title, statement, area and flags. Sub-standards also have optional internal survey details (activity, shared by, result, comment, required documents). |
| Amber crossed eye / green eye | Turn the item off or back on. Turned-off items are hidden from the portal and from the links list, but keep their details and folder link. Turning off a standard hides all its sub-standards. |
| Green plus (standards only) | Add a sub-standard. The next free code is filled in for you. |
| Red bin | Delete the item for good, with its sub-standards and their folder links. Press twice to confirm. Prefer turning off if you might need it again. |

**Add standard** (top right) creates a new standard. Pick an existing area or type a new one, such as "KSUMC additions"; new areas get their own section on the portal. Codes look like `FMS.40` or `KSU.1`; sub-standard codes start with their standard's code, such as `KSU.1.1`. A code can't be changed after it is created: add a new item and delete the old one instead.

## Taskforce members

Open **Admin → Members** (http://localhost/cbahi2027/#admin/members) as admin.

1. **Load the taskforce.** Open **Import members from Excel**, copy all the rows of the taskforce sheet in Excel, paste them in the box and press **Import members**. Each row needs a name and an email; rows without a name (shared mailboxes) are skipped. Importing again updates existing members (matched by email) instead of adding duplicates. You can also add members one by one with **Add member**.
2. **Assign standards** with the green list button. Ticking a standard gives the member all its sub-standards (including ones added later); you can also tick single sub-standards.
3. **Give them a password** with the grey key button. The portal can't send email, so it shows a temporary password once; pass it on yourself. The same button resets a forgotten password.
4. **Members sign in** on the Admin page with their email and that password. The first time, they must choose their own password. After that they see **My standards**: only their assigned standards, where they can save or remove folder links. They can't see the Standards or Members tabs, and the server refuses changes to anything not assigned to them.

Other buttons: blue pencil edits the member's details, the amber eye turns their sign-in off (the green eye turns it back on), and the red bin deletes them (press twice). Assignments and sign-in changes apply immediately, even if the member is already signed in.

The member list is kept only in your local MySQL database. It is not part of this repository, which is public.

## Managing links

- **One at a time:** find the code, paste the OneDrive share link (it must start with `https://`) and press **Save**. **Delete** (press twice to confirm) removes it, and the folder goes back to "Temporary link".
- **Many at once:** open **Bulk add or update links** and paste one line per code, such as `FMS.20.4, https://…`. Two columns copied from Excel work too.
- **More admins:** the page only creates the first admin account. Taskforce members are added under Admin → Members; they can't become admins from the page.
- **Forgot the admin password:** empty the `admins` table in phpMyAdmin, then create the account again from the Admin page. Links and members are not affected.

## Where the links come from

The page looks for a link store in this order:

1. **claude.ai** – when the page runs as a Claude artifact, links are saved in the artifact's own database.
2. **Local server** – on XAMPP (or any PHP + MySQL host), standards and links come from `api.php` and MySQL.
3. **Built-in `LINKS` object** near the top of the `<script>` in `index.html`. A value of `"#"` means "no link yet". This is the fallback when neither store is reachable, for example when `index.html` is opened straight from disk or from GitHub Pages; the built-in standards list is used and the Admin page can't save.

Links saved in the store override the built-in ones. Links saved in the claude.ai version are **not** copied to MySQL automatically: paste them into the bulk box to move them across.

## Notes on the content

- Standards follow the CBAHI National Hospital Standards, 3rd edition, FMS chapter (ESRs: FMS.9 and FMS.32).
- Sub-standard wording is paraphrased and should be checked against the official CBAHI copy before a survey; FMS.8 and FMS.12 are the most likely to differ.
