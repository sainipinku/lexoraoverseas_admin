import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdCard, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function WhoDidWhat({ logs, filters = {}, filterOptions = {} }) {
  const [search, setSearch] = useState(filters.search || '');
  const [selectedLog, setSelectedLog] = useState(logs?.data?.[0] || null);

  const applyFilter = (overrides) => {
    router.get('/history', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const diffRows = (() => {
    if (!selectedLog) return [];
    const before = selectedLog.before_values || {};
    const after = selectedLog.after_values || {};
    const keys = Array.from(new Set([...Object.keys(before), ...Object.keys(after)]));
    return keys.map((k) => ({
      field: k.replace(/_/g, ' '),
      before: before[k] !== undefined ? String(before[k]) : '—',
      after: after[k] !== undefined ? String(after[k]) : '—',
    }));
  })();

  return (
    <AppShell breadcrumb="HISTORY / WHO DID WHAT">
      <Head title="Who Did What" />
      <SdPageHeader
        title="Who Did What"
        tag="Audit trail"
        subtitle="A record of every action. Nothing here can be changed or deleted."
      />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <SdSearchInput
          type="date"
          value={filters.from || ''}
          onChange={(e) => applyFilter({ from: e.target.value || null })}
        />
        <SdSelect wrapperClassName="w-full" value={filters.actor_id || ''} onChange={(e) => applyFilter({ actor_id: e.target.value || null })}>
          <option value="">Person</option>
          {(filterOptions.actors || []).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
        </SdSelect>
        <SdSelect wrapperClassName="w-full" value={filters.action || ''} onChange={(e) => applyFilter({ action: e.target.value || null })}>
          <option value="">Action</option>
          {(filterOptions.actions || []).map((act) => <option key={act} value={act}>{act}</option>)}
        </SdSelect>
        <SdSelect wrapperClassName="w-full" value={filters.record_type || ''} onChange={(e) => applyFilter({ record_type: e.target.value || null })}>
          <option value="">Record type</option>
          {(filterOptions.recordTypes || []).map((rt) => <option key={rt} value={rt}>{rt}</option>)}
        </SdSelect>
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search record number"
          />
        </form>
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-xs sm:text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Time</th>
              <th className="px-4 py-3.5">Who</th>
              <th className="px-4 py-3.5">What happened</th>
              <th className="px-4 py-3.5">Record</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(logs?.data || []).map((log) => (
              <tr key={log.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3">{log.time_label}</td>
                <td className="px-4 py-3">{log.actor_name} · {log.actor_role}</td>
                <td className="px-4 py-3">{log.summary}</td>
                <td className="px-4 py-3">
                  <SdBadge tone="ice">{log.record_label}</SdBadge>
                </td>
                <td className="px-5 py-3 text-right">
                  <button
                    type="button"
                    onClick={() => setSelectedLog(log)}
                    className="font-mono text-xs font-bold underline"
                  >
                    See changes
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      {selectedLog && (
        <SdCard className="mt-5 overflow-x-auto p-0">
          <div className="border-b-2 border-[#111916]/10 px-5 py-3 font-mono text-xs font-bold uppercase text-[#4B5E56]">
            Changes for {selectedLog.record_label} ({selectedLog.time_label})
          </div>
          <table className="w-full text-left font-mono text-sm">
            <thead>
              <tr className="border-b border-[#111916]/10 text-xs uppercase text-[#4B5E56]">
                <th className="px-5 py-2.5">Field</th>
                <th className="px-4 py-2.5">Before</th>
                <th className="px-5 py-2.5">After</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#111916]/10">
              {diffRows.length === 0 ? (
                <tr>
                  <td colSpan={3} className="px-5 py-4 text-xs text-[#4B5E56]">
                    {selectedLog.summary}
                  </td>
                </tr>
              ) : (
                diffRows.map((row) => (
                  <tr key={row.field}>
                    <td className="px-5 py-2.5 capitalize">{row.field}</td>
                    <td className="px-4 py-2.5 text-[#4B5E56]">{row.before}</td>
                    <td className="px-5 py-2.5 font-bold">{row.after}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </SdCard>
      )}

      <SdPagination paginator={logs} />
    </AppShell>
  );
}
