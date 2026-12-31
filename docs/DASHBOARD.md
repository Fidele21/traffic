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
4. **phpMyAdmin**: select the database, choose Import, and import `server/schema.sql`. Import it once only.
5. On your computer, in the main project folder, run `python make_config.py` and answer the questions.
   It creates `server/config.php` and `edge/dashboard.env`.
6. **File Manager**: upload everything inside `server` to the subdomain folder. Turn on
   "Show hidden files" and check that `.htaccess` is there too. Do not upload `schema.sql` or the `tests` folder.
7. Open the address and log in. You should see "No data yet".

### Update the site with Git instead of uploading files
Clone this repository in cPanel under **Git Version Control**, outside `public_html` (for example `repositories/traffic`).
Set the site folder in `.cpanel.yml`. After each push: **Manage > Pull or Deploy > Update from Remote**, then **Deploy HEAD Commit**.
Upload `config.php` by hand once; deployment does not change it.

## Part 2: test before using the Pi
On your computer, in the `edge` folder:

    python demo.py

The dashboard fills with one hour of invented data and continues live. A yellow banner says it is
test data. Stop with Ctrl+C.

## Part 3: connect the Raspberry Pi
Copy `edge/dashboard.env` to the `edge` folder on the Pi and set `dashboard = true` in `config.toml`.
See [RASPBERRY_PI.md](RASPBERRY_PI.md).

## Remove the test data
In phpMyAdmin, SQL tab:

    DELETE FROM counts WHERE session LIKE 'demo-%';
    DELETE FROM decisions WHERE session LIKE 'demo-%';
    DELETE FROM sensors WHERE session LIKE 'demo-%';
    DELETE FROM health WHERE session LIKE 'demo-%';

## If something fails
| Message | Meaning |
|---|---|
| `server answered 401` | The key on the Pi does not match `config.php`. Upload both files from the same run of `make_config.py`. |
| `server answered 403` | The hosting firewall blocks the request. Ask the host to allow POST to `/api/ingest.php`. |
| `Database connection failed` | Wrong database name, user or password in `config.php`. |
| `bad time: check the clock on the Pi` | The Pi clock is wrong. Fix it; those records are kept in the `rejected` table of `buffer.db`. |
| Blank page or error 500 | Usually PHP older than 8.0. Change it in "Select PHP Version" or "MultiPHP Manager". |

## Keep safe
- `config.php` and `dashboard.env` hold secrets. Do not put them on GitHub or send them by chat.
- To change the password or key, run `make_config.py` again and replace both files.
- For the thesis, download the CSV files after each session. The queue model should use the full log
  on the Pi, not the dashboard.
