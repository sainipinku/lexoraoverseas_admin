import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPagination, SdSearchInput, SdSelect, SdStatCard } from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function StockHistory({
  entries,
  totals = {},
  filters = {},
  filterOptions = {},
  canCorrect = false,
}) {
  const [search, setSearch] = useState(filters.search || '');
  const [modalOpen, setModalOpen] = useState(false);
  const [corrForm, setCorrForm] = useState({
    house_id: filters.house_id || filterOptions.houses?.[0]?.id || '',
    product_id: filterOptions.products?.[0]?.id || '',
    product_variant_id: '',
    colour_id: '',
    qty_delta: 0,
    weight_delta: '',
    reference_code: '',
    reason: '',
  });

  const applyFilter = (overrides) => {
    router.get('/stock/history', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const selectedFilterProduct = (filterOptions.products || []).find((p) => p.id === filters.product_id);
  const corrProduct = (filterOptions.products || []).find((p) => Number(p.id) === Number(corrForm.product_id));
  const corrVariants = corrProduct?.variants || [];
  const corrVariant = corrVariants.find((v) => Number(v.id) === Number(corrForm.product_variant_id)) || corrVariants[0];
  const corrColours = corrVariant?.colours || [];

  const submitCorrection = (e) => {
    e.preventDefault();
    router.post('/stock/history/correction', {
      ...corrForm,
      product_variant_id: corrForm.product_variant_id || corrVariant?.id,
      colour_id: corrForm.colour_id || corrColours[0]?.id,
    }, {
      onSuccess: () => {
        setModalOpen(false);
        setCorrForm((f) => ({ ...f, weight_delta: '', reference_code: '', reason: '' }));
      },
    });
  };

  const entryTone = (type) => {
    if (type === 'in') return 'mint';
    if (type === 'out') return 'amber';
    return 'ice';
  };

  return (
    <AppShell breadcrumb="STOCK / STOCK HISTORY">
      <Head title="Stock History" />
      <SdPageHeader
        title="Stock History"
        tag="Cannot be changed"
        subtitle="Every movement of stock. A correction is a new row with a reason."
        actions={
          canCorrect && (
            <SdButton variant="saffron" size="md" onClick={() => setModalOpen(true)}>
              + ADD CORRECTION
            </SdButton>
          )
        }
      />

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8">
        <SdSelect wrapperClassName="w-full" value={filters.house_id || ''} onChange={(e) => applyFilter({ house_id: e.target.value || null })}>
          <option value="">House</option>
          {(filterOptions.houses || []).map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
        </SdSelect>

        <SdSelect wrapperClassName="w-full" value={filters.department_id || ''} onChange={(e) => applyFilter({ department_id: e.target.value || null })}>
          <option value="">Department</option>
          {(filterOptions.departments || []).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </SdSelect>

        <SdSelect wrapperClassName="w-full" value={filters.stock_bucket || ''} onChange={(e) => applyFilter({ stock_bucket: e.target.value || null })}>
          <option value="">Bucket</option>
          {(filterOptions.buckets || []).map((b) => <option key={b.value} value={b.value}>{b.label}</option>)}
        </SdSelect>

        <SdSelect wrapperClassName="w-full" value={filters.floor || ''} onChange={(e) => applyFilter({ floor: e.target.value || null })}>
          <option value="">Floor</option>
          {(filterOptions.floors || []).map((f) => <option key={f.value} value={f.value}>{f.label}</option>)}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.product_id || ''}
          onChange={(e) => applyFilter({ product_id: e.target.value || null, variant_id: null, colour_id: null })}
        >
          <option value="">Product</option>
          {(filterOptions.products || []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </SdSelect>

        <SdSelect wrapperClassName="w-full" value={filters.variant_id || ''} onChange={(e) => applyFilter({ variant_id: e.target.value || null, colour_id: null })}>
          <option value="">Variant</option>
          {(selectedFilterProduct?.variants || []).map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
        </SdSelect>

        <SdSelect wrapperClassName="w-full" value={filters.type || ''} onChange={(e) => applyFilter({ type: e.target.value || null })}>
          <option value="">Type</option>
          {(filterOptions.types || []).map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
        </SdSelect>

        <SdSearchInput
          type="date"
          value={filters.from || ''}
          onChange={(e) => applyFilter({ from: e.target.value || null })}
        />

        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search"
          />
        </form>
      </div>

      {/* Totals */}
      <div className="mb-5 grid gap-4 sm:grid-cols-3">
        <SdStatCard label="TOTAL IN" value={formatKg(totals.total_in ?? 0, 0)} valueColor="text-[#168351]" />
        <SdStatCard label="TOTAL OUT" value={formatKg(totals.total_out ?? 0, 0)} valueColor="text-[#2B6CB0]" />
        <SdStatCard label="BALANCE" value={formatKg(totals.balance ?? 0, 0)} />
      </div>

      {/* Append-Only Ledger Table */}
      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-xs sm:text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-4 py-3.5" />
              <th className="px-3 py-3.5">Date</th>
              <th className="px-3 py-3.5">Reference</th>
              <th className="px-3 py-3.5">Product</th>
              <th className="px-3 py-3.5">House / Dept</th>
              <th className="px-3 py-3.5">Bucket</th>
              <th className="px-3 py-3.5">Type</th>
              <th className="px-3 py-3.5">Weight</th>
              <th className="px-3 py-3.5">Balance</th>
              <th className="px-4 py-3.5">By</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(entries?.data || []).map((entry) => (
              <React.Fragment key={entry.id}>
                <tr className={entry.entry_type === 'correction' ? 'bg-[#FFFDF2]' : 'hover:bg-[#FAF7F0]'}>
                  <td className="px-4 py-3 text-[#4B5E56]" title="Immutable ledger entry">
                    <span className="inline-flex items-center gap-1 text-xs">
                      <Lock className="h-3.5 w-3.5" /> Locked
                    </span>
                  </td>
                  <td className="px-3 py-3">{entry.date_label}</td>
                  <td className="px-3 py-3 font-semibold">{entry.reference_code}</td>
                  <td className="px-3 py-3">{entry.product_label}</td>
                  <td className="px-3 py-3 text-xs">
                    <div>{entry.house_name}</div>
                    <div className="text-[#5E6E66]">{entry.department_name}{entry.location_name ? ` · ${entry.location_name}` : ''}</div>
                  </td>
                  <td className="px-3 py-3 text-xs">{entry.stock_bucket_label || 'Raw Stock'}</td>
                  <td className="px-3 py-3">
                    <SdBadge tone={entryTone(entry.entry_type)}>{entry.entry_type_label}</SdBadge>
                  </td>
                  <td className="px-3 py-3 font-bold">
                    {entry.weight_delta > 0 ? `+${entry.weight_delta}` : entry.weight_delta} kg
                  </td>
                  <td className="px-3 py-3">{entry.running_balance}</td>
                  <td className="px-4 py-3">{entry.actor_name}</td>
                </tr>
                {entry.reason && (
                  <tr className="bg-[#FAF7F0]/70">
                    <td colSpan={10} className="px-6 py-1.5 font-mono text-xs text-[#4B5E56]">
                      Reason: {entry.reason}
                    </td>
                  </tr>
                )}
              </React.Fragment>
            ))}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={entries} />

      <SdModal open={modalOpen} title="Add Stock Ledger Correction" onClose={() => setModalOpen(false)}>
        <form onSubmit={submitCorrection} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">House</label>
            <select
              value={corrForm.house_id}
              onChange={(e) => setCorrForm({ ...corrForm, house_id: e.target.value })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              {(filterOptions.houses || []).map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
            </select>
          </div>
          <div>
            <label className="font-bold">Product</label>
            <select
              value={corrForm.product_id}
              onChange={(e) => setCorrForm({ ...corrForm, product_id: e.target.value, product_variant_id: '', colour_id: '' })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              {(filterOptions.products || []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label className="font-bold">Variant</label>
              <select
                value={corrForm.product_variant_id || corrVariant?.id || ''}
                onChange={(e) => setCorrForm({ ...corrForm, product_variant_id: e.target.value, colour_id: '' })}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
              >
                {corrVariants.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
              </select>
            </div>
            <div>
              <label className="font-bold">Colour</label>
              <select
                value={corrForm.colour_id || corrColours[0]?.id || ''}
                onChange={(e) => setCorrForm({ ...corrForm, colour_id: e.target.value })}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
              >
                {corrColours.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
            </div>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label className="font-bold">Reference</label>
              <SdInput
                value={corrForm.reference_code}
                onChange={(e) => setCorrForm({ ...corrForm, reference_code: e.target.value })}
                placeholder="Slip #1030"
                required
              />
            </div>
            <div>
              <label className="font-bold">Weight Delta (kg)</label>
              <SdInput
                type="number"
                step="0.001"
                value={corrForm.weight_delta}
                onChange={(e) => setCorrForm({ ...corrForm, weight_delta: e.target.value })}
                placeholder="-2.0"
                required
              />
            </div>
          </div>
          <div>
            <label className="font-bold">Reason *</label>
            <textarea
              rows={2}
              value={corrForm.reason}
              onChange={(e) => setCorrForm({ ...corrForm, reason: e.target.value })}
              placeholder="Scale error found on recheck"
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2.5"
              required
            />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">APPEND CORRECTION</SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
