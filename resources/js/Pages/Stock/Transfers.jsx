import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdBadge,
  SdButton,
  SdCard,
  SdInput,
  SdModal,
  SdPageHeader,
  SdPagination,
  SdSelect,
} from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function Transfers({
  transfers,
  counts = {},
  tab = 'waiting',
  canRecordCheckOut = false,
  formOptions = {},
}) {
  const [selectedMemo, setSelectedMemo] = useState(null);
  const [checkOutOpen, setCheckOutOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const errors = usePage().props?.errors || {};

  const houses = formOptions.houses || [];
  const departments = formOptions.departments || [];
  const clients = formOptions.clients || [];
  const deliveryPersons = formOptions.deliveryPersons || [];
  const buckets = formOptions.buckets || [
    { value: 'raw', label: 'Raw Stock' },
    { value: 'house_work', label: 'House-Work Stock' },
    { value: 'finished', label: 'Finished Stock' },
  ];
  const transferTypes = formOptions.transferTypes || [
    { value: 'house_transfer', label: 'House Transfer' },
    { value: 'department_transfer', label: 'Department Transfer' },
    { value: 'client_sale', label: 'Client Sale' },
    { value: 'client_sample', label: 'Client Sample' },
  ];
  const products = formOptions.products || [];

  const makeInitialForm = () => {
    const firstProd = products[0];
    const firstVar = firstProd?.variants?.[0];
    const firstCol = firstVar?.colours?.[0];
    return {
      transfer_type: 'house_transfer',
      from_house_id: houses[0]?.id ? String(houses[0].id) : '',
      from_department_id: '',
      to_house_id: houses[1]?.id ? String(houses[1].id) : (houses[0]?.id ? String(houses[0].id) : ''),
      to_department_id: '',
      from_location: '',
      to_location: '',
      stock_bucket: 'house_work',
      client_id: clients[0]?.id ? String(clients[0].id) : '',
      external_recipient_name: '',
      is_sample: false,
      sample_reference: '',
      delivery_person_id: '',
      product_id: firstProd ? String(firstProd.id) : '',
      product_variant_id: firstVar ? String(firstVar.id) : '',
      colour_id: firstCol ? String(firstCol.id) : '',
      qty: '0',
      weight: '',
      notes: '',
    };
  };

  const [form, setForm] = useState(makeInitialForm);

  const selectedVariants = useMemo(
    () => products.find((p) => String(p.id) === String(form.product_id))?.variants || [],
    [products, form.product_id]
  );
  const selectedColours = useMemo(
    () => selectedVariants.find((v) => String(v.id) === String(form.product_variant_id))?.colours || [],
    [selectedVariants, form.product_variant_id]
  );

  const openCheckOut = () => {
    setForm(makeInitialForm());
    setCheckOutOpen(true);
  };

  const switchTab = (nextTab) => {
    router.get('/stock/transfers', { tab: nextTab }, { preserveState: true, replace: true });
  };

  const handleConfirmTransfer = (transferId) => {
    router.post(`/stock/transfers/${transferId}/confirm`, {}, {
      preserveScroll: true,
      onSuccess: () => setSelectedMemo(null),
    });
  };

  const handleCheckOutSubmit = (e) => {
    e.preventDefault();
    const isClientDispatch = form.transfer_type === 'client_sale' || form.transfer_type === 'client_sample';
    router.post('/stock/transfers', {
      transfer_type: form.transfer_type,
      from_house_id: Number(form.from_house_id),
      from_department_id: form.from_department_id ? Number(form.from_department_id) : null,
      to_house_id: form.transfer_type === 'house_transfer' && form.to_house_id ? Number(form.to_house_id) : null,
      to_department_id: !isClientDispatch && form.to_department_id ? Number(form.to_department_id) : null,
      from_location: form.from_location || null,
      to_location: form.to_location || null,
      stock_bucket: form.stock_bucket,
      client_id: isClientDispatch && form.client_id ? Number(form.client_id) : null,
      external_recipient_name: isClientDispatch ? (form.external_recipient_name || null) : null,
      is_sample: form.transfer_type === 'client_sample' || Boolean(form.is_sample),
      sample_reference: form.sample_reference || null,
      delivery_person_id: form.delivery_person_id ? Number(form.delivery_person_id) : null,
      product_id: Number(form.product_id),
      product_variant_id: Number(form.product_variant_id),
      colour_id: Number(form.colour_id),
      qty: Number(form.qty || 0),
      weight: Number(form.weight),
      notes: form.notes || null,
    }, {
      preserveScroll: true,
      onStart: () => setSubmitting(true),
      onFinish: () => setSubmitting(false),
      onSuccess: () => setCheckOutOpen(false),
    });
  };

  const tabs = [
    { key: 'waiting', label: `Waiting for confirmation (${counts.waiting ?? 0})` },
    { key: 'confirmed', label: 'Confirmed' },
    { key: 'all', label: 'All' },
  ];

  const isExternal = form.transfer_type === 'client_sale' || form.transfer_type === 'client_sample';

  return (
    <AppShell breadcrumb="STOCK / TRANSFERS">
      <Head title="Transfers & Check-Out" />
      <SdPageHeader
        title="Transfers & Check-Out"
        tag="Check-out"
        subtitle="Dispatch material to houses, departments, client sales or samples, and confirm inbound receipts."
        actions={
          canRecordCheckOut ? (
            <SdButton type="button" variant="saffron" size="md" onClick={openCheckOut}>
              + RECORD CHECK-OUT
            </SdButton>
          ) : null
        }
      />

      <div className="mb-5 flex flex-wrap gap-2">
        {tabs.map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => switchTab(t.key)}
            className={cn(
              'rounded-full border-2 border-[#111916] px-4 py-1.5 text-xs font-bold',
              tab === t.key ? 'bg-[#111916] text-white' : 'bg-white text-[#111916] hover:bg-[#FAF7F0]'
            )}
          >
            {t.label}
          </button>
        ))}
      </div>

      <div className="space-y-3.5">
        {(transfers?.data || []).map((t) => (
          <SdCard key={t.id} lift className="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-6">
            <div>
              <div className="flex flex-wrap items-center gap-2 text-lg font-extrabold text-[#111916]">
                <span>Memo {t.memo_number} · {t.title}</span>
                {t.is_sample && <SdBadge tone="saffron">Sample</SdBadge>}
                {t.stock_bucket_label && <SdBadge tone="neutral">{t.stock_bucket_label}</SdBadge>}
              </div>
              <div className="mt-0.5 font-mono text-xs text-[#4B5E56]">
                {t.product_label} · {t.qty} pcs · {t.weight} kg · Delivery: {t.delivery_person_name} · {t.dispatched_at_label}
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2.5">
              <SdBadge tone={t.status === 'in_transit' ? 'ice' : 'mint'}>
                {t.status_label}
              </SdBadge>
              {t.can_confirm && (
                <SdButton variant="emerald" size="sm" onClick={() => handleConfirmTransfer(t.id)}>
                  CONFIRM RECEIPT
                </SdButton>
              )}
              <SdButton variant="saffron" size="sm" onClick={() => setSelectedMemo(t)}>
                VIEW MEMO
              </SdButton>
            </div>
          </SdCard>
        ))}
      </div>

      <SdPagination paginator={transfers} />

      <SdModal
        open={Boolean(selectedMemo)}
        title={selectedMemo ? `Memo ${selectedMemo.memo_number}` : ''}
        onClose={() => setSelectedMemo(null)}
      >
        {selectedMemo && (
          <div className="space-y-3 font-mono text-xs">
            <div className="space-y-2 rounded-xl border-2 border-[#111916] bg-white p-4">
              <div><strong>Type:</strong> {selectedMemo.transfer_type_label || selectedMemo.transfer_type}</div>
              <div><strong>Route:</strong> {selectedMemo.title}</div>
              {(selectedMemo.from_location || selectedMemo.to_location) && (
                <div><strong>Location:</strong> {selectedMemo.from_location || '—'} → {selectedMemo.to_location || '—'}</div>
              )}
              <div><strong>Stock Bucket:</strong> {selectedMemo.stock_bucket_label || 'Raw Stock'}</div>
              <div><strong>Material:</strong> {selectedMemo.product_label}</div>
              <div><strong>Quantity / Weight:</strong> {selectedMemo.qty} pcs · {selectedMemo.weight} kg</div>
              <div><strong>Delivery Person:</strong> {selectedMemo.delivery_person_name} {selectedMemo.vehicle_number ? `(${selectedMemo.vehicle_number})` : ''}</div>
              <div><strong>Dispatched By:</strong> {selectedMemo.created_by_name} at {selectedMemo.dispatched_at_label}</div>
              <div><strong>Status:</strong> {selectedMemo.status_label}</div>
              {selectedMemo.confirmed_by_name && (
                <div><strong>Confirmed By:</strong> {selectedMemo.confirmed_by_name} at {selectedMemo.confirmed_at_label}</div>
              )}
            </div>
            {selectedMemo.can_confirm && (
              <div className="flex justify-end">
                <SdButton variant="emerald" size="sm" onClick={() => handleConfirmTransfer(selectedMemo.id)}>
                  CONFIRM RECEIPT
                </SdButton>
              </div>
            )}
          </div>
        )}
      </SdModal>

      {/* Manual Check-Out Modal */}
      <SdModal open={checkOutOpen} onClose={() => setCheckOutOpen(false)} title="Record Material Check-Out / Dispatch" maxWidth="max-w-3xl">
        <form onSubmit={handleCheckOutSubmit} className="space-y-4 font-mono text-xs">
          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkout-type" className="font-bold">Movement Type *</label>
              <SdSelect
                id="checkout-type"
                wrapperClassName="mt-1 w-full"
                value={form.transfer_type}
                onChange={(e) => setForm({ ...form, transfer_type: e.target.value })}
                required
              >
                {transferTypes.map((tt) => (
                  <option key={tt.value} value={tt.value}>{tt.label}</option>
                ))}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkout-from-house" className="font-bold">Source House *</label>
              <SdSelect
                id="checkout-from-house"
                wrapperClassName="mt-1 w-full"
                value={form.from_house_id}
                onChange={(e) => setForm({ ...form, from_house_id: e.target.value })}
                required
              >
                {houses.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkout-bucket" className="font-bold">Source Stock Bucket *</label>
              <SdSelect
                id="checkout-bucket"
                wrapperClassName="mt-1 w-full"
                value={form.stock_bucket}
                onChange={(e) => setForm({ ...form, stock_bucket: e.target.value })}
                required
              >
                {buckets.map((b) => <option key={b.value} value={b.value}>{b.label}</option>)}
              </SdSelect>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="checkout-from-dept" className="font-bold">Source Department</label>
              <SdSelect
                id="checkout-from-dept"
                wrapperClassName="mt-1 w-full"
                value={form.from_department_id}
                onChange={(e) => setForm({ ...form, from_department_id: e.target.value })}
              >
                <option value="">Floor Default</option>
                {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkout-from-loc" className="font-bold">Source Location / Rack</label>
              <SdInput
                id="checkout-from-loc"
                className="mt-1"
                value={form.from_location}
                onChange={(e) => setForm({ ...form, from_location: e.target.value })}
                placeholder="e.g. House-Work Stock"
              />
            </div>
          </div>

          {!isExternal ? (
            <div className="grid gap-3 sm:grid-cols-3 rounded-xl border border-[#111916]/15 bg-[#FAF7F0] p-3">
              {form.transfer_type === 'house_transfer' && (
                <div>
                  <label htmlFor="checkout-to-house" className="font-bold">Destination House *</label>
                  <SdSelect
                    id="checkout-to-house"
                    wrapperClassName="mt-1 w-full"
                    value={form.to_house_id}
                    onChange={(e) => setForm({ ...form, to_house_id: e.target.value })}
                    required
                  >
                    {houses.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
                  </SdSelect>
                </div>
              )}
              <div>
                <label htmlFor="checkout-to-dept" className="font-bold">
                  {form.transfer_type === 'department_transfer' ? 'Receiving Department *' : 'Destination Department'}
                </label>
                <SdSelect
                  id="checkout-to-dept"
                  wrapperClassName="mt-1 w-full"
                  value={form.to_department_id}
                  onChange={(e) => setForm({ ...form, to_department_id: e.target.value })}
                  required={form.transfer_type === 'department_transfer'}
                >
                  <option value="">Select Department</option>
                  {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                </SdSelect>
              </div>
              <div>
                <label htmlFor="checkout-to-loc" className="font-bold">Destination Location</label>
                <SdInput
                  id="checkout-to-loc"
                  className="mt-1"
                  value={form.to_location}
                  onChange={(e) => setForm({ ...form, to_location: e.target.value })}
                  placeholder="e.g. Top Floor Rack"
                />
              </div>
            </div>
          ) : (
            <div className="grid gap-3 sm:grid-cols-3 rounded-xl border border-[#111916]/15 bg-[#FFF8E6] p-3">
              <div>
                <label htmlFor="checkout-client" className="font-bold">Client</label>
                <SdSelect
                  id="checkout-client"
                  wrapperClassName="mt-1 w-full"
                  value={form.client_id}
                  onChange={(e) => setForm({ ...form, client_id: e.target.value })}
                >
                  <option value="">External Recipient Below</option>
                  {clients.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </SdSelect>
              </div>
              <div>
                <label htmlFor="checkout-recipient" className="font-bold">External Recipient Name</label>
                <SdInput
                  id="checkout-recipient"
                  className="mt-1"
                  value={form.external_recipient_name}
                  onChange={(e) => setForm({ ...form, external_recipient_name: e.target.value })}
                  placeholder="If not listed client"
                />
              </div>
              <div>
                <label htmlFor="checkout-sample-ref" className="font-bold">Sample / Dispatch Ref</label>
                <SdInput
                  id="checkout-sample-ref"
                  className="mt-1"
                  value={form.sample_reference}
                  onChange={(e) => setForm({ ...form, sample_reference: e.target.value })}
                  placeholder="SMP-01 or INV-101"
                />
              </div>
            </div>
          )}

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkout-product" className="font-bold">Product *</label>
              <SdSelect
                id="checkout-product"
                wrapperClassName="mt-1 w-full"
                value={form.product_id}
                onChange={(e) => {
                  const prod = products.find((p) => String(p.id) === e.target.value);
                  const firstVar = prod?.variants?.[0];
                  setForm({
                    ...form,
                    product_id: e.target.value,
                    product_variant_id: firstVar ? String(firstVar.id) : '',
                    colour_id: firstVar?.colours?.[0] ? String(firstVar.colours[0].id) : '',
                  });
                }}
                required
              >
                {products.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.code})</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkout-variant" className="font-bold">Variant *</label>
              <SdSelect
                id="checkout-variant"
                wrapperClassName="mt-1 w-full"
                value={form.product_variant_id}
                onChange={(e) => {
                  const vr = selectedVariants.find((v) => String(v.id) === e.target.value);
                  setForm({
                    ...form,
                    product_variant_id: e.target.value,
                    colour_id: vr?.colours?.[0] ? String(vr.colours[0].id) : '',
                  });
                }}
                required
              >
                {selectedVariants.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="checkout-colour" className="font-bold">Colour *</label>
              <SdSelect
                id="checkout-colour"
                wrapperClassName="mt-1 w-full"
                value={form.colour_id}
                onChange={(e) => setForm({ ...form, colour_id: e.target.value })}
                required
              >
                {selectedColours.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </SdSelect>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="checkout-qty" className="font-bold">Qty</label>
              <SdInput
                id="checkout-qty"
                className="mt-1"
                type="number"
                min="0"
                value={form.qty}
                onChange={(e) => setForm({ ...form, qty: e.target.value })}
              />
            </div>
            <div>
              <label htmlFor="checkout-weight" className="font-bold">Weight (kg) *</label>
              <SdInput
                id="checkout-weight"
                className="mt-1"
                type="number"
                step="0.001"
                min="0.001"
                value={form.weight}
                onChange={(e) => setForm({ ...form, weight: e.target.value })}
                required
              />
              {errors.weight && <p className="mt-1 text-[#D92D4B]">{errors.weight}</p>}
            </div>
            <div>
              <label htmlFor="checkout-delivery" className="font-bold">Delivery Person</label>
              <SdSelect
                id="checkout-delivery"
                wrapperClassName="mt-1 w-full"
                value={form.delivery_person_id}
                onChange={(e) => setForm({ ...form, delivery_person_id: e.target.value })}
              >
                <option value="">Internal / Self</option>
                {deliveryPersons.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </SdSelect>
            </div>
          </div>

          <div>
            <label htmlFor="checkout-notes" className="font-bold">Notes</label>
            <SdInput
              id="checkout-notes"
              className="mt-1"
              value={form.notes}
              onChange={(e) => setForm({ ...form, notes: e.target.value })}
              placeholder="Dispatch memo instructions"
            />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" onClick={() => setCheckOutOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="saffron" disabled={submitting}>
              {submitting ? 'DISPATCHING...' : 'RECORD CHECK-OUT'}
            </SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
