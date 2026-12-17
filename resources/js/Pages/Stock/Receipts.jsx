import React, { useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdBadge,
  SdButton,
  SdCard,
  SdInput,
  SdModal,
  SdPageHeader,
  SdPagination,
  SdSearchInput,
  SdSelect,
  SdStatCard,
} from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function Receipts({
  receipts,
  stats = {},
  filters = {},
  filterOptions = {},
  formOptions = {},
  canRecordCheckIn = false,
  canVerifyNow = false,
}) {
  const [expandedId, setExpandedId] = useState(null);
  const [receiptNumber, setReceiptNumber] = useState(filters.receipt_number || '');
  const [checkInOpen, setCheckInOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  const authUser = usePage().props?.auth?.user;
  const errors = usePage().props?.errors || {};
  const isSuperAdmin = authUser?.role === 'super_admin';
  const perms = authUser?.permissions;
  const canOpenSlips = !perms ? true : (isSuperAdmin || Boolean(perms.approve_slips || perms.approve_part));

  const houses = formOptions.houses || [];
  const departments = formOptions.departments || [];
  const suppliers = formOptions.suppliers || [];
  const clients = formOptions.clients || [];
  const deliveryPersons = formOptions.deliveryPersons || [];
  const weighers = formOptions.weighers || [];
  const products = formOptions.products || [];
  const purposes = filterOptions.purposes || [
    { value: 'purchase', label: 'Purchase' },
    { value: 'sample', label: 'Sample' },
    { value: 'return', label: 'Return' },
    { value: 'internal', label: 'Internal' },
  ];

  const makeBlankSlip = () => {
    const p = products[0];
    const v = p?.variants?.[0];
    const c = v?.colours?.[0];
    return {
      product_id: p ? String(p.id) : '',
      product_variant_id: v ? String(v.id) : '',
      colour_id: c ? String(c.id) : '',
      qty: '0',
      gross_weight: '',
      tare_weight: '0',
      notes: '',
    };
  };

  const makeInitialForm = () => {
    const otherWeigher = weighers.find((w) => Number(w.id) !== Number(authUser?.id));
    return {
      house_id: houses[0]?.id ? String(houses[0].id) : '',
      department_id: departments[0]?.id ? String(departments[0].id) : '',
      location_name: '',
      receipt_purpose: 'purchase',
      purchase_reference: '',
      purchase_date: '',
      is_sample: false,
      sample_reference: '',
      supplier_id: '',
      client_id: '',
      delivery_person_id: '',
      vehicle_number: '',
      weighed_by: otherWeigher ? String(otherWeigher.id) : (authUser?.id ? String(authUser.id) : ''),
      verify_now: false,
      notes: '',
      slips: [makeBlankSlip()],
    };
  };

  const [form, setForm] = useState(makeInitialForm);

  const openCheckInModal = () => {
    setForm(makeInitialForm());
    setCheckInOpen(true);
  };

  const applyFilter = (overrides) => {
    router.get('/stock/receipts', {
      ...filters,
      receipt_number: receiptNumber,
      ...overrides,
    }, { preserveState: true, replace: true });
  };

  const updateSlipRow = (index, field, value) => {
    setForm((prev) => {
      const nextSlips = prev.slips.map((row, i) => {
        if (i !== index) return row;
        if (field === 'product_id') {
          const prod = products.find((p) => String(p.id) === String(value));
          const firstVar = prod?.variants?.[0];
          const firstCol = firstVar?.colours?.[0];
          return {
            ...row,
            product_id: value,
            product_variant_id: firstVar ? String(firstVar.id) : '',
            colour_id: firstCol ? String(firstCol.id) : '',
          };
        }
        if (field === 'product_variant_id') {
          const prod = products.find((p) => String(p.id) === String(row.product_id));
          const selectedVar = prod?.variants?.find((v) => String(v.id) === String(value));
          return {
            ...row,
            product_variant_id: value,
            colour_id: selectedVar?.colours?.[0] ? String(selectedVar.colours[0].id) : '',
          };
        }
        return { ...row, [field]: value };
      });
      return { ...prev, slips: nextSlips };
    });
  };

  const addSlipRow = () => setForm((prev) => ({ ...prev, slips: [...prev.slips, makeBlankSlip()] }));
  const removeSlipRow = (index) => setForm((prev) => ({ ...prev, slips: prev.slips.filter((_, i) => i !== index) }));

  const canChooseVerifyNow = useMemo(
    () => canVerifyNow && form.weighed_by && Number(form.weighed_by) !== Number(authUser?.id),
    [canVerifyNow, form.weighed_by, authUser?.id]
  );

  const handleSubmitCheckIn = (e) => {
    e.preventDefault();
    router.post('/stock/receipts', {
      ...form,
      house_id: Number(form.house_id),
      department_id: form.department_id ? Number(form.department_id) : null,
      supplier_id: form.supplier_id ? Number(form.supplier_id) : null,
      client_id: form.client_id ? Number(form.client_id) : null,
      delivery_person_id: form.delivery_person_id ? Number(form.delivery_person_id) : null,
      weighed_by: form.weighed_by ? Number(form.weighed_by) : null,
      is_sample: Boolean(form.is_sample || form.receipt_purpose === 'sample'),
      verify_now: Boolean(canChooseVerifyNow && form.verify_now),
      slips: form.slips.map((s) => ({
        product_id: Number(s.product_id),
        product_variant_id: Number(s.product_variant_id),
        colour_id: Number(s.colour_id),
        qty: Number(s.qty || 0),
        gross_weight: Number(s.gross_weight),
        tare_weight: Number(s.tare_weight || 0),
        notes: s.notes || null,
      })),
    }, {
      preserveScroll: true,
      onStart: () => setSubmitting(true),
      onFinish: () => setSubmitting(false),
      onSuccess: () => setCheckInOpen(false),
    });
  };

  return (
    <AppShell breadcrumb="STOCK / RECEIPTS">
      <Head title="Receipts" />
      <SdPageHeader
        title="Receipts"
        tag="Check-in"
        subtitle="Incoming purchases, supplier/sample material, and weighed slips."
        actions={
          canRecordCheckIn ? (
            <SdButton type="button" variant="saffron" size="md" onClick={openCheckInModal}>
              + RECORD CHECK-IN
            </SdButton>
          ) : null
        }
      />

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <SdSearchInput
          type="date"
          aria-label="From date"
          value={filters.from || ''}
          onChange={(e) => applyFilter({ from: e.target.value || null })}
          className="font-semibold"
        />
        <SdSearchInput
          type="date"
          aria-label="To date"
          value={filters.to || ''}
          onChange={(e) => applyFilter({ to: e.target.value || null })}
          className="font-semibold"
        />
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
        <SdSelect
          wrapperClassName="w-full"
          value={filters.party_id || ''}
          onChange={(e) => applyFilter({ party_id: e.target.value || null })}
        >
          <option value="">Received from</option>
          {(filterOptions.parties || []).map((p) => (
            <option key={p.id} value={p.id}>{p.name}</option>
          ))}
        </SdSelect>
        <SdSelect
          wrapperClassName="w-full"
          value={filters.purpose || ''}
          onChange={(e) => applyFilter({ purpose: e.target.value || null })}
        >
          <option value="">All Purposes</option>
          {purposes.map((p) => (
            <option key={p.value} value={p.value}>{p.label}</option>
          ))}
        </SdSelect>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            applyFilter({ receipt_number: receiptNumber });
          }}
        >
          <SdSearchInput
            value={receiptNumber}
            onChange={(e) => setReceiptNumber(e.target.value)}
            placeholder="Receipt or PO ref"
          />
        </form>
      </div>

      {/* Stat Cards */}
      <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <SdStatCard label="RECEIPTS" value={stats.receipts_count ?? 0} />
        <SdStatCard label="SLIPS" value={stats.slips_count ?? 0} valueColor="text-[#2B6CB0]" />
        <SdStatCard label="TOTAL WEIGHT" value={formatKg(stats.total_weight ?? 0, 0)} />
        <SdStatCard label="APPROVED WEIGHT" value={formatKg(stats.approved_weight ?? 0, 0)} valueColor="text-[#168351]" />
      </div>

      {/* Receipts Table with Expandable Slip Rows */}
      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Receipt</th>
              <th className="px-4 py-3.5">Date</th>
              <th className="px-4 py-3.5">From</th>
              <th className="px-4 py-3.5">House / Dept</th>
              <th className="px-4 py-3.5">Purpose / Ref</th>
              <th className="px-4 py-3.5">Slips</th>
              <th className="px-4 py-3.5">Weight</th>
              <th className="px-5 py-3.5">Status</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(receipts?.data || []).map((r) => {
              const isExpanded = expandedId === r.id;
              return (
                <React.Fragment key={r.id}>
                  <tr
                    onClick={() => setExpandedId(isExpanded ? null : r.id)}
                    className="cursor-pointer hover:bg-[#FAF7F0]"
                  >
                    <td className="px-5 py-3.5 font-bold text-[#111916]">{r.receipt_number}</td>
                    <td className="px-4 py-3.5">{r.date_label}</td>
                    <td className="px-4 py-3.5">{r.from_name}</td>
                    <td className="px-4 py-3.5 text-xs">
                      <div>{r.house_name}</div>
                      <div className="text-[#5E6E66]">{r.department_name}{r.location_name ? ` · ${r.location_name}` : ''}</div>
                    </td>
                    <td className="px-4 py-3.5 text-xs">
                      <SdBadge tone={r.is_sample ? 'saffron' : 'neutral'}>
                        {r.is_sample ? 'Sample' : (r.receipt_purpose_label || 'Purchase')}
                      </SdBadge>
                      {(r.purchase_reference || r.sample_reference) && (
                        <div className="mt-1 text-[#5E6E66]">{r.purchase_reference || r.sample_reference}</div>
                      )}
                    </td>
                    <td className="px-4 py-3.5">{r.slips_count}</td>
                    <td className="px-4 py-3.5">{r.total_weight} kg</td>
                    <td className="px-5 py-3.5">
                      <SdBadge tone={r.all_approved ? 'mint' : 'ice'}>{r.status_label}</SdBadge>
                    </td>
                  </tr>
                  {isExpanded && (
                    <tr className="bg-[#FAF7F0]">
                      <td colSpan={8} className="px-6 py-3">
                        <div className="space-y-2 text-xs">
                          {r.slips.map((s) => (
                            <div key={s.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#111916]/20 bg-white px-4 py-2">
                              <span>
                                <strong>Slip #{s.slip_number}</strong> · {s.product_label}
                              </span>
                              <div className="flex items-center gap-3">
                                <span>{s.net_weight} kg</span>
                                <SdBadge tone="neutral">{s.status_label}</SdBadge>
                                {canOpenSlips && (
                                  <Link href={`/approvals/slips/${s.id}`} className="font-bold underline">
                                    Open
                                  </Link>
                                )}
                              </div>
                            </div>
                          ))}
                        </div>
                      </td>
                    </tr>
                  )}
                </React.Fragment>
              );
            })}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={receipts} />

      {/* Manual Check-In Modal */}
      <SdModal open={checkInOpen} onClose={() => setCheckInOpen(false)} title="Record Material Check-In" maxWidth="max-w-3xl">
        <form onSubmit={handleSubmitCheckIn} className="space-y-4 font-mono text-xs">
          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkin-house" className="font-bold">House *</label>
              <SdSelect
                id="checkin-house"
                wrapperClassName="mt-1 w-full"
                value={form.house_id}
                onChange={(e) => setForm({ ...form, house_id: e.target.value })}
                required
              >
                {houses.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkin-dept" className="font-bold">Department</label>
              <SdSelect
                id="checkin-dept"
                wrapperClassName="mt-1 w-full"
                value={form.department_id}
                onChange={(e) => setForm({ ...form, department_id: e.target.value })}
              >
                <option value="">Bottom Floor (Default)</option>
                {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkin-location" className="font-bold">Rack / Location</label>
              <SdInput
                id="checkin-location"
                className="mt-1"
                value={form.location_name}
                onChange={(e) => setForm({ ...form, location_name: e.target.value })}
                placeholder="e.g. Bay A"
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkin-purpose" className="font-bold">Check-In Purpose</label>
              <SdSelect
                id="checkin-purpose"
                wrapperClassName="mt-1 w-full"
                value={form.receipt_purpose}
                onChange={(e) => setForm({
                  ...form,
                  receipt_purpose: e.target.value,
                  is_sample: e.target.value === 'sample' ? true : form.is_sample,
                })}
              >
                {purposes.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkin-po" className="font-bold">Purchase Ref / PO #</label>
              <SdInput
                id="checkin-po"
                className="mt-1"
                value={form.purchase_reference}
                onChange={(e) => setForm({ ...form, purchase_reference: e.target.value })}
                placeholder="PO-1024"
              />
            </div>
            <div>
              <label htmlFor="checkin-po-date" className="font-bold">Purchase Date</label>
              <SdInput
                id="checkin-po-date"
                className="mt-1"
                type="date"
                value={form.purchase_date}
                onChange={(e) => setForm({ ...form, purchase_date: e.target.value })}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkin-supplier" className="font-bold">Supplier</label>
              <SdSelect
                id="checkin-supplier"
                wrapperClassName="mt-1 w-full"
                value={form.supplier_id}
                onChange={(e) => setForm({ ...form, supplier_id: e.target.value })}
              >
                <option value="">None / Direct</option>
                {suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkin-client" className="font-bold">Client (if sample/return)</label>
              <SdSelect
                id="checkin-client"
                wrapperClassName="mt-1 w-full"
                value={form.client_id}
                onChange={(e) => setForm({ ...form, client_id: e.target.value })}
              >
                <option value="">None</option>
                {clients.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkin-delivery" className="font-bold">Delivery Person</label>
              <SdSelect
                id="checkin-delivery"
                wrapperClassName="mt-1 w-full"
                value={form.delivery_person_id}
                onChange={(e) => {
                  const dp = deliveryPersons.find((d) => String(d.id) === e.target.value);
                  setForm({
                    ...form,
                    delivery_person_id: e.target.value,
                    vehicle_number: dp?.vehicle_number || form.vehicle_number,
                  });
                }}
              >
                <option value="">Walk-in / Self</option>
                {deliveryPersons.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </SdSelect>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkin-vehicle" className="font-bold">Vehicle Number</label>
              <SdInput
                id="checkin-vehicle"
                className="mt-1"
                value={form.vehicle_number}
                onChange={(e) => setForm({ ...form, vehicle_number: e.target.value })}
                placeholder="RJ14..."
              />
            </div>
            <div>
              <label htmlFor="checkin-sample-ref" className="font-bold">Sample Reference</label>
              <SdInput
                id="checkin-sample-ref"
                className="mt-1"
                value={form.sample_reference}
                onChange={(e) => setForm({ ...form, sample_reference: e.target.value })}
                placeholder="SMP-2026-01"
              />
            </div>
            <div>
              <label htmlFor="checkin-weigher" className="font-bold">Weighed By *</label>
              <SdSelect
                id="checkin-weigher"
                wrapperClassName="mt-1 w-full"
                value={form.weighed_by}
                onChange={(e) => setForm({ ...form, weighed_by: e.target.value })}
                required
              >
                {weighers.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
              </SdSelect>
            </div>
          </div>

          {/* Slips Rows */}
          <div className="space-y-2 rounded-xl border border-[#111916]/20 bg-[#FAF7F0] p-3">
            <div className="flex items-center justify-between">
              <span className="font-bold uppercase text-[#143A2E]">Incoming Material Slips *</span>
              <SdButton type="button" variant="white" size="sm" onClick={addSlipRow}>
                + ADD SLIP ROW
              </SdButton>
            </div>
            {form.slips.map((slip, idx) => {
              const p = products.find((prod) => String(prod.id) === String(slip.product_id));
              const vars = p?.variants || [];
              const v = vars.find((vr) => String(vr.id) === String(slip.product_variant_id));
              const cols = v?.colours || [];
              const net = Math.max(0, Number(slip.gross_weight || 0) - Number(slip.tare_weight || 0));

              return (
                <div key={idx} className="grid gap-2 rounded-xl border border-[#111916]/15 bg-white p-2.5 sm:grid-cols-7">
                  <select
                    value={slip.product_id}
                    onChange={(e) => updateSlipRow(idx, 'product_id', e.target.value)}
                    className="rounded-lg border border-[#111916] px-2 py-1"
                    required
                  >
                    {products.map((prod) => <option key={prod.id} value={prod.id}>{prod.name}</option>)}
                  </select>
                  <select
                    value={slip.product_variant_id}
                    onChange={(e) => updateSlipRow(idx, 'product_variant_id', e.target.value)}
                    className="rounded-lg border border-[#111916]/40 px-2 py-1"
                    required
                  >
                    {vars.map((vr) => <option key={vr.id} value={vr.id}>{vr.name}</option>)}
                  </select>
                  <select
                    value={slip.colour_id}
                    onChange={(e) => updateSlipRow(idx, 'colour_id', e.target.value)}
                    className="rounded-lg border border-[#111916]/40 px-2 py-1"
                    required
                  >
                    {cols.map((col) => <option key={col.id} value={col.id}>{col.name}</option>)}
                  </select>
                  <input
                    type="number"
                    min="0"
                    value={slip.qty}
                    onChange={(e) => updateSlipRow(idx, 'qty', e.target.value)}
                    placeholder="Qty"
                    className="rounded-lg border border-[#111916]/40 px-2 py-1"
                  />
                  <input
                    type="number"
                    step="0.001"
                    min="0.001"
                    value={slip.gross_weight}
                    onChange={(e) => updateSlipRow(idx, 'gross_weight', e.target.value)}
                    placeholder="Gross kg *"
                    className="rounded-lg border border-[#111916] px-2 py-1"
                    required
                  />
                  <input
                    type="number"
                    step="0.001"
                    min="0"
                    value={slip.tare_weight}
                    onChange={(e) => updateSlipRow(idx, 'tare_weight', e.target.value)}
                    placeholder="Tare kg"
                    className="rounded-lg border border-[#111916]/40 px-2 py-1"
                  />
                  <div className="flex items-center justify-between gap-1">
                    <span className="font-bold text-[#143A2E]">{net.toFixed(1)} kg</span>
                    {form.slips.length > 1 && (
                      <SdButton type="button" variant="crimson" size="sm" onClick={() => removeSlipRow(idx)}>×</SdButton>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

          {canChooseVerifyNow && (
            <label className="flex items-center gap-2 rounded-xl border border-[#1F9D67]/40 bg-[#DCF8E9]/50 p-3 font-bold text-[#143A2E]">
              <input
                type="checkbox"
                checked={form.verify_now}
                onChange={(e) => setForm({ ...form, verify_now: e.target.checked })}
              />
              Verify & post directly to approved stock now (weigher differs from approver)
            </label>
          )}
          {errors.verify_now && <p className="text-[#D92D4B]">{errors.verify_now}</p>}

          <div>
            <label htmlFor="checkin-notes" className="font-bold">Notes</label>
            <SdInput
              id="checkin-notes"
              className="mt-1"
              value={form.notes}
              onChange={(e) => setForm({ ...form, notes: e.target.value })}
              placeholder="Gate pass or quality check remarks"
            />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" onClick={() => setCheckInOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="saffron" disabled={submitting}>
              {submitting ? 'SAVING...' : 'RECORD CHECK-IN'}
            </SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
