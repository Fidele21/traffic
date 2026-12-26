"""Runs the dashboard on this computer, without hosting or MySQL:  python run_local.py
Needs PHP 8.0 or newer (XAMPP or Laragon has it). Data is kept in local/dashboard.db."""
import getpass, glob, hashlib, os, secrets, shutil, socket, sqlite3, subprocess, sys, threading, webbrowser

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

# 2. first run: a separate copy of the site, so the online config is never touched
site, db, env = os.path.join(local, "site"), os.path.join(local, "dashboard.db"), os.path.join(local, "dashboard.env")
conf = os.path.join(local, "config.php")
os.makedirs(local, exist_ok=True)
if not os.path.exists(conf):
    pw = getpass.getpass("Choose a password for the local dashboard, 10 characters or more (hidden): ")
    if len(pw) < 10:
        sys.exit("Too short. Run the script again.")
    key, salt = secrets.token_urlsafe(32), secrets.token_hex(16)
    if not os.path.exists(db):
        c = sqlite3.connect(db)
        with open(os.path.join(server, "schema.sql"), encoding="utf-8") as f:
            c.executescript("PRAGMA journal_mode=WAL;" + f.read())
        c.close()
    q = lambda s: "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"
    with open(env, "w", encoding="utf-8", newline="\n") as f:
        f.write(f"DASHBOARD_URL=http://127.0.0.1:{port}\nDEVICE_KEY={key}\n")
    with open(conf, "w", encoding="utf-8", newline="\n") as f:
        f.write(f"<?php\nreturn ['db_dsn' => {q('sqlite:' + db)}, 'db_user' => null, 'db_pass' => null,\n"
                f"  'pass_salt' => '{salt}', 'pass_hash' => '{hashlib.pbkdf2_hmac('sha256', pw.encode(), salt.encode(), 200000).hex()}',\n"
                f"  'devices' => ['pi5-01' => '{hashlib.sha256(key.encode()).hexdigest()}']];\n")
shutil.copytree(server, site, dirs_exist_ok=True, ignore=shutil.ignore_patterns("schema.sql", ".htaccess", "config.php", "tests"))
shutil.copy(conf, os.path.join(site, "config.php"))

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
