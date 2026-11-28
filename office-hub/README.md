# Office Hub — HR · Finance · Admin

One web app for the office's daily admin work, built on **Laravel 13 + MySQL**.
It works in any browser and **installs on phones like an app** (PWA). A JSON API is also included for a future Play Store / App Store app.

## What's inside

| Area | Screens |
|---|---|
| **Dashboard** | Check-in / check-out, my tasks, my leave & claims, approvals queue (approve / reject in one tap), people today, money summary, 6-month spend chart, spend by category, payments due this week, assets needing attention, notices |
| **HR** | Employees · Daily attendance register (tap P / WFH / ½ / L / A) · Monthly attendance report (paid days) · Leave requests with approval (approved leave is marked in attendance automatically) |
| **Finance** | Expense claims (submit → approve → mark paid) · Bills: payables & receivables, due / overdue / settled |
| **Admin** | Tasks (assign, due dates, mark done) · Assets (who has what, warranty alerts) · Vendors (with GSTIN) · Notices |
| **Setup** | Departments · Users & roles |

Every list has search, filters and **Excel (CSV) download**.

## Roles

| Role | Can do |
|---|---|
| **Admin** | Everything, incl. users & roles |
| **Manager** | See all areas, approve leave and claims, see all tasks (no salaries) |
| **HR** | Employees (incl. salary), attendance, leave approval, departments, notices |
| **Finance** | Bills, approve and pay claims |
| **Office admin** | Assets, vendors |
| **Staff** | Self-service: check in/out, own attendance, apply for leave, submit claims, own tasks |

Nobody can approve their own claim. Rules live in `app/Support/Access.php`.

## Try it on your computer

Needs PHP 8.3+ and Composer.

```bash
cd office-hub
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed        # loads DEMO data
php artisan serve                 # open http://127.0.0.1:8000
```

Demo sign-ins (password `password`): `admin@` · `manager@` · `hr@` · `finance@` · `office@` · `staff@example.com`

## On the server

See **[docs/DEPLOY.md](docs/DEPLOY.md)**. In short: Nginx + PHP-FPM + MySQL 8, HTTPS on a domain, then `php artisan hub:admin "Your Name" you@company.com` to create the first admin.

## Mobile

- **Now:** open the site on the phone → browser menu → **Add to Home screen / Install app**. It opens full-screen with its own icon and a bottom tab bar.
- **Later (store app):** the API in **[docs/MOBILE_API.md](docs/MOBILE_API.md)** gives sign-in tokens, dashboard, all modules, approvals and check-in, so a Flutter / React Native app can be built without changing the server.

## Tests

```bash
php artisan test
```
