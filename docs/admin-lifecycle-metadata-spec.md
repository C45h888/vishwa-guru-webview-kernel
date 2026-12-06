# SPEC — Pass 6: Admin Lifecycle & Metadata Surface

> Status: **DRAFT — awaiting owner sign-off before implementation.**
> Scope-closure pass for the Phase 4 Admin Kernel. Structurally coherent
> with Passes 1–3 (campaigns + events authoring). No new domain modules.
> Everything below is written against the *actual* contracts, services,
> repositories, migrations and Svelte surfaces already in the tree.

---

## 0. Why this pass exists

The admin kernel is functionally complete for its declared Pass 1–3 scope
(create / read / update + image upload + end-event) but is **thin** in three
respects the owner has confirmed are real gaps:

1. **No destructive/lifecycle action.** A mis-created campaign or event can
   never be removed. There is no `delete()` in any contract, service, repo or
   route. Campaigns additionally have no "unpublish" shortcut.
2. **Metadata is a dead surface.** The `CampaignDraftInput` / `EventDraftInput`
   DTOs, the FormRequest validation and the `metadata` column all carry a JSON
   metadata map — but **no admin form field binds to it**. It is un-writable.
3. **No visibility/feedback.** Admin Index pages are unfiltered paginated dumps.
   Audit fields (`created_by` / `updated_by` / timestamps) are stamped but never
   rendered. There is no state filter/search.

This pass closes exactly those three. It does **not** add: Notifications,
`audit_events` wiring, WYSIWYG content, multi-tenant anything, user management.

---

## 1. Design decisions (derived from the real schema)

### 1.1 Delete = SOFT delete. Non-negotiable for campaigns.

`donations.campaign_id` and `receipts.campaign_id` are `ON DELETE RESTRICT`
(`2026_07_16_000002_k_bootstrap_create_v1_schema_sqlite.php`). A campaign that has
received money is **physically undeletable** — and that is correct: financial
integrity outranks convenience. Soft-delete preserves the money↔campaign join
while removing the row from every public and admin list.

Both `campaigns.deleted_at` and `events.deleted_at` columns **already exist**.
No migration is needed to add them.

Doctrine:
- `delete()` sets `deleted_at = now`, `updated_by = <admin>`, `updated_at = now`.
- A soft-deleted row is invisible to **all** read paths (public + admin).
- `end()` on events is unchanged and orthogonal (it is a *state* action, not a
  lifecycle/visibility action).
- **Restore** is in scope (`restore()` clears `deleted_at`) so a mis-click is
  recoverable. This is cheap and matches the single-admin, low-risk model.

### 1.2 The slug unique index must become truly partial (schema fix required)

Today `campaigns_slug_live_idx` / `events_slug_live_idx` are **full** `UNIQUE(slug)`.
Under a full unique index, soft-deleting a row leaves its slug reserved forever,
so the admin could never re-create "summer-appeal-2026" after deleting it. That
is unacceptable for a single-admin authoring surface.

**Decision:** convert both indexes to true partial unique indexes
`WHERE deleted_at IS NULL` (matching what `AGENTS.md` already *claims* and what
the CMS `static_pages_slug_live_idx` already *does*). This is a small, safe,
guarded migration (drop index + recreate partial). It also removes an existing
AGENTS.md↔schema drift.

> ⚠️ This is the one place a migration is required. Everything else in the
> delete story is application-layer only because the columns already exist.

### 1.3 Metadata becomes a first-class editable field

The backend already round-trips `metadata` (column ↔ DTO ↔ validation). The
only missing piece is the **form binding + a JSON-safe input widget**. Spec:

- Admin form gets a **key/value metadata editor** (repeatable rows: key text +
  value text), serialised to a JSON object on submit.
- Backend continues to accept `metadata` as `array<string,mixed>` — **no
  contract change needed**. Validation stays at the FormRequest boundary
  (already present: `metadata` => `array`, `metadata.*` typed loosely).
- The public render surfaces remain unchanged (metadata is presentation-only
  enrichment consumed by `PublicMediaPresentationService` / query DTOs).

---

## 2. Capability table AFTER this pass

| Surface | Create | Read/List | Update | Delete (soft) | Restore | Special |
|---|---|---|---|---|---|---|
| Campaigns | ✅ | ✅ + filter | ✅ | ✅ **new** | ✅ **new** | cover upload, metadata editor |
| Events    | ✅ | ✅ + filter | ✅ | ✅ **new** | ✅ **new** | banner upload, end-event, metadata editor |
| Dashboard | — | ✅ | — | — | — | + "recently updated" + deleted count |

---

## 3. Work breakdown (exact files)

### 3.1 Migration (the ONLY schema change)

**New file** `database/migrations/2026_<date>_k_campaigns_partial_slug_unique_soft_delete.php`

- Kernel: `campaigns` (owns campaigns) + a sibling `k_events_` file, **or** one
  `k_bootstrap_` file doing both (owner's call — see §6 Open Questions).
- Down/Up guarded (savepoint) per house style.
- Action per table (`campaigns`, `events`):
  1. `DROP INDEX <table>_slug_live_idx`
  2. `CREATE UNIQUE INDEX <table>_slug_live_idx ON <table>(slug) WHERE deleted_at IS NULL`
- PG + SQLite parity (raw `DB::statement`, matching existing partial-index
  pattern in `k_cms_create_cms_tables_sqlite.php:135`).

### 3.2 Contracts (extend, do not break)

`app/Campaigns/Contracts/CampaignAuthoringContract.php`
`app/Events/Contracts/EventAuthoringContract.php`

Add **two** methods to each (mirroring `end()`'s idempotent shape):

```php
/** Soft-delete: sets deleted_at. Idempotent. Returns null when row absent. */
public function delete(string $id): ?CampaignDetailDTO;   // EventDetailDTO for events

/** Restore: clears deleted_at. Idempotent. Returns null when row absent. */
public function restore(string $id): ?CampaignDetailDTO;
```

`CampaignDraftInput` / `UpdateInput` and `EventDraftInput` / `UpdateInput` are
**unchanged** — they already carry `metadata`.

### 3.3 Services

`app/Campaigns/Services/CampaignAuthoringService.php`
`app/Events/Services/EventAuthoringService.php`

Implement `delete()` / `restore()`:
- Stamp `updated_by` from the current authenticated admin (same private helper
  the create/update paths use — no controller-supplied actor, per doctrine).
- Delegate persistence to the repository (`delete`/`restore` below).
- Idempotent: deleting an already-deleted row / restoring a live row returns the
  row unchanged (mirrors `EventAuthoringService::end`).

### 3.4 Repositories

`app/Campaigns/Domain/Repositories/CampaignRepositoryContract.php` (+ Eloquent impl)
`app/Events/Domain/Repositories/EventRepositoryContract.php` (+ Eloquent impl)

Add:
```php
public function softDelete(string $id): ?CampaignDetailDTO;
public function restore(string $id): ?CampaignDetailDTO;
```
And **thread `WHERE deleted_at IS NULL` through every existing read** (`findById`,
`findBySlug`, `findByIdIncludingDrafts`, `listDisplayable`, `listFeatured`,
`listAllIncludingDrafts`, `listUpcoming`, `listPast`, `listAll`). Currently these
do NOT filter `deleted_at` — that is the actual bug this pass fixes.

> Note: `listAllIncludingDrafts` keeps surfacing drafts but must now also exclude
> soft-deleted rows (deleted ≠ draft). A separate `listDeleted()` powers the
> admin "trash" view for restore.

### 3.5 Controllers + routes (thin, PRG)

New under `app/Http/Controllers/Admin/{Campaigns,Events}/`:
- `DeleteController.php`  → `POST /admin/{resource}/{id}/delete` → redirect + status flash
- `RestoreController.php` → `POST /admin/{resource}/{id}/restore` → redirect + status flash

(POST, not DELETE-verb, matching `EndController`'s house convention and the PRG
rule in `routes/admin.php`.)

`routes/admin.php`: add 4 routes inside the existing `[web, auth, admin]` group.

`IndexController` (both): accept `?state=` / `?q=` / `?trash=1` query params, pass
to repository. Stay thin — no query-building in the controller.

### 3.6 FormRequests

`app/Http/Requests/Admin/{Campaigns,Events}/` — **no state-machine change**.
Only tighten `metadata` validation if desired (`metadata` => `array`,
`metadata.*.key` => `string`, `metadata.*.value` => `nullable|string`). The
metadata editor serialises to `metadata: {k: v}` before submit so the existing
`array` rule holds.

### 3.7 Svelte (Inertia 5 + bits-ui, no Blade/Alpine)

- `resources/js/domains/admin/campaigns/CampaignForm.svelte`
  `resources/js/domains/admin/events/EventForm.svelte`
  → add the **metadata key/value editor** (repeatable rows, Add/Remove, bound to
    `$form.metadata`, serialised to an object on submit). No new dependency.
- `resources/js/domains/admin/{campaigns,events}/Index.svelte`
  → add **state filter tabs + search box + a "Trash" toggle**, and per-row
    **Delete** (confirm modal, mirrors `Edit.svelte`'s end-event modal) and
    **Restore** (in trash view).
- `resources/js/domains/admin/Dashboard.svelte` → optional "recently updated" tile
  + deleted-rows count (low priority; can defer).
- Reuse `AdminLayout` / `AdminNav` untouched.

### 3.8 Docs (same-commit rule)

- `AGENTS.md` → add **"Pass 6 — Admin Lifecycle & Metadata"** section, and fix the
  §Payment/§Database claim that slug indexes are partial (they become true
  partial in this pass).
- `app/Campaigns/Kernel.md` + `app/Events/Kernel.md` → add `delete`/`restore` to
  the contract surface + the new outbound nothing (no new cross-kernel edge).
- No `Kernel.md` for Admin (it is not a kernel — it delegates to Campaigns +
  Events contracts, per the §"Architectural invariants").

---

## 4. Test plan (mirror the existing 17 admin/auth test files)

`tests/Feature/Admin/Campaigns/DeleteControllerTest.php`
`tests/Feature/Admin/Campaigns/RestoreControllerTest.php`
`tests/Feature/Admin/Events/DeleteControllerTest.php`
`tests/Feature/Admin/Events/RestoreControllerTest.php`
`tests/Unit/Campaigns/CampaignAuthoringServiceDeleteTest.php` (+ events)

Coverage cases (each must pass):
1. Soft-delete hides row from **public** list + show.
2. Soft-delete hides row from **admin** list (but appears in trash view).
3. A campaign **with donations/receipts** soft-deletes successfully (this is the
   whole point — hard-delete would be DB-blocked).
4. `delete()` is idempotent; `restore()` is idempotent.
5. **Slug reuse after delete** works (proves the partial index migration).
6. `deleted_at IS NULL` filter is enforced on every read (regression).
7. Metadata round-trips: create with metadata → edit → metadata persists.
8. Auth guard: non-admin / guest gets 403 / redirect on the 4 new routes.
9. `created_by` / `updated_by` stamped by the service, never by the controller.

---

## 5. Explicit non-goals (do NOT build)

- Hard delete / cascade. Blocked by `ON DELETE RESTRICT` and would violate
  financial integrity.
- `audit_events` table wiring (still deferred to its own pass).
- WYSIWYG / markdown content editing, image-in-content.
- User management / password reset UI (single env-driven admin, by design).
- Notifications / receipt delivery.
- Multi-tenant anything.

---

## 6. Open questions for the owner (blockers to sign-off)

1. **Migration ownership:** one `k_bootstrap_` migration covering both
   `campaigns` + `events` index fixes, or two kernel-owned files
   (`k_campaigns_`, `k_events_`)? I recommend **two kernel-owned** files to match
   the "pick the kernel that owns the table" rule.
2. **Restore in scope?** I included it (cheap, prevents permanent mis-click). Say
   the word if you'd rather delete be one-way for now.
3. **Metadata editor shape:** free key/value rows (my default) vs. a single
   JSON textarea (simpler, but error-prone). Which do you want?
4. **Dashboard additions** (recently-updated tile + deleted count) — build now or
   defer to a later polish pass?
5. Confirm the **partial-index schema fix** (§1.2) is acceptable — it is the only
   migration in this pass and it also removes an existing AGENTS.md↔schema drift.

Once you answer §6, I'll convert this DRAFT into the concrete implementation
(commit-ordered, with the exact diffs) and start building.
