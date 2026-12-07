# Lexora Overseas — Milestone 1 Technical Architecture

## 1. Overview
Lexora Overseas Milestone 1 delivers:
1. **Web Admin Panel** (Laravel 13 + Inertia.js v3 + React 19 + Tailwind CSS v4) implementing all 21 screens of **Option B · Forest and Saffron** for `SuperAdmin` and `Admin`.
2. **Bottom-Floor TL Mobile REST API** (Laravel Sanctum `/api/v1/*`) supporting receipt/slip weighing, mix batch creation, house transfers, sale stock-outs, and house TL receipt confirmation with idempotency protection.

## 2. Layered Backend Architecture (`app/`)
- **`app/Enums/`**: Strongly typed PHP 8.4 backed enums (`UserRole`, `Platform`, `DepartmentCode`, `SlipStatus`, `LedgerEntryType`, `TransferType`, `TransferStatus`, `PartyType`, `AuditAction`).
- **`app/Models/`**: Eloquent models with explicit `$fillable`, casts (`decimal:3`, enums, `array`), scoped queries, and immutability guards on `StockLedgerEntry` and `AuditLog`.
- **`app/Services/`**:
  - `Cache/StockDeskCacheService`: Redis-backed versioned namespace caching with fail-safe fallback and distributed locks.
  - `Auth/PermissionService`: Evaluates 3-tier RBAC (`Role` default + `User` override + `House` scope) with SuperAdmin protection (`change_permissions` locked for Admin).
  - `Inventory/SlipApprovalService`: Atomic slip decision engine (`approve`, `semi_approve` [full/half/custom], `reject`, held-weight follow-up) updating slip splits, posting `in` ledger entries, and recording audit diffs.
  - `Inventory/StockLedgerService`: Append-only ledger writer, house stock aggregator, and ledger correction poster.
  - `Inventory/MixBatchService`: Validates remaining approved weight per slip with `SELECT ... FOR UPDATE`, computes wastage, posts `out` ledger entries, and links batch->slip provenance.
  - `Inventory/TransferService`: Creates house transfers (`in_transit`) or client sales (`sent_to_client`), enforces stock availability, and executes destination confirmation (`confirmed` + destination `in` ledger entry).
  - `Masters/ProductExcelImportService`: 4-step PhpSpreadsheet parser (`Upload -> Match Columns -> Check Rows -> Done`), preview classifier (`new`, `update`, `problem`), non-duplicating upsert, and `.xlsx` error sheet exporter.
  - `Audit/AuditLogger`: Writes immutable `audit_logs` entries with normalized `before` / `after` field diffs.
- **`app/Http/Controllers/Web/`**: Thin Inertia controllers returning strictly authorized, paginated, cached props.
- **`app/Http/Controllers/Api/V1/`**: Sanctum JSON controllers for Bottom-Floor TL mobile operations with `Idempotency-Key` enforcement.
- **`app/Http/Requests/`**: FormRequest validation for every write endpoint.
- **`app/Http/Middleware/`**: `HandleInertiaRequests`, `EnsurePlatformAccess`, `EnsureUserHasRole`, `EnsureUserHasPermission`.

## 3. Frontend Architecture (`resources/js/`)
- **`Layouts/AppShell.jsx`**: Forest sidebar (`#143A2E`), role-aware menu filtering (Admin hides `People & Places`), house selector pill, live pending count badge, top breadcrumb bar, and active user pill.
- **`components/ui/`**: Reusable shadcn-style primitives styled with Forest & Saffron neo-brutalist tokens (`Button`, `Card`, `Badge`, `Input`, `SelectPill`, `Modal`, `Drawer`, `DataTable`, `StatCard`, `Toast`).
- **`Pages/`**:
  - `Auth/Login.jsx`
  - `Dashboard/Home.jsx`
  - `Approvals/Inbox.jsx` & `Approvals/ReviewSlip.jsx`
  - `Stock/Receipts.jsx`, `Stock/RawStock.jsx`, `Stock/StockHistory.jsx`, `Stock/MixBatches.jsx`, `Stock/Transfers.jsx`
  - `Masters/Products.jsx`, `Masters/EditProduct.jsx`, `Masters/ImportExcel.jsx`, `Masters/ClientsSuppliers.jsx`, `Masters/DeliveryPersons.jsx`
  - `Admin/Users.jsx`, `Admin/EditUser.jsx`, `Admin/RolesPermissions.jsx`, `Admin/Houses.jsx`, `Admin/Departments.jsx`
  - `History/WhoDidWhat.jsx`
