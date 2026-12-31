"""Runs the dashboard on this computer, without hosting or MySQL:  python run_local.py
Needs PHP 8.0 or newer (XAMPP or Laragon has it). Data is kept in local/dashboard.db."""
import getpass, glob, os, secrets, shutil, socket, sqlite3, subprocess, sys, threading, webbrowser

here = os.path.dirname(os.path.abspath(__file__))
local, server, port = os.path.join(here, "local"), os.path.join(here, "server"), 8080

# 1. find PHP
found = [p for p in [os.environ.get("PHP"), shutil.which("php"), r"C:\xampp\php\php.exe", r"C:\xampp11\php\php.exe",
                     r"C:\php\php.exe", r"D:\xampp\php\php.exe",
                     *sorted(glob.glob(r"C:\laragon\bin\php\*\php.exe"), reverse=True)] if p and os.path.isfile(p)]
for php in found:
    r = subprocess.run([php, "-r", "echo PHP_VERSION_ID;"], capture_output=True, text=True)
    if r.stdout.strip()[-5:].isdigit() and int(r.stdout.strip()[-5:]) >= 80000:
        break
else:
    sys.exit("PHP 8.0 or newer was not found. Install XAMPP, or set the PHP variable to the full path of php.exe.")
ext = []
if "sqlite" not in subprocess.run([php, "-r", "echo implode(',', PDO::getAvailableDrivers());"], capture_output=True, text=True).stdout:
    ext = ["-d", "extension_dir=" + os.path.join(os.path.dirname(php), "ext"), "-d", "extension=pdo_sqlite"]
    if "sqlite" not in subprocess.run([php, *ext, "-r", "echo implode(',', PDO::getAvailableDrivers());"], capture_output=True, text=True).stdout:
        sys.exit("PHP has no SQLite support. Open php.ini, remove the ; before extension=pdo_sqlite, and run this again.")

os.makedirs(local, exist_ok=True)

# 2. a separate copy of the site, so the online config is never touched
site, db, env = os.path.join(local, "site"), os.path.join(local, "dashboard.db"), os.path.join(local, "dashboard.env")
shutil.copytree(server, site, dirs_exist_ok=True, ignore=shutil.ignore_patterns(".htaccess", "config*.php", "tests"))
q = lambda s: "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"
with open(os.path.join(site, "config.php"), "w", encoding="utf-8", newline="\n") as f:
    f.write(f"<?php\nreturn ['db_dsn' => {q('sqlite:' + db)}, 'site_name' => 'Kigali Junction Monitor (local)', 'force_https' => false];\n")
c = sqlite3.connect(db)
c.execute("PRAGMA journal_mode=WAL")
c.close()


def php_run(code, **values):
    """Runs a few lines of PHP with the functions of the website. Secrets go through the environment, not the command line."""
    r = subprocess.run([php, *ext, "-r", "require 'lib.php'; " + code], cwd=site, env={**os.environ, **values}, capture_output=True, text=True)
    if r.returncode or "Fatal" in r.stdout + r.stderr:
        sys.exit("The local dashboard could not be prepared:\n" + r.stdout + r.stderr)
    return r.stdout.strip()


if php_run("install(); echo is_installed() ? 'yes' : 'no';") == "no":
    print("First run: create the administrator of your local dashboard.")
    name = input("Username [admin]: ").strip().lower() or "admin"
    if php_run("echo clean_username(getenv('U')) ?? '';", U=name) != name:
        sys.exit("Username: 3 to 40 small letters, numbers, dots or dashes. Run the script again.")
    pw = getpass.getpass("Password, 10 characters or more (hidden): ")
    if php_run("echo good_password(getenv('P')) ? 'yes' : 'no';", P=pw) != "yes":
        sys.exit("Password: use 10 to 72 characters. Run the script again.")
    if pw != getpass.getpass("Repeat the password: "):
        sys.exit("The two passwords are different. Run the script again.")
    php_run("add_user(getenv('U'), 'Administrator', 'admin', getenv('P'), false); note(getenv('U'), 'Set up the local dashboard');", U=name, P=pw)
if not os.path.exists(env):
    key = secrets.token_urlsafe(32)
    with open(env, "w", encoding="utf-8", newline="\n") as f:
        f.write(f"DASHBOARD_URL=http://127.0.0.1:{port}\nDEVICE_KEY={key}\n")
    php_run("set_device('pi5-01', getenv('K'));", K=key)

# 3. start
lan = "--lan" in sys.argv
ip = "127.0.0.1"
if lan:
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        s.connect(("10.255.255.255", 1)); ip = s.getsockname()[0]
    except OSError:
        pass
    s.close()
print(f"\nDashboard:  http://{ip}:{port}   (Ctrl+C to stop)")
print("Test data:  open a second terminal here and run   python edge/demo.py --local")
if lan:
    print(f"For the Pi: copy local/dashboard.env into its edge folder and set DASHBOARD_URL=http://{ip}:{port}")
print(f"Using PHP:  {php}\n", flush=True)
if "--open" in sys.argv:
    threading.Timer(2, webbrowser.open, [f"http://127.0.0.1:{port}"]).start()
try:
    subprocess.run([php, *ext, "-S", f"{'0.0.0.0' if lan else '127.0.0.1'}:{port}", "-t", site])
except KeyboardInterrupt:
    pass
