# Dashboard: run it locally or put it online

The Raspberry Pi 5 does the detection, counting, control and logging. It sends only numbers to
the website over HTTPS. The website stores them in MySQL and shows them. If the internet
fails, the junction controller keeps working and the Pi sends the waiting data later.

    Raspberry Pi 5  --HTTPS, every 5 s-->  api/ingest.php --> MySQL --> dashboard (password)

No video or image leaves the Pi. Keep it that way: Section 3.9 of the proposal promises it.

## You need
- PHP hosting with MySQL or MariaDB, PHP 8.0 or newer, and HTTPS
- Python 3 on your computer and on the Pi

## Run it on your own computer first (no hosting, no MySQL)
You need PHP 8.0 or newer (XAMPP or Laragon has it) and Python 3. In the main project folder:

    python run_local.py                 (terminal 1, then open http://127.0.0.1:8080)
    python edge/demo.py --local         (terminal 2, sends test data)

On Windows you can double-click `1 Start Dashboard.bat`, then `2 Send Test Data.bat`, instead.

To let the Pi or your phone on the same Wi-Fi reach it, use `python run_local.py --lan` and allow
PHP in the Windows Firewall for private networks only. This link is not encrypted, so use it only on
a network you trust. Everything local is kept in the `local` folder; delete that folder to start again.

## Part 1: the website (cPanel names; other panels are similar)
1. **Domains**: create a subdomain, for example `traffic.enotifierltd.rw`. Note its folder.
2. **SSL/TLS Status**: make sure the subdomain has a certificate. `https://` must open without a warning.
3. **MySQL Databases**: create a database and a user, and add the user to the database with all privileges.
   Note the full names, including the prefix (for example `account_traffic`).
4. **Git Version Control**: clone this repository outside `public_html`, for example in `repositories/traffic`.
   Set the site folder in `.cpanel.yml`, then **Manage > Pull or Deploy > Update from Remote** and **Deploy HEAD Commit**.
5. **File Manager**: in the site folder, edit `config.php` (the first deployment makes it) and fill in the four `PUT_...` values.
   If cPanel made its own `.htaccess`, add the rules of `server/.htaccess` at the end of it.
6. Open the site. The setup page asks for your setup code, creates the tables and makes the first administrator.

Without Git: upload everything inside `server` except `tests`, and copy `config.sample.php` to `config.php`.

To update later: push, then **Update from Remote** and **Deploy HEAD Commit**. `config.php` and the data are kept.

## Users and devices
| | Administrator | Viewer |
|---|---|---|
| See the dashboard, download CSV | yes | yes |
| Manage users and device keys, delete test data, see the activity list | yes | no |

- **Add a user**: Administration > Users. The page shows a temporary password once. The user must replace it at the first login.
- **Forgotten password**: Reset password, in the same list. **Someone leaves**: Block or Delete; they are logged out at once.
- Administrators cannot block, delete or demote themselves, so there is always one. Give a second person the role as a reserve.
- **Add a Raspberry Pi**: Administration > Devices. Download `dashboard.env`; it is shown once.

## Part 2: test before using the Pi
Put the downloaded `dashboard.env` in the `edge` folder on your computer. Then, in that folder:

    python demo.py

The dashboard fills with one hour of invented data and continues live. A yellow banner says it is
test data. Stop with Ctrl+C. Remove it later with Administration > Delete test data.

## Part 3: connect the Raspberry Pi
Copy `dashboard.env` to the `edge` folder on the Pi and set `dashboard = true` in `config.toml`.
See [RASPBERRY_PI.md](RASPBERRY_PI.md).

## If something fails
| Message | Meaning |
|---|---|
| `server answered 401` | The device key is wrong or stopped. Make a new key under Administration > Devices and replace `dashboard.env`. |
| `server answered 403` | The hosting firewall blocks the request. Ask the host to allow POST to `/api/ingest.php`. |
| `config.php is not complete` | The page names the values that still need filling in. |
| `Database connection failed` | Wrong database name, user or password in `config.php`, or the user has no privileges. |
| Too many attempts | Wait 15 minutes. |
| `bad time: check the clock on the Pi` | The Pi clock is wrong. Fix it; those records are kept in the `rejected` table of `buffer.db`. |
| Blank page or error 500 | Usually PHP older than 8.0. Change it in "Select PHP Version" or "MultiPHP Manager". |

## Keep safe
- `config.php` and `dashboard.env` hold secrets. Do not put them on GitHub or send them by chat.
- Passwords are stored only as hashes, and device keys too. Nobody can read them back; they can only be replaced.
- For the thesis, download the CSV files after each session. The queue model should use the full log
  on the Pi, not the dashboard.
