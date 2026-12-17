import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdButton,
  SdCard,
  SdInput,
  SdModal,
  SdPageHeader,
  SdSelect,
  SdStatCard,
} from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function RawStock({
  houseCards = [],
  rows = [],
  canAddStock = false,
  canViewHistory = true,
  filters = {},
  filterOptions = {},
  formOptions = {},
}) {
  const applyFilter = (overrides) => {
    router.get('/stock/raw', { ...filters, ...overrides }, { preserveState: true, replace: true });
  };

  const selectedProduct = (filterOptions.products || []).find((p) => p.id === filters.product_id);
  const variants = selectedProduct?.variants || [];
  const selectedVariant = variants.find((v) => v.id === filters.variant_id);
  const colours = selectedVariant?.colours || [];

  const manageableHouses = formOptions.houses || [];
  const activeProducts = formOptions.products || [];
  const floorOptions = formOptions.floors || [{ value: 'bottom_floor', label: 'Bottom Floor' }];
  const departmentOptions = formOptions.departments || [];
  const bucketOptions = formOptions.buckets || [
    { value: 'raw', label: 'Raw Stock' },
    { value: 'house_work', label: 'House-Work Stock' },
    { value: 'finished', label: 'Finished Stock' },
  ];
  const filterDepartments = filterOptions.departments || [];
  const filterBuckets = filterOptions.buckets || [];
  const filterStages = filterOptions.stages || [];

  const buildInitialAddForm = () => {
    const firstHouseId =
      manageableHouses.find((h) => Number(h.id) === Number(filters.house_id))?.id ||
      manageableHouses[0]?.id ||
      '';
    const firstProduct = activeProducts[0] || null;
    const firstVariant = firstProduct?.variants?.[0] || null;
    const firstColour = firstVariant?.colours?.[0] || null;

    return {
      house_id: firstHouseId,
      department_id: filters.department_id ? String(filters.department_id) : '',
      location_name: '',
      stock_bucket: filters.stock_bucket || 'raw',
      product_id: firstProduct?.id || '',
      product_variant_id: firstVariant?.id || '',
      colour_id: firstColour?.id || '',
      floor: floorOptions[0]?.value || 'bottom_floor',
      qty: '0',
      weight: '',
      reason: '',
    };
  };

  const [addOpen, setAddOpen] = useState(false);
  const [addForm, setAddForm] = useState(buildInitialAddForm);

  const [editTarget, setEditTarget] = useState(null);
  const [editForm, setEditForm] = useState({ target_qty: '0', target_weight: '0', reason: '' });

  const [clearTarget, setClearTarget] = useState(null);
  const [clearReason, setClearReason] = useState('');

  const [submitting, setSubmitting] = useState(false);

  const addProduct = useMemo(
    () => activeProducts.find((p) => Number(p.id) === Number(addForm.product_id)) || activeProducts[0] || null,
    [activeProducts, addForm.product_id]
  );
  const addVariants = addProduct?.variants || [];
  const addVariant = useMemo(
    () => addVariants.find((v) => Number(v.id) === Number(addForm.product_variant_id)) || addVariants[0] || null,
    [addVariants, addForm.product_variant_id]
  );
  const addColours = addVariant?.colours || [];
  const addColour = useMemo(
    () => addColours.find((c) => Number(c.id) === Number(addForm.colour_id)) || addColours[0] || null,
    [addColours, addForm.colour_id]
  );

  const openAddModal = () => {
    setAddForm(buildInitialAddForm());
    setAddOpen(true);
  };

  const handleAddSubmit = (e) => {
    e.preventDefault();
    router.post(
      '/stock/raw',
      {
        ...addForm,
        house_id: addForm.house_id || manageableHouses[0]?.id,
        product_id: addProduct?.id || addForm.product_id,
        product_variant_id: addVariant?.id || addForm.product_variant_id,
        colour_id: addColour?.id || addForm.colour_id,
      },
      {
        preserveScroll: true,
        onStart: () => setSubmitting(true),
        onFinish: () => setSubmitting(false),
        onSuccess: () => setAddOpen(false),
      }
    );
  };

  const openEditModal = (row) => {
    setEditTarget(row);
    setEditForm({
      target_qty: String(row.qty ?? 0),
      target_weight: String(row.weight ?? 0),
      reason: '',
    });
  };

  const handleEditSubmit = (e) => {
    e.preventDefault();
    if (!editTarget) return;
    router.put(
      '/stock/raw/adjust',
      {
        house_id: editTarget.house_id,
        product_id: editTarget.product_id,
        product_variant_id: editTarget.product_variant_id,
        colour_id: editTarget.colour_id,
        target_qty: editForm.target_qty,
        target_weight: editForm.target_weight,
        reason: editForm.reason,
      },
      {
        preserveScroll: true,
        onStart: () => setSubmitting(true),
        onFinish: () => setSubmitting(false),
        onSuccess: () => setEditTarget(null),
      }
    );
  };

  const openClearModal = (row) => {
    setClearTarget(row);
    setClearReason('');
  };

  const handleClearSubmit = (e) => {
    e.preventDefault();
    if (!clearTarget) return;
    router.delete('/stock/raw/clear', {
      data: {
        house_id: clearTarget.house_id,
        product_id: clearTarget.product_id,
        product_variant_id: clearTarget.product_variant_id,
        colour_id: clearTarget.colour_id,
        reason: clearReason,
      },
      preserveScroll: true,
      onStart: () => setSubmitting(true),
      onFinish: () => setSubmitting(false),
      onSuccess: () => setClearTarget(null),
    });
  };

  const qtyDeltaPreview = editTarget
    ? Number(editForm.target_qty || 0) - Number(editTarget.qty || 0)
    : 0;
  const weightDeltaPreview = editTarget
    ? Number(editForm.target_weight || 0) - Number(editTarget.weight || 0)
    : 0;

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="STOCK / RAW STOCK">
      <Head title="Raw Stock by House" />
      <SdPageHeader
        title="Raw Stock by House"
        tag="Stock"
        subtitle="Approved raw material at each house. Held and rejected weight is not counted."
        actions={
          canAddStock ? (
            <SdButton type="button" variant="saffron" size="md" onClick={openAddModal}>
              + ADD STOCK
            </SdButton>
          ) : null
        }
      />

      {/* Clickable House Summary Cards */}
      <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {houseCards.map((card) => (
          <SdStatCard
            key={card.id}
            label={card.name}
            value={formatKg(card.total_weight, 1)}
            subtext={`${card.slip_count} slips`}
            active={Number(filters.house_id) === Number(card.id)}
            onClick={() => applyFilter({
              house_id: Number(filters.house_id) === Number(card.id) ? null : card.id,
            })}
          />
        ))}
      </div>

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <SdSelect
          wrapperClassName="w-full"
          value={filters.house_id || ''}
          onChange={(e) => applyFilter({ house_id: e.target.value || null })}
        >
          <option value="">House</option>
          {(filterOptions.houses || []).map((h) => (
            <option key={h.id} value={h.id}>{h.name}</option>
          ))}
        </SdSelect>

        {filterDepartments.length > 0 && (
          <SdSelect
            wrapperClassName="w-full"
            value={filters.department_id || ''}
            onChange={(e) => applyFilter({ department_id: e.target.value || null })}
          >
            <option value="">Department</option>
            {filterDepartments.map((d) => (
              <option key={d.id} value={d.id}>{d.name}</option>
            ))}
          </SdSelect>
        )}

        {filterBuckets.length > 0 && (
          <SdSelect
            wrapperClassName="w-full"
            value={filters.stock_bucket || ''}
            onChange={(e) => applyFilter({ stock_bucket: e.target.value || null })}
          >
            <option value="">Stock Bucket</option>
            {filterBuckets.map((b) => (
              <option key={b.value} value={b.value}>{b.label}</option>
            ))}
          </SdSelect>
        )}

        {filterStages.length > 0 && (
          <SdSelect
            wrapperClassName="w-full"
            value={filters.product_stage || ''}
            onChange={(e) => applyFilter({ product_stage: e.target.value || null })}
          >
            <option value="">Product Stage</option>
            {filterStages.map((s) => (
              <option key={s.value} value={s.value}>{s.label}</option>
            ))}
          </SdSelect>
        )}

        <SdSelect
          wrapperClassName="w-full"
          value={filters.product_id || ''}
          onChange={(e) => applyFilter({ product_id: e.target.value || null, variant_id: null, colour_id: null })}
        >
          <option value="">Product</option>
          {(filterOptions.products || []).map((p) => (
            <option key={p.id} value={p.id}>{p.name}</option>
          ))}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.variant_id || ''}
          onChange={(e) => applyFilter({ variant_id: e.target.value || null, colour_id: null })}
        >
          <option value="">Variant</option>
          {variants.map((v) => (
            <option key={v.id} value={v.id}>{v.name}</option>
          ))}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.colour_id || ''}
          onChange={(e) => applyFilter({ colour_id: e.target.value || null })}
        >
          <option value="">Colour</option>
          {colours.map((c) => (
            <option key={c.id} value={c.id}>{c.name}</option>
          ))}
        </SdSelect>
      </div>

      {/* Stock Breakdown Table */}
      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="whitespace-nowrap px-5 py-3.5">House</th>
              <th className="whitespace-nowrap px-4 py-3.5">Dept / Location</th>
              <th className="whitespace-nowrap px-4 py-3.5">Bucket</th>
              <th className="whitespace-nowrap px-4 py-3.5">Product</th>
              <th className="whitespace-nowrap px-4 py-3.5">Variant</th>
              <th className="whitespace-nowrap px-4 py-3.5">Colour</th>
              <th className="whitespace-nowrap px-4 py-3.5">Qty</th>
              <th className="whitespace-nowrap px-4 py-3.5">Weight</th>
              <th className="whitespace-nowrap px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {rows.length === 0 ? (
              <tr>
                <td colSpan={9} className="px-5 py-8 text-center text-[#4B5E56]">
                  No approved raw stock balances for the selected filters.
                </td>
              </tr>
            ) : (
              rows.map((row) => (
                <tr
                  key={`${row.house_id}-${row.department_id || 0}-${row.location_name || ''}-${row.stock_bucket || 'raw'}-${row.product_id}-${row.product_variant_id}-${row.colour_id}`}
                  className="hover:bg-[#FAF7F0]"
                >
                  <td className="whitespace-nowrap px-5 py-3.5 font-semibold">{row.house_name}</td>
                  <td className="whitespace-nowrap px-4 py-3.5 text-xs">
                    {row.department_name || 'Bottom Floor'}{row.location_name ? ` · ${row.location_name}` : ''}
                  </td>
                  <td className="whitespace-nowrap px-4 py-3.5 text-xs">{row.stock_bucket_label || 'Raw Stock'}</td>
                  <td className="whitespace-nowrap px-4 py-3.5">{row.product_name}</td>
                  <td className="whitespace-nowrap px-4 py-3.5">{row.variant_name}</td>
                  <td className="whitespace-nowrap px-4 py-3.5">{row.colour_name}</td>
                  <td className="whitespace-nowrap px-4 py-3.5">{row.qty}</td>
                  <td className="whitespace-nowrap px-4 py-3.5 font-bold">{row.weight} kg</td>
                  <td className="whitespace-nowrap px-5 py-3.5 text-right">
                    <div className="inline-flex flex-nowrap items-center justify-end gap-1.5">
                      {canViewHistory && (
                        <Link
                          href={`/stock/history?house_id=${row.house_id}&product_id=${row.product_id}&variant_id=${row.product_variant_id}&colour_id=${row.colour_id}`}
                        >
                          <SdButton variant="white" size="sm" className={actionBtnClass}>HISTORY</SdButton>
                        </Link>
                      )}
                      {row.can_manage && (
                        <>
                          <SdButton
                            type="button"
                            variant="white"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => openEditModal(row)}
                          >
                            EDIT
                          </SdButton>
                          <SdButton
                            type="button"
                            variant="crimson"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => openClearModal(row)}
                          >
                            DELETE
                          </SdButton>
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </SdCard>

      <p className="mt-3 font-mono text-xs text-[#4B5E56]">
        Balances are summed from append-only Stock History. Manual additions, edits, and deletions append traced ledger entries.
      </p>

      {/* Add Raw Stock Modal */}
      <SdModal open={addOpen} title="Add Raw Stock" onClose={() => setAddOpen(false)}>
        <form onSubmit={handleAddSubmit} className="space-y-3 font-mono text-xs">
          <div>
            <label htmlFor="add-stock-house" className="font-bold">House *</label>
            <select
              id="add-stock-house"
              value={addForm.house_id}
              onChange={(e) => setAddForm({ ...addForm, house_id: Number(e.target.value) })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
              required
            >
              {manageableHouses.map((h) => (
                <option key={h.id} value={h.id}>{h.name}</option>
              ))}
            </select>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="add-stock-product" className="font-bold">Product *</label>
              <select
                id="add-stock-product"
                value={addProduct?.id || ''}
                onChange={(e) => {
                  const nextProd = activeProducts.find((p) => Number(p.id) === Number(e.target.value));
                  const nextVar = nextProd?.variants?.[0];
                  const nextCol = nextVar?.colours?.[0];
                  setAddForm({
                    ...addForm,
                    product_id: Number(e.target.value),
                    product_variant_id: nextVar?.id || '',
                    colour_id: nextCol?.id || '',
                  });
                }}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                required
              >
                {activeProducts.map((p) => (
                  <option key={p.id} value={p.id}>{p.name}</option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="add-stock-variant" className="font-bold">Variant *</label>
              <select
                id="add-stock-variant"
                value={addVariant?.id || ''}
                onChange={(e) => {
                  const nextVar = addVariants.find((v) => Number(v.id) === Number(e.target.value));
                  const nextCol = nextVar?.colours?.[0];
                  setAddForm({
                    ...addForm,
                    product_variant_id: Number(e.target.value),
                    colour_id: nextCol?.id || '',
                  });
                }}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                required
              >
                {addVariants.map((v) => (
                  <option key={v.id} value={v.id}>{v.name}</option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="add-stock-colour" className="font-bold">Colour *</label>
              <select
                id="add-stock-colour"
                value={addColour?.id || ''}
                onChange={(e) => setAddForm({ ...addForm, colour_id: Number(e.target.value) })}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                required
              >
                {addColours.map((c) => (
                  <option key={c.id} value={c.id}>{c.name}</option>
                ))}
              </select>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="add-stock-qty" className="font-bold">Qty</label>
              <SdInput
                id="add-stock-qty"
                type="number"
                min="0"
                step="1"
                value={addForm.qty}
                onChange={(e) => setAddForm({ ...addForm, qty: e.target.value })}
                className="mt-1"
              />
            </div>

            <div>
              <label htmlFor="add-stock-weight" className="font-bold">Weight (kg) *</label>
              <SdInput
                id="add-stock-weight"
                type="number"
                min="0"
                step="0.001"
                value={addForm.weight}
                onChange={(e) => setAddForm({ ...addForm, weight: e.target.value })}
                placeholder="e.g. 120.5"
                required
                className="mt-1"
              />
            </div>
          </div>

          <div>
            <label htmlFor="add-stock-floor" className="font-bold">Floor</label>
            <select
              id="add-stock-floor"
              value={addForm.floor}
              onChange={(e) => setAddForm({ ...addForm, floor: e.target.value })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              {floorOptions.map((f) => (
                <option key={f.value} value={f.value}>{f.label}</option>
              ))}
            </select>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            {departmentOptions.length > 0 && (
              <div>
                <label htmlFor="add-stock-department" className="font-bold">Department</label>
                <select
                  id="add-stock-department"
                  value={addForm.department_id}
                  onChange={(e) => setAddForm({ ...addForm, department_id: e.target.value })}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  <option value="">Default</option>
                  {departmentOptions.map((d) => (
                    <option key={d.id} value={d.id}>{d.name}</option>
                  ))}
                </select>
              </div>
            )}
            <div>
              <label htmlFor="add-stock-location" className="font-bold">Location</label>
              <SdInput
                id="add-stock-location"
                value={addForm.location_name}
                onChange={(e) => setAddForm({ ...addForm, location_name: e.target.value })}
                placeholder="e.g. Bay A"
                className="mt-1"
              />
            </div>
            <div>
              <label htmlFor="add-stock-bucket" className="font-bold">Stock Bucket</label>
              <select
                id="add-stock-bucket"
                value={addForm.stock_bucket}
                onChange={(e) => setAddForm({ ...addForm, stock_bucket: e.target.value })}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
              >
                {bucketOptions.map((b) => (
                  <option key={b.value} value={b.value}>{b.label}</option>
                ))}
              </select>
            </div>
          </div>

          <div>
            <label htmlFor="add-stock-reason" className="font-bold">Reason *</label>
            <SdInput
              id="add-stock-reason"
              value={addForm.reason}
              onChange={(e) => setAddForm({ ...addForm, reason: e.target.value })}
              placeholder="Opening balance or physical count note"
              required
              className="mt-1"
            />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setAddOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm" disabled={submitting}>SAVE STOCK</SdButton>
          </div>
        </form>
      </SdModal>

      {/* Edit Raw Stock Target Balance Modal */}
      <SdModal
        open={Boolean(editTarget)}
        title={editTarget ? `Edit Stock Balance · ${editTarget.house_name}` : 'Edit Stock Balance'}
        onClose={() => setEditTarget(null)}
      >
        {editTarget && (
          <form onSubmit={handleEditSubmit} className="space-y-3 font-mono text-xs">
            <div className="rounded-xl border-2 border-[#111916]/15 bg-white px-3 py-2.5">
              <div className="font-bold text-[#111916]">
                {editTarget.product_name} · {editTarget.variant_name} · {editTarget.colour_name}
              </div>
              <div className="mt-1 text-[#4B5E56]">
                Current balance: {editTarget.qty} qty · {Number(editTarget.weight).toFixed(3)} kg
              </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label htmlFor="edit-stock-qty" className="font-bold">Target Qty *</label>
                <SdInput
                  id="edit-stock-qty"
                  type="number"
                  min="0"
                  step="1"
                  value={editForm.target_qty}
                  onChange={(e) => setEditForm({ ...editForm, target_qty: e.target.value })}
                  required
                  className="mt-1"
                />
              </div>

              <div>
                <label htmlFor="edit-stock-weight" className="font-bold">Target Weight (kg) *</label>
                <SdInput
                  id="edit-stock-weight"
                  type="number"
                  min="0"
                  step="0.001"
                  value={editForm.target_weight}
                  onChange={(e) => setEditForm({ ...editForm, target_weight: e.target.value })}
                  required
                  className="mt-1"
                />
              </div>
            </div>

            <div className="rounded-xl border border-[#111916]/20 bg-[#FAF7F0] px-3 py-2 text-[#111916]">
              Stock History adjustment:{' '}
              <strong>{qtyDeltaPreview >= 0 ? `+${qtyDeltaPreview}` : qtyDeltaPreview} qty</strong>
              {' · '}
              <strong>
                {weightDeltaPreview >= 0 ? `+${weightDeltaPreview.toFixed(3)}` : weightDeltaPreview.toFixed(3)} kg
              </strong>
            </div>

            <div>
              <label htmlFor="edit-stock-reason" className="font-bold">Reason *</label>
              <SdInput
                id="edit-stock-reason"
                value={editForm.reason}
                onChange={(e) => setEditForm({ ...editForm, reason: e.target.value })}
                placeholder="Reason for adjusting stock balance"
                required
                className="mt-1"
              />
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <SdButton type="button" variant="white" size="sm" onClick={() => setEditTarget(null)}>CANCEL</SdButton>
              <SdButton type="submit" variant="emerald" size="sm" disabled={submitting}>UPDATE BALANCE</SdButton>
            </div>
          </form>
        )}
      </SdModal>

      {/* Clear / Delete Raw Stock Balance Confirmation Modal */}
      <SdModal open={Boolean(clearTarget)} title="Clear Stock Balance?" onClose={() => setClearTarget(null)}>
        {clearTarget && (
          <form onSubmit={handleClearSubmit} className="space-y-3 font-mono text-xs text-[#111916]">
            <p>
              This appends a zeroing correction entry in Stock History removing{' '}
              <strong>
                {clearTarget.qty} qty ({Number(clearTarget.weight).toFixed(3)} kg)
              </strong>{' '}
              of <strong>{clearTarget.product_name} · {clearTarget.variant_name} · {clearTarget.colour_name}</strong>{' '}
              from <strong>{clearTarget.house_name}</strong>. Historical ledger rows remain untouched.
            </p>

            <div>
              <label htmlFor="clear-stock-reason" className="font-bold">Reason *</label>
              <SdInput
                id="clear-stock-reason"
                value={clearReason}
                onChange={(e) => setClearReason(e.target.value)}
                placeholder="Write-off or physical stock removal reason"
                required
                className="mt-1"
              />
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <SdButton type="button" variant="white" size="sm" onClick={() => setClearTarget(null)}>CANCEL</SdButton>
              <SdButton type="submit" variant="crimson" size="sm" disabled={submitting}>CLEAR STOCK</SdButton>
            </div>
          </form>
        )}
      </SdModal>
    </AppShell>
  );
}
