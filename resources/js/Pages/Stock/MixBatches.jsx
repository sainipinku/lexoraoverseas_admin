import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdModal, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function MixBatches({ batches, filters = {}, houses = [] }) {
  const [search, setSearch] = useState(filters.search || '');
  const [activeBatch, setActiveBatch] = useState(null);

  const applyFilter = (overrides) => {
    router.get('/stock/mix-batches', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  return (
    <AppShell breadcrumb="STOCK / MIX BATCHES">
      <Head title="Mix Batches" />
      <SdPageHeader
        title="Mix Batches"
        tag="View only"
        subtitle="Batches made by mixing approved slips. Wastage is worked out for you."
      />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search batch number"
          />
        </form>
        <SdSelect wrapperClassName="w-full" value={filters.house_id || ''} onChange={(e) => applyFilter({ house_id: e.target.value || null })}>
          <option value="">House</option>
          {houses.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}
        </SdSelect>
        <SdSelect wrapperClassName="w-full" value={filters.destination_type || ''} onChange={(e) => applyFilter({ destination_type: e.target.value || null })}>
          <option value="">Sent to</option>
          <option value="top_floor">Top floor</option>
          <option value="house">House</option>
        </SdSelect>
        <SdSearchInput
          type="date"
          value={filters.date || ''}
          onChange={(e) => applyFilter({ date: e.target.value || null })}
        />
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Batch</th>
              <th className="px-4 py-3.5">Date</th>
              <th className="px-4 py-3.5">Slips</th>
              <th className="px-4 py-3.5">Used</th>
              <th className="px-4 py-3.5">Output</th>
              <th className="px-4 py-3.5">Wastage</th>
              <th className="px-4 py-3.5">Sent to</th>
              <th className="px-4 py-3.5">TL</th>
              <th className="px-5 py-3.5" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(batches?.data || []).map((b) => (
              <tr key={b.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{b.batch_number}</td>
                <td className="px-4 py-3.5">{b.date_label}</td>
                <td className="px-4 py-3.5">{b.slips_count}</td>
                <td className="px-4 py-3.5">{b.used_weight} kg</td>
                <td className="px-4 py-3.5">{b.output_weight} kg</td>
                <td className="px-4 py-3.5">{b.wastage_weight} kg ({b.wastage_percent}%)</td>
                <td className="px-4 py-3.5">{b.sent_to}</td>
                <td className="px-4 py-3.5">{b.tl_name}</td>
                <td className="px-5 py-3.5 text-right">
                  <SdButton variant="white" size="sm" onClick={() => setActiveBatch(b)}>VIEW</SdButton>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      <p className="mt-3 font-mono text-xs text-[#4B5E56]">
        Used weight cannot be more than the approved weight on the slip. Wastage = weight used minus output.
      </p>

      <SdPagination paginator={batches} />

      <SdModal
        open={Boolean(activeBatch)}
        title={activeBatch ? `Batch ${activeBatch.batch_number}` : ''}
        onClose={() => setActiveBatch(null)}
      >
        {activeBatch && (
          <div className="space-y-4 font-mono text-xs">
            <div className="rounded-xl border-2 border-[#111916] bg-white p-3">
              <div><strong>House:</strong> {activeBatch.house_name} · <strong>Sent to:</strong> {activeBatch.sent_to}</div>
              <div><strong>Used:</strong> {activeBatch.used_weight} kg · <strong>Output:</strong> {activeBatch.output_weight} kg</div>
              <div><strong>Wastage:</strong> {activeBatch.wastage_weight} kg ({activeBatch.wastage_percent}%)</div>
              <div><strong>QR Payload:</strong> {activeBatch.qr_payload}</div>
            </div>
            <div>
              <div className="mb-2 font-bold uppercase text-[#4B5E56]">Source Raw Slips</div>
              <div className="space-y-2">
                {activeBatch.slips.map((s) => (
                  <div key={s.id} className="flex items-center justify-between rounded-xl border border-[#111916]/25 bg-white px-3 py-2">
                    <span><strong>Slip #{s.slip_number}</strong> · {s.product_label}</span>
                    <span className="font-bold">{s.weight_used} kg</span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        )}
      </SdModal>
    </AppShell>
  );
}
