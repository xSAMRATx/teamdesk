# TeamDesk — Multi-Tenant HR SaaS

Personal project: one HR software, many companies. Each company gets an isolated
workspace with its own members, departments, attendance, leave and announcements,
plus Free/Pro subscription plan limits.

## Stack

- Laravel 13 API (raw, no starter kit) + Sanctum
- React 19 + TypeScript + Vite + React Router + TanStack Query
- Tailwind CSS 4, dark/light mode, reusable UI components (shared pattern with SamMart)
- Stripe hosted Checkout for demo billing — verified webhook only upgrades a plan

## Features

- Register/login, create workspace, switch between workspaces
- Member invite by email/link, role change (owner/admin/manager/employee), remove member
- Tenant isolation: another company's data returns 404 (covered by tests)
- Departments (create/rename/delete) + employee profiles, workspace rename, profile page
- Attendance check-in/out, daily list, monthly summary
- Leave types (create/edit days) with yearly balance, apply/approve/reject/cancel, overlap protection
- Pinned announcements, audit log (owner/admin tab in the UI)
- Free plan 5 members / Pro plan 50 members (plan config is the single source)
- Demo checkout when no Stripe key is set; signed webhook handler does the upgrade
- Paid period expiry: `php artisan teamdesk:expire-subscriptions` (scheduled daily; needs the Laravel scheduler cron) downgrades expired workspaces to Free — existing members stay, new invites follow the Free limit
- Super admin: tenant list, plan/status, suspend/activate
- Queued email notifications for invites and leave decisions

## Run locally (PHP 8.3+)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
```

Demo accounts (password: `password`):

| Role | Email |
|---|---|
| Super admin | super@teamdesk.test |
| Acme owner (Pro) | owner@acme.test |
| Acme employee | employee@acme.test |
| Beta owner (Free) | owner@beta.test |
| Beta employee | employee@beta.test |

## Tests

```bash
php artisan test
npm run typecheck
npm run build
```

## CI/CD + live demo

Workflow files are prepared in `docs/github-actions/` (copy to `.github/workflows/`
to activate). Free demo deploy prep: `Dockerfile`, `render.yaml`, `docs/DEPLOYMENT.md`.
