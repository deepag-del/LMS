#!/usr/bin/env bash
# =============================================================================
#  Chemistry Billing Ledger — one-command installer for Apache (port 81)
# -----------------------------------------------------------------------------
#  Run it from inside the unzipped folder:
#
#       sudo bash install.sh
#
#  It installs Apache + PHP, copies the app into place, creates the data
#  folder with the right permissions, opens the port on the firewall, handles
#  SELinux (on RHEL/CentOS/Rocky/Alma), and restarts Apache. Safe to re-run.
#
#  Options (all optional):
#       --port N     port to serve on            (default: 81)
#       --dir PATH   where to install the app     (default: /var/www/html/ledger)
#       --data PATH  where to store the ledger    (default: <dir>/data)
# =============================================================================
set -euo pipefail

PORT=81
APPDIR=/var/www/html/ledger
DATADIR=""

while [ $# -gt 0 ]; do
  case "$1" in
    --port) PORT="$2"; shift 2;;
    --dir)  APPDIR="$2"; shift 2;;
    --data) DATADIR="$2"; shift 2;;
    *) echo "Unknown option: $1"; exit 1;;
  esac
done

# Source folder = where this script lives (so it works from anywhere).
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Re-run with sudo if not already root.
if [ "$(id -u)" -ne 0 ]; then
  echo "→ Elevating with sudo…"
  exec sudo -E bash "$0" --port "$PORT" --dir "$APPDIR" ${DATADIR:+--data "$DATADIR"}
fi

say() { printf '\n\033[1;34m▶ %s\033[0m\n' "$1"; }
ok()  { printf '  \033[1;32m✓\033[0m %s\n' "$1"; }
warn(){ printf '  \033[1;33m!\033[0m %s\n' "$1"; }

# --- Detect the OS family / package manager -------------------------------
if command -v apt-get >/dev/null 2>&1; then
  FAMILY=debian; PKG="apt-get"; APACHE_SVC=apache2; APACHE_USER=www-data
elif command -v dnf >/dev/null 2>&1; then
  FAMILY=rhel; PKG="dnf"; APACHE_SVC=httpd; APACHE_USER=apache
elif command -v yum >/dev/null 2>&1; then
  FAMILY=rhel; PKG="yum"; APACHE_SVC=httpd; APACHE_USER=apache
else
  echo "Could not find apt, dnf or yum. Install Apache + PHP manually (see DEPLOY.txt)."; exit 1
fi
ok "Detected $FAMILY system (service: $APACHE_SVC, user: $APACHE_USER)"

[ -n "$DATADIR" ] || DATADIR="$APPDIR/data"

# --- 1. Install Apache + PHP ----------------------------------------------
say "Installing Apache + PHP"
if [ "$FAMILY" = debian ]; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -y
  apt-get install -y apache2 php libapache2-mod-php
else
  $PKG install -y httpd php policycoreutils-python-utils || $PKG install -y httpd php
  systemctl enable httpd >/dev/null 2>&1 || true
fi
ok "Packages installed"

# --- 2. Copy the app into place -------------------------------------------
say "Copying the app to $APPDIR"
mkdir -p "$APPDIR"
cp -f "$SRC/index.html" "$SRC/api.php" "$SRC/seed.json" "$APPDIR/"
mkdir -p "$APPDIR/data"
[ -f "$SRC/data/.htaccess" ] && cp -f "$SRC/data/.htaccess" "$APPDIR/data/.htaccess"
ok "Files copied"

# If the ledger is stored somewhere other than <app>/data, point api.php at it.
if [ "$DATADIR" != "$APPDIR/data" ]; then
  say "Using custom data folder: $DATADIR"
  mkdir -p "$DATADIR"
  # Rewrite the $DATA_DIR line in api.php to the absolute path.
  sed -i "s|^\$DATA_DIR = .*;|\$DATA_DIR = '$DATADIR';|" "$APPDIR/api.php"
  ok "api.php pointed at $DATADIR"
fi

# --- 3. Permissions (Apache must be able to write the data folder) ---------
say "Setting permissions"
chown -R "$APACHE_USER:$APACHE_USER" "$DATADIR"
chmod -R 775 "$DATADIR"
ok "$DATADIR is writable by $APACHE_USER"

# --- 4. Make Apache listen on the chosen port ------------------------------
say "Configuring Apache to listen on port $PORT"
if [ "$FAMILY" = debian ]; then
  PORTS_FILE=/etc/apache2/ports.conf
  grep -qE "^\s*Listen\s+$PORT(\s|$)" "$PORTS_FILE" || echo "Listen $PORT" >> "$PORTS_FILE"
  VHOST=/etc/apache2/sites-available/ledger.conf
  cat > "$VHOST" <<EOF
<VirtualHost *:$PORT>
    DocumentRoot $APPDIR
    <Directory $APPDIR>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/ledger_error.log
    CustomLog \${APACHE_LOG_DIR}/ledger_access.log combined
</VirtualHost>
EOF
  a2enmod php* >/dev/null 2>&1 || true
  a2ensite ledger >/dev/null 2>&1 || true
  ok "Virtual host enabled on port $PORT"
else
  # RHEL: ensure a global Listen line, and drop a vhost conf.
  grep -qE "^\s*Listen\s+$PORT(\s|$)" /etc/httpd/conf/httpd.conf || echo "Listen $PORT" >> /etc/httpd/conf/httpd.conf
  cat > /etc/httpd/conf.d/ledger.conf <<EOF
<VirtualHost *:$PORT>
    DocumentRoot $APPDIR
    <Directory $APPDIR>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog /var/log/httpd/ledger_error.log
    CustomLog /var/log/httpd/ledger_access.log combined
</VirtualHost>
EOF
  ok "Virtual host written to /etc/httpd/conf.d/ledger.conf"
fi

# --- 5. SELinux (RHEL family) ----------------------------------------------
if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce)" != "Disabled" ]; then
  say "Configuring SELinux"
  # Allow Apache to bind the custom port.
  if command -v semanage >/dev/null 2>&1; then
    semanage port -a -t http_port_t -p tcp "$PORT" 2>/dev/null \
      || semanage port -m -t http_port_t -p tcp "$PORT" 2>/dev/null || true
    ok "Port $PORT labelled http_port_t"
  else
    warn "semanage not available — if Apache fails to bind port $PORT, run: semanage port -a -t http_port_t -p tcp $PORT"
  fi
  # Allow Apache to read+write the data folder.
  if command -v semanage >/dev/null 2>&1; then
    semanage fcontext -a -t httpd_sys_rw_content_t "$DATADIR(/.*)?" 2>/dev/null || true
  fi
  command -v restorecon >/dev/null 2>&1 && restorecon -R "$DATADIR" 2>/dev/null || \
    chcon -R -t httpd_sys_rw_content_t "$DATADIR" 2>/dev/null || true
  ok "SELinux allows Apache to write $DATADIR"
fi

# --- 6. Firewall -----------------------------------------------------------
say "Opening the firewall for port $PORT"
if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
  ufw allow "$PORT"/tcp >/dev/null 2>&1 || true
  ok "ufw allows $PORT/tcp"
elif command -v firewall-cmd >/dev/null 2>&1 && systemctl is-active --quiet firewalld; then
  firewall-cmd --permanent --add-port="$PORT"/tcp >/dev/null 2>&1 || true
  firewall-cmd --reload >/dev/null 2>&1 || true
  ok "firewalld allows $PORT/tcp"
else
  warn "No active ufw/firewalld detected — if you have another firewall, open TCP $PORT manually."
fi

# --- 7. Restart Apache -----------------------------------------------------
say "Restarting Apache"
if [ "$FAMILY" = debian ]; then
  apache2ctl configtest
else
  apachectl configtest
fi
systemctl enable "$APACHE_SVC" >/dev/null 2>&1 || true
systemctl restart "$APACHE_SVC"
ok "$APACHE_SVC restarted"

# --- Done ------------------------------------------------------------------
IP="$(hostname -I 2>/dev/null | awk '{print $1}')"; [ -n "$IP" ] || IP="<server-ip>"
BASENAME="$(basename "$APPDIR")"
printf '\n\033[1;32m============================================================\033[0m\n'
printf '  Chemistry Billing Ledger is live.\n\n'
printf '  Open it at:   \033[1mhttp://%s:%s/\033[0m\n' "$IP" "$PORT"
printf '  (or via host DocumentRoot: http://%s:%s/%s/ )\n' "$IP" "$PORT" "$BASENAME"
printf '\n  Data is stored in: %s\n' "$DATADIR"
printf '  Backups (last 30) in: %s/backups\n' "$DATADIR"
printf '\033[1;32m============================================================\033[0m\n'
