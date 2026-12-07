# Security & Scalability Architecture

## 1. Security Controls
- **Server-Side RBAC & Platform Enforcement**:
  - `EnsurePlatformAccess`: Blocks `mobile`-platform TL accounts from Web sessions and blocks unauthorized roles from `api/v1/tl/*` routes.
  - `EnsureUserHasRole` & `EnsureUserHasPermission`: Enforces role, user override, and house scope on every route; never relies on UI hiding alone.
  - `Admin` is blocked from `People & Places` endpoints (`/people/*`) and `change_permissions` is permanently locked for non-SuperAdmins.
- **Anti-Self-Approval**: `SlipApprovalService` throws `AuthorizationException` if `authUser->id === slip->created_by`.
- **House Scoping**: Bottom-floor TLs can only read/create receipts, slips, mix batches, and confirm inbound transfers for their linked `houses`.
- **Upload & Excel Hardening**: Restricts MIME/extension (`.xlsx`, `.xls`, `.csv`), size limit, formula-injection sanitization on Excel error-sheet export (`=`, `+`, `-`, `@` prefix escaping), and non-executable local disk storage.
- **CSRF, XSS, Mass Assignment & SQL Injection**: Session CSRF protection on Inertia routes, Sanctum Bearer tokens with rate-limiting on API routes, explicit `$fillable` models, Eloquent parameterized queries, and React automatic escaping.

## 2. Scalability & Concurrency
- **Atomic Row Locking**: Slip decisions, mix batch slip deductions, and transfer confirmations execute inside `DB::transaction()` with `lockForUpdate()`, eliminating race conditions when two TLs attempt to consume the same slip weight simultaneously.
- **Network Drop Idempotency**: Mobile TL write endpoints (`POST /api/v1/tl/receipts`, `/slips`, `/mix-batches`, `/transfers`, `/transfers/{id}/confirm`) enforce unique `idempotency_key` handling to prevent duplicate ledger mutations on retry.
- **Query Discipline**: Indexed filter columns, cursor/offset pagination on all operational tables, and Redis caching (`StockDeskCacheService`) for dashboard KPIs and master lookups.
