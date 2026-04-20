# Upgrade Validation Checklist - Laravel 13

Copy and adjust for each upgrade project.

---

## Project Information

| Item | Value |
|------|-------|
| **Project Name** | |
| **Upgrade Date** | |
| **Upgrade Branch** | `upgrade/laravel-13-YYYYMMDD` |
| **Database Backup** | |

---

## Version Overview

| Component | Before | After | Status |
|-----------|--------|-------|--------|
| PHP | | >= 8.3 | |
| Laravel | 12.x | 13.x | |
| PHPUnit | | 12.x | |
| Pest | | 4.x | |
| Tinker | | 3.x | |

---

## Phase 0: Preparation

| Check | Status | Notes |
|-------|--------|-------|
| Git status clean | [ ] | |
| PHP 8.3+ confirmed | [ ] | |
| Upgrade branch created | [ ] | |
| Database backup made | [ ] | |
| Package compatibility checked | [ ] | |
| User confirmation | [ ] | |

---

## Phase 1: Laravel Framework

| Check | Status | Notes |
|-------|--------|-------|
| composer.json updated | [ ] | |
| composer update --dry-run successful | [ ] | |
| composer update successful | [ ] | |
| Caches cleared | [ ] | |
| npm install successful | [ ] | |
| npm run build successful | [ ] | |
| `php artisan --version` shows v13 | [ ] | |
| Homepage loads | [ ] | |
| No PHP errors in logs | [ ] | |

---

## Phase 2: Security - CSRF Middleware

| Check | Status | Notes |
|-------|--------|-------|
| VerifyCsrfToken references found | [ ] | |
| Renamed to PreventRequestForgery | [ ] | |
| bootstrap/app.php updated | [ ] | |
| Route middleware references updated | [ ] | |
| Test references updated | [ ] | |
| Forms submit correctly | [ ] | |
| Webhooks accessible | [ ] | |

---

## Phase 3: Cache & Session

| Check | Status | Notes |
|-------|--------|-------|
| serializable_classes added to config | [ ] | |
| Cache prefix pinned in .env | [ ] | |
| Session cookie pinned in .env | [ ] | |
| Custom cache stores updated (touch) | [ ] | |
| Cache operations work | [ ] | |
| Sessions persist (login/logout) | [ ] | |

---

## Phase 4: Eloquent & Database

| Check | Status | Notes |
|-------|--------|-------|
| Model boot methods checked | [ ] | |
| Polymorphic pivots verified | [ ] | |
| DELETE with JOIN tested | [ ] | |
| Container nullable injection checked | [ ] | |
| Database operations work | [ ] | |

---

## Phase 5: Queue & Events

| Check | Status | Notes |
|-------|--------|-------|
| JobAttempted listeners updated | [ ] | |
| QueueBusy listeners updated | [ ] | |
| Custom queue drivers updated | [ ] | |
| Queue jobs process correctly | [ ] | |

---

## Phase 6: Miscellaneous

| Check | Status | Notes |
|-------|--------|-------|
| Domain route precedence checked | [ ] | |
| Password reset subject updated | [ ] | |
| Pagination views updated | [ ] | |
| Js::from unicode checked | [ ] | |
| Manager::extend callbacks checked | [ ] | |
| String factory in tests checked | [ ] | |
| Schedule deferral checked | [ ] | |
| Contract methods added | [ ] | |

---

## Phase 9: Final Testing

### Frontend

| Functionality | Status | Notes |
|---------------|--------|-------|
| Homepage | [ ] | |
| Navigation | [ ] | |
| Forms | [ ] | |
| Search function | [ ] | |
| Product pages | [ ] | |
| Shopping cart | [ ] | |
| Checkout | [ ] | |
| Account pages | [ ] | |
| Mobile responsive | [ ] | |

### Backend/Admin

| Functionality | Status | Notes |
|---------------|--------|-------|
| Login | [ ] | |
| Dashboard | [ ] | |
| Orders management | [ ] | |
| Products management | [ ] | |
| Users management | [ ] | |
| Pages management | [ ] | |
| Settings | [ ] | |
| Media library | [ ] | |

### API (if present)

| Endpoint | Status | Notes |
|----------|--------|-------|
| GET endpoints | [ ] | |
| POST endpoints | [ ] | |
| Auth endpoints | [ ] | |
| Webhook endpoints | [ ] | |

### Background Processes

| Process | Status | Notes |
|---------|--------|-------|
| Queue workers | [ ] | |
| Scheduled commands | [ ] | |
| Email notifications | [ ] | |

---

## Sign-off

| Item | Date | By |
|------|------|-----|
| Development complete | | |
| QA testing complete | | |
| Client approval | | |
| Production deployment | | |

---

## Notes & Issues

<!-- Document any issues and solutions here -->

### Issue 1:

**Description:**

**Solution:**

### Issue 2:

**Description:**

**Solution:**
