# Lexora Overseas — Engineering Rules & Project Guidelines

## 1. Project Identity & Scope
- **Application**: Lexora Overseas (Milestone 1: Foundation, Web Admin Panel & Bottom-Floor Operations)
- **Visual System**: Option B · Forest and Saffron (`#143A2E` deep forest sidebar, `#F7F4EE` warm alabaster canvas, `#F9AF17` saffron primary accent, `#1F9D67` emerald approval accent, `#D92D4B` crimson rejection accent, crisp `2px` charcoal borders and offset neo-brutalist card shadows).
- **Stack**:
  - **Backend**: Laravel 13 (PHP 8.4+), Laravel Sanctum (TL Mobile API), PhpSpreadsheet (Excel import & error-sheet export)
  - **Frontend**: Inertia.js v3 + React 19 + Tailwind CSS v4 + Lucide React
  - **Database**: MySQL (`utf8mb4_unicode_ci`, strict SQL mode, `DECIMAL(12,3)` weight columns, foreign keys & composite indexes)
  - **Cache / Session / Queue**: Redis (`predis/predis`) with versioned namespace invalidation & automatic resilience
  - **Testing**: PHPUnit 12 (isolated SQLite `:memory:`) + Jest 30 / React Testing Library

## 2. Mandatory Engineering Workflow (Per Feature / Command)
1. **Research & Design First**: Read relevant specs in `docs/` and existing modules/services before modifying code. Verify database invariants, RBAC matrix rules, and cache invalidation keys.
2. **Test-Driven Development (Red -> Green -> Refactor)**:
   - Write unit tests (`tests/Unit`), feature/API integration tests (`tests/Feature`), and React component tests (`tests/frontend`) **before** implementing business logic.
   - Verify tests fail for the expected domain reason (Red).
   - Implement clean, modular Services/Actions/Controllers/Components to pass tests (Green).
   - Refactor for readability, zero duplication, and strict typing without changing test assertions.
3. **Full Verification**: Re-run **all** existing and new PHPUnit and Jest suites plus Vite production build (`npm run build`) after every change.
4. **Scalability & Performance Check**:
   - Enforce eager loading (`with(...)`) — never introduce N+1 queries.
   - Use database transactions (`DB::transaction`) with row-level locks (`lockForUpdate()`) on slip approvals, mix batches, and transfer confirmations.
   - Read summary KPIs and master lists through `StockDeskCacheService` (Redis) and invalidate affected namespaces on every state mutation.
   - Paginate all list views (`Approval Inbox`, `Receipts`, `Stock History`, `Mix Batches`, `Transfers`, `Who Did What`, `Users`).
5. **Post-Code Review & Security Audit**:
   - Review all modified files end-to-end.
   - Audit for OWASP Top 10, authorization bypass, self-approval, tenant/house scoping leaks, mass assignment, and file upload safety. Report findings cleanly without silent workarounds.

## 3. Hard Safety Guardrails
- **Workspace Boundary**: Operate strictly inside the project root; never touch external directories or sibling repos.
- **Database Protection**: Never run `php artisan migrate`, `db:seed`, `migrate:fresh`, `tinker` writes, or raw SQL CLI commands against persistent MySQL without explicit user approval. Automated tests must strictly use `:memory:` SQLite as configured in `phpunit.xml`.
- **Git & Permissions**: Never run `git` write/inspect commands or `chmod`/`chown`/`sudo` automatically without explicit user approval.

## 4. Core Domain Invariants (Milestone 1)
1. **Platform Separation**: `SuperAdmin` and `Admin` access the Web Admin Panel only. `Team Leader` (`bottom_tl`, `top_tl`, `mid_tl`) accounts access the Mobile API only and are rejected from Web login (`Team Leaders: please use the mobile app.`).
2. **No Self-Approval**: A user can NEVER approve, semi-approve, or reject any slip they created/weighed (`created_by !== decided_by`).
3. **Slip Weight Conservation**: `gross_weight - tare_weight = net_weight` and at all times `approved_weight + held_weight + rejected_weight + pending_weight = net_weight`.
4. **Append-Only Stock Ledger**: `stock_ledger_entries` rows are immutable (no `UPDATE` or `DELETE`). Corrections insert a new `correction` row referencing the target record with a mandatory `reason`. Raw stock balances per house/product/variant/colour are derived solely from the ledger sum.
5. **Mix Batch Integrity**: Total weight consumed from each raw slip cannot exceed `slip.approved_weight - slip.consumed_weight` (enforced inside `DB::transaction` with `lockForUpdate`). `wastage_weight = total_used_weight - output_weight >= 0`.
6. **In-Transit House Transfers**: Outbound house transfers create `in_transit` memos and deduct source stock immediately; destination house stock is posted **only** when the destination house TL confirms receipt (`confirmed`).
7. **Idempotent Product Excel Import**: Re-importing updates existing product/variant/colour records by `(product_code, variant_name, colour_name)` and never duplicates; invalid rows are skipped and downloadable as an `.xlsx` error sheet.
8. **Immutable Audit Trail (`Who Did What`)**: Every creation, decision, master change, user/permission change, and transfer confirmation writes a `before` / `after` diff row to `audit_logs`.
