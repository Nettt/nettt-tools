# Upgrade Validation Checklist Template

Copy and adjust for each upgrade project.

---

## Project Information

| Item | Value |
|------|-------|
| **Project Name** | |
| **Upgrade Date** | |
| **Upgrade Branch** | `upgrade/laravel-12-YYYYMMDD` |
| **Database Backup** | |

---

## Version Overview

| Component | Before | After | Status |
|-----------|--------|-------|--------|
| PHP | | | |
| Laravel | | 12.x | |
| Nova | | 5.x | |
| Livewire | | 4.x | |
| Filament | | 5.x | |
| Tailwind | | 4.x | |

---

## Phase 0: Preparation

| Check | Status | Notes |
|-------|--------|-------|
| Git status clean | [ ] | |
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
| `php artisan --version` shows v12 | [ ] | |
| Homepage loads | [ ] | |
| No PHP errors in logs | [ ] | |

---

## Phase 1.5: Slim Skeleton

| Check | Status | Notes |
|-------|--------|-------|
| Custom middleware identified | [ ] | |
| bootstrap/app.php created | [ ] | |
| routes/console.php updated | [ ] | |
| bootstrap/providers.php created | [ ] | |
| AppServiceProvider consolidated | [ ] | |
| config/app.php simplified | [ ] | |
| Old files removed | [ ] | |
| Routes work | [ ] | |
| Schedule commands visible | [ ] | |

---

## Phase 2: Nova 5 (if applicable)

| Check | Status | Notes |
|-------|--------|-------|
| Nova packages updated | [ ] | |
| eminiarts/nova-tabs removed | [ ] | |
| Tabs migrated to Panels | [ ] | |
| Static properties to methods | [ ] | |
| Nova admin loads | [ ] | |
| Resources visible | [ ] | |
| Create/Edit works | [ ] | |
| Flexible content blocks work | [ ] | |
| Media uploads work | [ ] | |

---

## Phase 3: Livewire 4 (if applicable)

| Check | Status | Notes |
|-------|--------|-------|
| Livewire package updated | [ ] | |
| Listeners to #[On()] attributes | [ ] | |
| JavaScript events updated | [ ] | |
| Components load | [ ] | |
| Events trigger correctly | [ ] | |
| Interactive elements work | [ ] | |

---

## Phase 4: Filament 5 (if applicable)

| Check | Status | Notes |
|-------|--------|-------|
| Filament package updated | [ ] | |
| Panel configuration updated | [ ] | |
| Resources updated | [ ] | |
| Admin panel loads | [ ] | |
| CRUD operations work | [ ] | |

---

## Phase 5: Tailwind 4 (if applicable)

| Check | Status | Notes |
|-------|--------|-------|
| Tailwind v4 installed | [ ] | |
| Configuration migrated | [ ] | |
| npm run build successful | [ ] | |
| Styling correct | [ ] | |
| Dark mode works (if present) | [ ] | |

---

## Phase 6: Final Testing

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
