# Office Hub — guide for Claude Code

Laravel 13 (PHP 8.3+), MySQL in production, SQLite locally/tests. Timezone Asia/Kolkata. Currency ₹ with Indian grouping (`App\Support\Format::inr`).
The owner is the COO, not a full-time developer: keep explanations short, use tables and bullets.

## How it is built

- **One registry drives every module:** `app/Support/Resources.php` defines each module's fields, validation, list columns, filters, self-service rules and actions (approve / reject / pay / done …).
  `ResourceController` (web) and `Api\ApiController` (mobile) render and enforce it. **To add a field:** migration + entry in Resources. **To add a module:** model + migration + entry.
- **Permissions:** `app/Support/Access.php` (area → roles that view / manage). Admin passes everything. Field-level: `'only' => 'area'` or `'area:manage'` (salary is `hr:manage`).
- **Self-service** (`'self'` key): staff see only their own rows (`scope`) and may edit/delete while pending (`own`). Forced values come from `'defaults'`, so a submitter can never set `status`.
- **Dashboard numbers:** `app/Support/Dashboard.php`, shared by web and `GET /api/dashboard`.
- **Attendance** is custom: `AttendanceController` (HR register, monthly report, my calendar, check-in/out).
- **Dates** use `App\Casts\DateOnly` (stored `Y-m-d`). Use it for every new date column.
- **UI:** Blade, no build step. `public/css/app.css` (tokens + dark mode), `public/js/app.js`. Layout component: `resources/views/components/layout.blade.php`. Phone: bottom tab bar, tables become cards under 640px.
- **PWA:** `public/manifest.webmanifest`, `public/sw.js` (network-first pages, cached shell; bump `CACHE` on CSS/JS changes), `public/offline.html`.

## Commands

```bash
php artisan migrate:fresh --seed   # demo data (local only)
php artisan serve
php artisan test                   # must stay green
php artisan hub:admin "Name" email # create/reset an admin
```

## Rules

- Never commit `.env`, database files or secrets.
- Every new action must check permission inside its `can` closure. Never trust posted `status` / owner fields.
- Keep CHANGELOG.md updated. Deliverable names use `v#_DDMonYY`.
- Production deploy steps: `docs/DEPLOY.md`. API contract: `docs/MOBILE_API.md`. Update both when behaviour changes.

## Ideas not built yet

Payroll export, leave balances per year, holiday calendar, file attachments (bills/receipts), push notifications (FCM), email/WhatsApp reminders via scheduler, audit log, WTS (work tracking) merge.
