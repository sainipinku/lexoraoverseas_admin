import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function Houses({ houses = [], filters = {} }) {
  const [search, setSearch] = useState(filters.search || '');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ name: '', code: '', area: '', is_active: true });
  const errors = usePage().props?.errors || {};

  const applyFilter = (overrides) => {
    router.get('/people/houses', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const openCreate = () => {
    setEditing(null);
    setForm({ name: '', code: '', area: '', is_active: true });
    setModalOpen(true);
  };

  const openEdit = (h) => {
    setEditing(h);
    setForm({ name: h.name, code: h.code, area: h.area || '', is_active: h.is_active });
    setModalOpen(true);
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const opts = { onSuccess: () => setModalOpen(false) };
    if (editing) {
      router.put(`/people/houses/${editing.id}`, form, opts);
    } else {
      router.post('/people/houses', form, opts);
    }
  };

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / HOUSES">
      <Head title="Houses" />
      <SdPageHeader
        title="Houses"
        tag="SuperAdmin only"
        subtitle="The places where stock is held."
        actions={
          <SdButton variant="saffron" size="md" onClick={openCreate}>+ ADD HOUSE</SdButton>
        }
      />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search name or code"
          />
        </form>
        <SdSelect wrapperClassName="w-full" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value || null })}>
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </SdSelect>
      </div>

      {errors.is_active && (
        <div className="mb-4 rounded-xl border-2 border-[#111916] bg-[#FDE4E8] p-3 font-mono text-xs font-bold text-[#8F1D33]">
          {errors.is_active}
        </div>
      )}

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">House</th>
              <th className="px-4 py-3.5">Code</th>
              <th className="px-4 py-3.5">Area</th>
              <th className="px-4 py-3.5">TLs</th>
              <th className="px-4 py-3.5">Raw stock</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {houses.map((h) => (
              <tr key={h.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{h.name}</td>
                <td className="px-4 py-3.5">{h.code}</td>
                <td className="px-4 py-3.5">{h.area}</td>
                <td className="px-4 py-3.5">{h.tls_count}</td>
                <td className="px-4 py-3.5 font-bold">{formatKg(h.raw_stock, 1)}</td>
                <td className="px-4 py-3.5">
                  <SdBadge tone={h.is_active ? 'mint' : 'blush'}>{h.is_active ? 'Active' : 'Inactive'}</SdBadge>
                </td>
                <td className="px-5 py-3.5 text-right">
                  <SdButton variant="white" size="sm" onClick={() => openEdit(h)}>EDIT</SdButton>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      {houses.find((h) => h.raw_stock > 0) && (
        <p className="mt-3 font-mono text-xs text-[#4B5E56]">
          {houses[0].name} still holds {formatKg(houses[0].raw_stock, 1)}. Move the stock before making it inactive.
        </p>
      )}

      <SdModal open={modalOpen} title={editing ? `Edit ${editing.name}` : 'Add House'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">House Name *</label>
            <SdInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required className="mt-1" />
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label className="font-bold">Code *</label>
              <SdInput value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} required className="mt-1" />
            </div>
            <div>
              <label className="font-bold">Area</label>
              <SdInput value={form.area} onChange={(e) => setForm({ ...form, area: e.target.value })} className="mt-1" />
            </div>
          </div>
          <div>
            <label className="font-bold">Status</label>
            <select
              value={form.is_active ? '1' : '0'}
              onChange={(e) => setForm({ ...form, is_active: e.target.value === '1' })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
            {errors.is_active && <p className="mt-1 text-[#D92D4B]">{errors.is_active}</p>}
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE</SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
