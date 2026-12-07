import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdModal, SdPageHeader, SdPagination } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function Transfers({ transfers, counts = {}, tab = 'waiting' }) {
  const [selectedMemo, setSelectedMemo] = useState(null);

  const switchTab = (nextTab) => {
    router.get('/stock/transfers', { tab: nextTab }, { preserveState: true, replace: true });
  };

  const tabs = [
    { key: 'waiting', label: `Waiting for confirmation (${counts.waiting ?? 0})` },
    { key: 'confirmed', label: 'Confirmed' },
    { key: 'all', label: 'All' },
  ];

  return (
    <AppShell breadcrumb="STOCK / TRANSFERS">
      <Head title="Transfers in Transit" />
      <SdPageHeader
        title="Transfers in Transit"
        tag="Stock"
        subtitle="Stock sent out and not yet confirmed. It is added at the house only after the house TL confirms."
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
              <div className="text-lg font-extrabold text-[#111916]">
                Memo {t.memo_number} · {t.title}
              </div>
              <div className="mt-0.5 font-mono text-xs text-[#4B5E56]">
                {t.product_label} · {t.qty} pcs · {t.weight} kg · Delivery: {t.delivery_person_name} · {t.dispatched_at_label}
              </div>
            </div>

            <div className="flex items-center gap-3">
              <SdBadge tone={t.status === 'in_transit' ? 'ice' : 'mint'}>
                {t.status_label}
              </SdBadge>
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
          <div className="space-y-2.5 rounded-xl border-2 border-[#111916] bg-white p-4 font-mono text-xs">
            <div><strong>Route:</strong> {selectedMemo.title}</div>
            <div><strong>Material:</strong> {selectedMemo.product_label}</div>
            <div><strong>Quantity / Weight:</strong> {selectedMemo.qty} pcs · {selectedMemo.weight} kg</div>
            <div><strong>Delivery Person:</strong> {selectedMemo.delivery_person_name} {selectedMemo.vehicle_number ? `(${selectedMemo.vehicle_number})` : ''}</div>
            <div><strong>Dispatched By:</strong> {selectedMemo.created_by_name} at {selectedMemo.dispatched_at_label}</div>
            <div><strong>Status:</strong> {selectedMemo.status_label}</div>
            {selectedMemo.confirmed_by_name && (
              <div><strong>Confirmed By:</strong> {selectedMemo.confirmed_by_name} at {selectedMemo.confirmed_at_label}</div>
            )}
          </div>
        )}
      </SdModal>
    </AppShell>
  );
}
