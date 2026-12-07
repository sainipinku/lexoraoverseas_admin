# Lexora Overseas — Milestone 1 Specification & Screen Map

Authoritative references:
- UI Mockups: `Stock Desk Admin Panel – Options A, B, C (1).pdf` (21 pages, Option B · Forest & Saffron)
- Technical Plan: Production, Stock & Payment System — Milestone 1 (Weeks 1–9)

## 1. 21-Screen Web Admin Panel Coverage
| Screen | Route | Authorized Roles |
|---|---|---|
| 1. Sign In | `GET /login` | Guest (Web: SuperAdmin & Admin only; TLs blocked) |
| 2. Home (SuperAdmin landing) | `GET /` | SuperAdmin (or Admin with Home link) |
| 3. Approval Inbox | `GET /approvals` | SuperAdmin, Admin (Admin default landing route) |
| 4. Slip Detail Review | `GET /approvals/slips/{slip}` | SuperAdmin, Admin |
| 5. Receipts | `GET /stock/receipts` | SuperAdmin, Admin |
| 6. Raw Stock by House | `GET /stock/raw` | SuperAdmin, Admin |
| 7. Stock History (Ledger) | `GET /stock/history` | SuperAdmin, Admin |
| 8. Mix Batches | `GET /stock/mix-batches` | SuperAdmin, Admin |
| 9. Transfers in Transit | `GET /stock/transfers` | SuperAdmin, Admin |
| 10. Products & Variants | `GET /masters/products` | SuperAdmin, Admin |
| 11. Edit Product | `GET /masters/products/{product}/edit` | SuperAdmin, Admin |
| 12. Import Excel (4-step) | `GET /masters/products/import` | SuperAdmin, Admin |
| 13. Clients & Suppliers | `GET /masters/parties` | SuperAdmin, Admin |
| 14. Delivery Persons | `GET /masters/delivery-persons` | SuperAdmin, Admin |
| 15. Users | `GET /people/users` | SuperAdmin only |
| 16. Edit User | `GET /people/users/{user}/edit` | SuperAdmin only |
| 17. Roles & Permissions | `GET /people/permissions` | SuperAdmin only |
| 18. Houses | `GET /people/houses` | SuperAdmin only |
| 19. Departments & TL Links | `GET /people/departments` | SuperAdmin only |
| 20. Who Did What (Audit) | `GET /history` | SuperAdmin, Admin |
| 21. Admin Landing View | `GET /approvals` | Admin (People & Places sidebar group hidden) |

## 2. Milestone 1 Sign-Off Checklist
- [x] Product/Variant/Colour Excel upload -> column match -> row validation preview -> re-import updates without duplication + error `.xlsx` download.
- [x] Slip weighing conservation: `approved + held + rejected + pending = net_weight`; held weight stays out of stock until follow-up decision.
- [x] Self-approval prevented at controller, service, and policy layers.
- [x] Append-only stock ledger (`In`, `Out`, `Correction`) with no row modification or deletion; house stock derived solely from ledger sum.
- [x] Mix batch validates `used <= approved - already_consumed`, computes `wastage = used - output >= 0`, deducts from source house ledger.
- [x] House transfers stay `in_transit` until destination House TL confirms receipt; client sales deduct source stock and generate `Out` memo.
- [x] Role/User/House permission matrix enforced server-side on every Web and API route; `change_permissions` locked for Admin.
- [x] Full `Who Did What` audit log with `before` and `after` field values.
