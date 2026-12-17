import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function Houses({ houses = [], deletedCount = 0, filters = {}, canManage = true }) {
  const isDeletedView = filters.status === 'deleted';

  const [search, setSearch] = useState(filters.search || '');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ name: '', area: '', is_active: true });
  const [deleteTarget, setDeleteTarget] = useState(null);

  const applyFilter = (overrides) => {
    router.get('/people/houses', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const openDeletedList = () => {
    setSearch('');
    router.get('/people/houses', { status: 'deleted' }, { preserveState: true, replace: true });
  };

  const openAllHouses = () => {
    setSearch('');
    router.get('/people/houses', { status: null }, { preserveState: true, replace: true });
  };

  const openCreate = () => {
    setEditing(null);
    setForm({ name: '', area: '', is_active: true });
    setModalOpen(true);
  };

  const openEdit = (h) => {
    setEditing(h);
    setForm({ name: h.name, area: h.area || '', is_active: h.is_active });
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

  const handleToggleStatus = (h) => {
    router.patch(`/people/houses/${h.id}/status`, { is_active: !h.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/people/houses/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (h) => {
    router.post(`/people/houses/${h.id}/restore`, {}, { preserveScroll: true });
  };

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';
  const houseWithStock = houses.find((h) => !h.is_deleted && h.raw_stock > 0);

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / HOUSES">
      <Head title="Houses" />
      <SdPageHeader
        title="Houses"
        tag="SuperAdmin only"
        subtitle="The places where stock is held."
        actions={
          canManage ? (
            <div className="flex flex-wrap items-center gap-2.5">
              {isDeletedView ? (
                <SdButton type="button" variant="white" size="md" onClick={openAllHouses}>
                  ALL HOUSES
                </SdButton>
              ) : deletedCount > 0 ? (
                <SdButton type="button" variant="white" size="md" onClick={openDeletedList}>
                  DELETED HOUSES
                </SdButton>
              ) : null}
              <SdButton variant="saffron" size="md" onClick={openCreate}>+ ADD HOUSE</SdButton>
            </div>
          ) : null
        }
      />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search house or area"
          />
        </form>
        <SdSelect
          aria-label="House status filter"
          wrapperClassName="w-full"
          value={filters.status || ''}
          onChange={(e) => applyFilter({ status: e.target.value || null })}
        >
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="deleted">Deleted</option>
        </SdSelect>
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-xs">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-[11px] uppercase text-[#4B5E56]">
              <th className="whitespace-nowrap px-4 py-3">House</th>
              <th className="whitespace-nowrap px-4 py-3">Area</th>
              <th className="whitespace-nowrap px-4 py-3">TLs</th>
              <th className="whitespace-nowrap px-4 py-3">Raw stock</th>
              <th className="whitespace-nowrap px-4 py-3">Status</th>
              <th className="whitespace-nowrap px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {houses.length === 0 ? (
              <tr>
                <td colSpan={6} className="px-4 py-6 text-center text-[#4B5E56]">
                  {isDeletedView ? 'No deleted houses found.' : 'No houses found.'}
                </td>
              </tr>
            ) : (
              houses.map((h) => {
                const badgeTone = h.is_deleted ? 'blush' : h.is_active ? 'mint' : 'amber';
                const badgeLabel = h.is_deleted ? 'Deleted' : h.is_active ? 'Active' : 'Inactive';

                return (
                  <tr key={h.id} className="hover:bg-[#FAF7F0]">
                    <td className="whitespace-nowrap px-4 py-3 font-bold text-sm">{h.name}</td>
                    <td className="px-4 py-3">{h.area || '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3">{h.tls_count}</td>
                    <td className="whitespace-nowrap px-4 py-3 font-bold">{formatKg(h.raw_stock, 1)}</td>
                    <td className="whitespace-nowrap px-4 py-3">
                      <SdBadge tone={badgeTone} className="whitespace-nowrap">{badgeLabel}</SdBadge>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">
                      <div className="inline-flex flex-nowrap items-center justify-end gap-1.5">
                        {!canManage ? null : h.is_deleted ? (
                          <SdButton
                            type="button"
                            variant="emerald"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => handleRestore(h)}
                          >
                            RESTORE
                          </SdButton>
                        ) : (
                          <>
                            <SdButton
                              type="button"
                              variant={h.is_active ? 'white' : 'emerald'}
                              size="sm"
                              className={actionBtnClass}
                              onClick={() => handleToggleStatus(h)}
                            >
                              {h.is_active ? 'DEACTIVATE' : 'ACTIVATE'}
                            </SdButton>
                            <SdButton
                              type="button"
                              variant="white"
                              size="sm"
                              className={actionBtnClass}
                              onClick={() => openEdit(h)}
                            >
                              EDIT
                            </SdButton>
                            <SdButton
                              type="button"
                              variant="crimson"
                              size="sm"
                              className={actionBtnClass}
                              onClick={() => setDeleteTarget(h)}
                            >
                              DELETE
                            </SdButton>
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </SdCard>

      {houseWithStock && (
        <p className="mt-3 font-mono text-xs text-[#4B5E56]">
          {houseWithStock.name} still holds {formatKg(houseWithStock.raw_stock, 1)}. Move the stock before making it inactive or deleting it.
        </p>
      )}

      <SdModal open={modalOpen} title={editing ? `Edit ${editing.name}` : 'Add House'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">House Name *</label>
            <SdInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required className="mt-1" />
          </div>
          <div>
            <label className="font-bold">Area</label>
            <SdInput value={form.area} onChange={(e) => setForm({ ...form, area: e.target.value })} className="mt-1" />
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
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE</SdButton>
          </div>
        </form>
      </SdModal>

      <SdModal open={Boolean(deleteTarget)} title="Delete House?" onClose={() => setDeleteTarget(null)}>
        {deleteTarget && (
          <div className="space-y-4 font-mono text-xs text-[#111916]">
            <p>
              Soft delete moves <strong>{deleteTarget.name}</strong> to Deleted houses while preserving historical stock, slip, and audit records. Houses holding stock or active Team Leaders cannot be deleted. You can restore it anytime from <strong>DELETED HOUSES</strong>.
            </p>
            <div className="flex justify-end gap-2">
              <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteTarget(null)}>CANCEL</SdButton>
              <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDelete}>DELETE HOUSE</SdButton>
            </div>
          </div>
        )}
      </SdModal>
    </AppShell>
  );
}
