import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function Inbox({ slips, counts = {}, filters = {}, filterOptions = {} }) {
  const [search, setSearch] = useState(filters.search || '');

  const applyFilter = (overrides) => {
    router.get('/approvals', {
      ...filters,
      search,
      ...overrides,
    }, { preserveState: true, replace: true });
  };

  const tabs = [
    { key: 'waiting', label: `Waiting (${counts.waiting ?? 0})` },
    { key: 'on_hold', label: `On hold (${counts.on_hold ?? 0})` },
    { key: 'approved', label: 'Approved' },
    { key: 'rejected', label: 'Rejected' },
    { key: 'all', label: 'All' },
  ];

  const statusTone = (status) => {
    if (status === 'approved') return 'mint';
    if (status === 'rejected') return 'blush';
    if (status === 'on_hold' || status === 'semi_approved') return 'amber';
    return 'ice';
  };

  return (
    <AppShell breadcrumb="APPROVALS / APPROVAL INBOX">
      <Head title="Approval Inbox" />
      <SdPageHeader
        title="Approval Inbox"
        tag="Slips"
        subtitle="Review each weighed slip. The oldest are on top."
      />

      {/* Tabs */}
      <div className="mb-4 flex flex-wrap items-center gap-2">
        {tabs.map((tab) => (
          <button
            key={tab.key}
            type="button"
            onClick={() => applyFilter({ tab: tab.key })}
            className={cn(
              'rounded-full border-2 border-[#111916] px-4 py-1.5 text-xs font-bold transition-colors',
              (filters.tab || 'waiting') === tab.key
                ? 'bg-[#111916] text-white'
                : 'bg-white text-[#111916] hover:bg-[#FAF7F0]'
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            applyFilter({ search });
          }}
        >
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search slip number, product or TL"
          />
        </form>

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
          value={filters.product_id || ''}
          onChange={(e) => applyFilter({ product_id: e.target.value || null })}
        >
          <option value="">Product</option>
          {(filterOptions.products || []).map((p) => (
            <option key={p.id} value={p.id}>{p.name}</option>
          ))}
        </SdSelect>

        <SdSearchInput
          type="date"
          value={filters.date || ''}
          onChange={(e) => applyFilter({ date: e.target.value || null })}
          className="font-semibold"
        />
      </div>

      {/* Slip Rows */}
      <div className="space-y-3.5">
        {(slips?.data || []).length === 0 ? (
          <SdCard className="py-10 text-center font-mono text-sm text-[#4B5E56]">
            No slips match the selected filters.
          </SdCard>
        ) : (
          slips.data.map((slip) => (
            <SdCard
              key={slip.id}
              lift
              className="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-6"
            >
              <div>
                <div className="text-lg font-extrabold text-[#111916]">
                  Slip #{slip.slip_number}
                </div>
                <div className="mt-0.5 font-mono text-xs text-[#4B5E56]">
                  {slip.product_label}
                </div>
                <div className="mt-0.5 font-mono text-xs text-[#4B5E56]">
                  {slip.house_name} · {slip.creator_name} · {slip.created_at_label}
                </div>
              </div>

              <div className="flex flex-wrap items-center gap-3">
                <span className="font-mono text-xl font-extrabold text-[#111916]">
                  {Number(slip.net_weight).toFixed(1)} kg
                </span>
                <SdBadge tone={statusTone(slip.status)}>{slip.status_label}</SdBadge>
                {(slip.status === 'pending' || slip.status === 'on_hold') && (
                  <SdBadge tone={slip.waiting_days >= 3 ? 'blush' : 'amber'}>
                    Waiting {slip.waiting_days} {slip.waiting_days === 1 ? 'day' : 'days'}
                  </SdBadge>
                )}
                <Link href={`/approvals/slips/${slip.id}`}>
                  <SdButton variant="saffron" size="sm">REVIEW</SdButton>
                </Link>
              </div>
            </SdCard>
          ))
        )}
      </div>

      <SdPagination paginator={slips} />
    </AppShell>
  );
}
