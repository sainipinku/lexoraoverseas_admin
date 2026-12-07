# MySQL Database Schema & Ledger Invariants (Milestone 1)

Engine: `InnoDB`, Charset: `utf8mb4`, Collation: `utf8mb4_unicode_ci`, Weight Precision: `DECIMAL(12,3)`.

## 1. Identity, Places & RBAC Tables
- **`departments`**: `id`, `name`, `code` (`bottom_floor`, `top_floor`, `mid_floor`, unique), `description`, `is_active`, timestamps.
- **`houses`**: `id`, `name`, `code` (unique e.g. `MH`, `H2`, `H3`), `area`, `is_active`, timestamps.
  - Rule: Deactivating a house is blocked if computed ledger raw stock > `0.000` kg.
- **`users`**: `id`, `name`, `login_id` (unique), `email` (nullable unique), `phone`, `password`, `role` (`super_admin`, `admin`, `bottom_tl`, `top_tl`, `mid_tl`), `platform` (`web`, `mobile`), `department_id` (nullable FK), `is_active`, `remember_token`, timestamps.
- **`house_user`**: `id`, `house_id`, `user_id`, timestamps, unique `(house_id, user_id)`.
- **`permissions`**: `id`, `key` (unique e.g. `approve_slips`, `approve_part`, `see_stock_history`, `import_excel`, `manage_users`, `change_permissions`), `label`, `description`, `is_locked_for_non_super_admin`, timestamps.
- **`role_permissions`**: `id`, `role`, `permission_id`, `allowed` (bool), unique `(role, permission_id)`.
- **`user_permission_overrides`**: `id`, `user_id`, `permission_id`, `allowed` (bool), unique `(user_id, permission_id)`.
- **`house_permission_overrides`**: `id`, `house_id`, `role`, `permission_id`, `allowed` (bool), unique `(house_id, role, permission_id)`.

## 2. Master Data Tables
- **`products`**: `id`, `code` (unique e.g. `P-101`), `name`, `counting_unit` (`kg`, `pcs`, `roll`, etc.), `is_active`, `last_imported_at`, timestamps.
- **`product_variants`**: `id`, `product_id` (FK), `name` (e.g. `2 mm`), `is_active`, unique `(product_id, name)`, timestamps.
- **`product_variant_colours`**: `id`, `product_variant_id` (FK), `name` (e.g. `White`), `is_active`, unique `(product_variant_id, name)`, timestamps.
- **`import_batches`**: `id`, `uploaded_by` (FK users), `filename`, `column_mapping` (JSON), `total_rows`, `new_count`, `update_count`, `problem_count`, `status` (`previewed`, `completed`, `failed`), `preview_payload` (longText/JSON), `error_rows_payload` (longText/JSON), timestamps.
- **`parties`** (Clients & Suppliers): `id`, `type` (`client`, `supplier`), `name`, `contact_person`, `phone`, `city`, `address`, `is_active`, index `(type, is_active)`, timestamps.
- **`delivery_persons`**: `id`, `name`, `phone`, `vehicle_number`, `is_active`, timestamps.
- **`delivery_person_house`**: `id`, `delivery_person_id`, `house_id`, unique `(delivery_person_id, house_id)`.

## 3. Bottom-Floor Operations & Append-Only Ledger
- **`receipts`**: `id`, `receipt_number` (unique e.g. `R-0231`), `house_id`, `supplier_id` (nullable FK parties), `client_id` (nullable FK parties), `delivery_person_id` (nullable FK), `vehicle_number`, `received_at`, `created_by` (FK users), `notes`, `voice_note_path`, `idempotency_key` (nullable unique), timestamps.
- **`slips`**: `id`, `slip_number` (unique e.g. `1043`), `receipt_id` (FK), `house_id` (FK), `product_id` (FK), `product_variant_id` (FK), `colour_id` (FK `product_variant_colours`), `qty` (`INT` default 0), `gross_weight` (`DECIMAL(12,3)`), `tare_weight` (`DECIMAL(12,3)`), `net_weight` (`DECIMAL(12,3)`), `approved_weight` (`DECIMAL(12,3)` default 0), `held_weight` (`DECIMAL(12,3)` default 0), `rejected_weight` (`DECIMAL(12,3)` default 0), `consumed_weight` (`DECIMAL(12,3)` default 0), `status` (`pending`, `on_hold`, `approved`, `semi_approved`, `rejected`), `qr_payload`, `created_by` (FK users), `decided_by` (nullable FK users), `decided_at` (nullable), `decision_reason` (nullable text), `notes`, `voice_note_path`, `photo_path`, `idempotency_key` (nullable unique), timestamps.
  - Composite index `(status, created_at)`, `(house_id, status)`, `(product_id, product_variant_id, colour_id)`.
- **`stock_ledger_entries`** (Append-Only): `id`, `house_id`, `floor` (`bottom_floor`, `top_floor`, `mid_floor`), `product_id`, `product_variant_id`, `colour_id`, `entry_type` (`in`, `out`, `correction`), `qty_delta` (`INT`), `weight_delta` (`DECIMAL(12,3)`), `running_balance_weight` (`DECIMAL(12,3)`), `reference_type` (`slip`, `mix_batch`, `transfer`, `correction`), `reference_id`, `reference_code` (e.g. `Slip #1043`, `Batch B-77`, `Memo M-310`), `reason` (nullable text — required for `correction`), `actor_id` (FK users), `occurred_at`, `created_at` (no `updated_at` / immutable).
  - Composite index `(house_id, product_id, product_variant_id, colour_id, id)`.
- **`mix_batches`**: `id`, `batch_number` (unique e.g. `B-77`), `house_id`, `destination_type` (`top_floor`, `house`), `destination_house_id` (nullable FK), `target_department_id` (nullable FK), `total_used_weight` (`DECIMAL(12,3)`), `output_weight` (`DECIMAL(12,3)`), `wastage_weight` (`DECIMAL(12,3)`), `wastage_percent` (`DECIMAL(5,2)`), `qr_payload`, `created_by` (FK users), `mixed_at`, `notes`, `idempotency_key` (nullable unique), timestamps.
- **`mix_batch_slips`**: `id`, `mix_batch_id` (FK), `slip_id` (FK), `weight_used` (`DECIMAL(12,3)`), `qty_used` (`INT` default 0), unique `(mix_batch_id, slip_id)`.
- **`transfers`**: `id`, `memo_number` (unique e.g. `M-310`), `transfer_type` (`house_transfer`, `client_sale`), `from_house_id` (FK), `to_house_id` (nullable FK), `client_id` (nullable FK `parties`), `delivery_person_id` (nullable FK), `product_id`, `product_variant_id`, `colour_id`, `qty`, `weight` (`DECIMAL(12,3)`), `status` (`in_transit`, `confirmed`, `sent_to_client`), `dispatched_at`, `confirmed_at` (nullable), `created_by` (FK users), `confirmed_by` (nullable FK users), `notes`, `idempotency_key` (nullable unique), timestamps.

## 4. Audit Trail Table
- **`audit_logs`**: `id`, `actor_id` (nullable FK users), `actor_name`, `actor_role`, `action` (`weighed_slip`, `approved_slip`, `semi_approved_slip`, `rejected_slip`, `ledger_correction`, `created_mix_batch`, `created_transfer`, `confirmed_transfer`, `imported_products`, `updated_product`, `updated_user`, `updated_permissions`, etc.), `record_type`, `record_id`, `record_label` (e.g. `Slip #1043`), `house_id` (nullable), `summary`, `before_values` (JSON nullable), `after_values` (JSON nullable), `ip_address`, `created_at` (immutable).
