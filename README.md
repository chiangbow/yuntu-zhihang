# Yuntu Zhihang — Travel Agency Management System (Open Source)

> **English** · [简体中文](README.zh-CN.md)

> A **native PHP business-management system for small and mid-sized travel agencies**: storefront with tour listings, travel news, custom-trip inquiries and a member area; admin panel covering tours, orders, members, sections, banners, navigation flyout images, Pixabay image picking, backup/restore, an emergency super-admin mechanism and license signature verification.
>
> **Code** is released under the **MIT License**; **documentation** under **CC BY 4.0**. Free for personal and commercial use (see the license section at the end).

- Author: **ChiangBow**
- Contact: **caochiangbow@gmail.com** (questions / bug reports)
- Backend version: **V1.0.0**
- Repositories: [GitHub](https://github.com/chiangbow/yuntu-zhihang) · [Gitee](https://gitee.com/chiangbow/yuntu-zhihang)

---

## Screenshots

> Captured from the bundled demo data — start the site locally with the 3 steps below to reproduce. Click an image for the full-length view (`docs/screenshots/`).

| Storefront home | Tour list (filters + pagination) |
| :---: | :---: |
| [<img src="docs/screenshots/01-home.jpg" width="400" alt="Storefront home">](docs/screenshots/01-home.jpg) | [<img src="docs/screenshots/02-tour-list.jpg" width="400" alt="Tour list">](docs/screenshots/02-tour-list.jpg) |

| Tour detail (calendar pricing + booking) | Custom-trip inquiry form |
| :---: | :---: |
| [<img src="docs/screenshots/03-tour-detail.jpg" width="400" alt="Tour detail">](docs/screenshots/03-tour-detail.jpg) | [<img src="docs/screenshots/04-custom-inquiry.jpg" width="400" alt="Custom inquiry">](docs/screenshots/04-custom-inquiry.jpg) |

| Admin · Tours | Admin · Images / banners (Pixabay picker) |
| :---: | :---: |
| [<img src="docs/screenshots/05-admin-tours.jpg" width="400" alt="Admin tours">](docs/screenshots/05-admin-tours.jpg) | [<img src="docs/screenshots/06-admin-banners.jpg" width="400" alt="Admin banners">](docs/screenshots/06-admin-banners.jpg) |

| Admin · Site settings (branding, theme colors, contact, logo, QR codes) | |
| :---: | :---: |
| [<img src="docs/screenshots/07-admin-settings.jpg" width="400" alt="Admin settings">](docs/screenshots/07-admin-settings.jpg) | Theme colors: business blue / fresh green / gold / Chinese red / quiet black / elegant purple, plus a full grayscale mode. Applied instantly on save. |

---

## Features

**Storefront (visitors / members)**

- Home page: brand navigation, search, destination shortcuts, hero banners, domestic / international / nearby / visa sections, meeting & travel-tip news blocks, custom-trip entry.
- Tour list and detail: filter by section, destination and keyword; cover images, galleries, itinerary, booking.
- News, about page, single-page sections; custom-trip inquiries with an operator follow-up workflow.
- Member area: register / sign in / password reset, my orders, re-booking, points and tiers, messages, profile.
- Image CAPTCHA, duplicate-form checks, XSS filtering, upload validation.

**Admin panel**

- Dashboard, order management (fees, vouchers, messages, payment status).
- Tours, news, sections, categories, destinations; members; custom-inquiry follow-up pipeline.
- Banners and home-page blocks; navigation flyout images with a Pixabay picker and a licensing/source log.
- Site settings (SMTP, Pixabay key, ICP/copyright/theme colors), admins and roles, action log, image usage log.
- Database backup / restore / one-click reset via CLI (with zip-slip protection and an automatic pre-reset backup).
- Emergency super-admin (dual-factor key, fail-closed, never written to the action log) and a license verification page (RSA public-key signature check).

**Technical highlights**

- Native **PHP 8.0+**, **no Composer dependencies** — upload and run.
- **SQLite / MySQL dual-database support**: SQLite works out of the box; MySQL 5.7+ / MariaDB 10.3+ optional.
- Lightweight MVC (`app/core`, `app/models`, `app/views`) with `scripts/router.php` for the built-in dev server; runs on Nginx / Apache / IIS / shared hosting.

---

## Requirements

| Component | Requirement |
| --- | --- |
| PHP | **8.0 or newer** (uses `str_starts_with`, `match`, etc.) |
| PHP extensions | `pdo_sqlite` (default) or `pdo_mysql`, `mbstring`, `json`, `gd`, `fileinfo` (recommended: `zip`, `openssl`) |
| Database | SQLite 3 (default, no service needed) or MySQL 5.7+ / MariaDB 10.3+ |
| Web server | PHP built-in server (local trial), Nginx, Apache or any PHP-capable host |
| Writable paths | `data/`, `public/uploads/`, `public/` |

---

## Quick start (SQLite, 3 steps)

> The release ships with a SQLite **demo database** (`data/vgrxgj4me9.db`) and demo images under `public/uploads/`, so you can run it immediately. No install wizard is needed for a local trial.

```bash
# 1. Go to the project root (the directory containing public/, app/, scripts/)
cd /path/to/project

# 2. Start PHP's built-in server (local trial only — not for production)
php -S 127.0.0.1:8000 -t public scripts/router.php
```

3. Open in a browser:

- Storefront: http://127.0.0.1:8000/
- Admin panel: http://127.0.0.1:8000/admin/

**Production**: point the document root at **`public/`** (not the repository root), otherwise `app/`, `data/` and `scripts/` become reachable and clean URLs 404. Apache uses the bundled `public/.htaccess`; Nginx needs an equivalent `try_files $uri $uri/ /index.php?$query_string;` rule. Details are in `README.zh-CN.md` (section 3) and `docs/双数据库部署与联调说明.md`.

### Demo accounts (for evaluation only — change before going live)

| Role | Username | Password |
| --- | --- | --- |
| Everyday super admin | `admin` | `admin888` |
| Demo admin | `test` | `admin888` |
| Storefront member | `testmember` | `admin888` |

> `administrator` is a locked emergency super-admin that requires the emergency key to activate — use `admin` / `test` for evaluation. Change or disable every demo password before production, and delete `public/install/` after installing.

---

## Project layout

```
app/            # core, models and views (not web-accessible)
data/           # SQLite database, install lock, backups, contracts
docs/           # user manual, dual-database deployment guide, screenshots
public/         # web root: index.php, admin/, assets/, uploads/, install/
scripts/        # router for the built-in server, CLI tools (backup, license)
```

---

## Documentation

- `README.zh-CN.md` — full Chinese README: features, requirements, 3-step start, demo accounts, fresh install, configuration, emergency access and license tooling, deployment notes.
- `docs/使用说明书.md` — combined technical + operator manual (installation, storefront and admin how-tos, backup/restore, emergency admin, security checklist, FAQ). *Chinese.*
- `docs/双数据库部署与联调说明.md` — MySQL deployment, switching between SQLite and MySQL, no-SSH emergency recovery SOP, Nginx/Apache/IIS configs. *Chinese.*
- `THIRD_PARTY_NOTICES.md` — third-party components and assets (jQuery, KinSlideshow, Pixabay images, AI-generated demo images).

## Download

- `yuntu-zhihang-v1.0.0-baseline-20261213.zip` — offline baseline bundle (source + docs + demo DB + demo images + screenshots, 38.64 MB), attached to the GitHub/Gitee release.
- Or clone: `git clone https://github.com/chiangbow/yuntu-zhihang.git`

---

## License

- **Source code**: Copyright (c) 2026 ChiangBow, released under the **MIT License**. Use, modify, distribute and sell freely; keep the copyright and license notice.
- **Documentation and written materials**: Copyright (c) 2026 ChiangBow, released under **CC BY 4.0** — share and adapt with attribution (commercial use allowed).
- **Third-party components and images** remain the property of their respective owners; see `THIRD_PARTY_NOTICES.md`.
- Provided **AS IS**, without warranty of any kind. To the maximum extent permitted by law, the author is not liable for any direct or indirect damages arising from use of this software.