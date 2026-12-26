"""Run once on your own computer:  python make_config.py
Creates server/config.php (for the website) and edge/dashboard.env (for the Pi).
Keep both files private: they hold your keys and must not go on GitHub."""
import getpass, hashlib, os, re, secrets

here = os.path.dirname(os.path.abspath(__file__))
php = lambda s: "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"

url = input("Dashboard address, e.g. https://traffic.example.com : ").strip().rstrip("/")
if not re.match(r"https://[^\s/]+", url):
    raise SystemExit("The address must start with https:// so that the device key is encrypted.")
host = input("Database host [localhost]: ").strip() or "localhost"
name = input("Database name: ").strip()
user = input("Database user: ").strip()
dbpw = getpass.getpass("Database password (hidden): ")
pw = getpass.getpass("Choose a dashboard password, 10 characters or more (hidden): ")
if len(pw) < 10 or pw != getpass.getpass("Repeat the dashboard password: "):
    raise SystemExit("The password is too short or the two entries differ. Run the script again.")

device, key, salt = "pi5-01", secrets.token_urlsafe(32), secrets.token_hex(16)
pwhash = hashlib.pbkdf2_hmac("sha256", pw.encode(), salt.encode(), 200000).hex()
with open(os.path.join(here, "server", "config.php"), "w", encoding="utf-8", newline="\n") as f:
    f.write(f"""<?php
return [
  'db_dsn'  => {php(f'mysql:host={host};dbname={name};charset=utf8mb4')},
  'db_user' => {php(user)},
  'db_pass' => {php(dbpw)},
  'pass_salt' => '{salt}',
  'pass_hash' => '{pwhash}',
  'devices' => ['{device}' => '{hashlib.sha256(key.encode()).hexdigest()}'],
];
""")
with open(os.path.join(here, "edge", "dashboard.env"), "w", encoding="utf-8", newline="\n") as f:
    f.write(f"DASHBOARD_URL={url}\nDEVICE_KEY={key}\n")
print("Done. Upload the contents of 'server' to your website and copy 'edge' to the Pi.")
