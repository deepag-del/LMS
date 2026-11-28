# Deploying Office Hub on your Linux server

Written for **Ubuntu 22.04 / 24.04** with Nginx. Ask IT to run these steps, or send this page with the server details to Claude Code to adapt.

## 0. Before you start

| Need | Why |
|---|---|
| A domain, e.g. `hub.yourcompany.com`, with a DNS **A record** pointing to the server's public IP | HTTPS, phone install and the mobile app need a name, not a bare IP |
| Ports **80** and **443** open; **22** only from the office IP; **3306 closed** to the internet | Security |
| PHP **8.3+** (Laravel 13 requires it), MySQL **8** (or MariaDB 10.6+), Nginx, Composer, Git | Runtime |

## 1. Install packages (once)

```bash
sudo apt update
sudo apt install -y nginx mysql-server git unzip \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
```

## 2. Database

```bash
sudo mysql
```
```sql
CREATE DATABASE office_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'office_hub'@'localhost' IDENTIFIED BY 'CHOOSE-A-LONG-PASSWORD';
GRANT ALL ON office_hub.* TO 'office_hub'@'localhost';
EXIT;
```

## 3. Code

```bash
sudo mkdir -p /var/www && cd /var/www
sudo git clone <repo-url> office-hub-src && sudo ln -s /var/www/office-hub-src/office-hub /var/www/office-hub
cd /var/www/office-hub
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env
sudo php artisan key:generate
```

Edit `.env` (`sudo nano .env`):

```ini
APP_NAME="Office Hub"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hub.yourcompany.com
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=office_hub
DB_USERNAME=office_hub
DB_PASSWORD=CHOOSE-A-LONG-PASSWORD

SESSION_DRIVER=database
SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
```

Then:

```bash
sudo php artisan migrate --force
sudo php artisan hub:admin "Your Name" you@yourcompany.com   # prints a temporary password
sudo php artisan config:cache && sudo php artisan route:cache && sudo php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

Do **not** run `db:seed` on the server: that would load the demo people and money.

## 4. Nginx

`/etc/nginx/sites-available/office-hub`:

```nginx
server {
    listen 80;
    server_name hub.yourcompany.com;
    root /var/www/office-hub/public;
    index index.php;
    client_max_body_size 10M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy "strict-origin-when-cross-origin";

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /sw.js { add_header Cache-Control "no-cache"; try_files $uri =404; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/office-hub /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

## 5. HTTPS (free, auto-renewing)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d hub.yourcompany.com
```

## 6. Scheduler (one cron line)

Not used yet, but add it now so future reminders work: `sudo crontab -u www-data -e`

```
* * * * * cd /var/www/office-hub && php artisan schedule:run >> /dev/null 2>&1
```

## 7. Daily backup

`/etc/cron.d/office-hub-backup`:

```
30 1 * * * root mysqldump --single-transaction office_hub | gzip > /var/backups/office_hub_$(date +\%F).sql.gz && find /var/backups -name 'office_hub_*.sql.gz' -mtime +30 -delete
```

Copy `/var/backups` off the server too (another machine or cloud storage). A backup on the same disk doesn't survive a disk failure.
Test a restore once: `gunzip -c file.sql.gz | mysql office_hub_test`.

## 8. Updating to a new version

```bash
cd /var/www/office-hub-src && sudo git pull
cd /var/www/office-hub
sudo composer install --no-dev --optimize-autoloader
sudo php artisan migrate --force
sudo php artisan config:cache && sudo php artisan route:cache && sudo php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

## 9. Phones

Staff open `https://hub.yourcompany.com` once on their phone:

- **Android (Chrome):** menu ⋮ → **Install app**
- **iPhone (Safari):** Share → **Add to Home Screen**

## First-day checklist

1. Sign in as admin → **Setup → Departments**: add yours.
2. **Users & roles**: create a login for each HR / finance / office / manager person, then staff.
3. **HR → Employees**: add employees and link each to their login ("Login account").
4. Change your own password under **My account**.
