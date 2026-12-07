import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdCard, SdPageHeader, SdPagination, SdSearchInput, SdSelect, SdStatCard } from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function Receipts({ receipts, stats = {}, filters = {}, filterOptions = {} }) {
  const [expandedId, setExpandedId] = useState(null);
  const [receiptNumber, setReceiptNumber] = useState(filters.receipt_number || '');

  const applyFilter = (overrides) => {
    router.get('/stock/receipts', {
      ...filters,
      receipt_number: receiptNumber,
      ...overrides,
    }, { preserveState: true, replace: true });
  };

  return (
    <AppShell breadcrumb="STOCK / RECEIPTS">
      <Head title="Receipts" />
      <SdPageHeader
        title="Receipts"
        tag="Receipts"
        subtitle="Material received and weighed on the bottom floor."
      />

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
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
        <form
          onSubmit={(e) => {
            e.preventDefault();
            applyFilter({ receipt_number: receiptNumber });
          }}
        >
          <SdSearchInput
            value={receiptNumber}
            onChange={(e) => setReceiptNumber(e.target.value)}
            placeholder="Receipt number"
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
              <th className="px-4 py-3.5">House</th>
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
                    <td className="px-4 py-3.5">{r.house_name}</td>
                    <td className="px-4 py-3.5">{r.slips_count}</td>
                    <td className="px-4 py-3.5">{r.total_weight} kg</td>
                    <td className="px-5 py-3.5">
                      <SdBadge tone={r.all_approved ? 'mint' : 'ice'}>{r.status_label}</SdBadge>
                    </td>
                  </tr>
                  {isExpanded && (
                    <tr className="bg-[#FAF7F0]">
                      <td colSpan={7} className="px-6 py-3">
                        <div className="space-y-2 text-xs">
                          {r.slips.map((s) => (
                            <div key={s.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#111916]/20 bg-white px-4 py-2">
                              <span>
                                <strong>Slip #{s.slip_number}</strong> · {s.product_label}
                              </span>
                              <div className="flex items-center gap-3">
                                <span>{s.net_weight} kg</span>
                                <SdBadge tone="neutral">{s.status_label}</SdBadge>
                                <Link href={`/approvals/slips/${s.id}`} className="font-bold underline">
                                  Open
                                </Link>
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
    </AppShell>
  );
}
