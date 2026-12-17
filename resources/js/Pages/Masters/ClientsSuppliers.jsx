import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPagination, SdPhoneInput, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function ClientsSuppliers({ parties, counts = {}, deletedCount = 0, filters = {}, canManage = true }) {
  const isDeletedView = filters.status === 'deleted';
  const [search, setSearch] = useState(filters.search || '');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [form, setForm] = useState({ name: '', contact_person: '', phone: '', city: '', address: '', is_active: true });
  const errors = usePage().props?.errors || {};

  const tab = filters.tab || 'client';

  const applyFilter = (overrides) => {
    router.get('/masters/parties', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const openCreate = () => {
    setEditing(null);
    setForm({ name: '', contact_person: '', phone: '', city: '', address: '', is_active: true });
    setModalOpen(true);
  };

  const openEdit = (party) => {
    setEditing(party);
    setForm({
      name: party.name || '',
      contact_person: party.contact_person || '',
      phone: party.phone || '',
      city: party.city || '',
      address: party.address || '',
      is_active: party.is_active ?? true,
    });
    setModalOpen(true);
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const opts = { onSuccess: () => setModalOpen(false) };
    if (editing) {
      router.put(`/masters/parties/${editing.id}`, form, opts);
    } else {
      router.post('/masters/parties', { ...form, type: tab }, opts);
    }
  };

  const handleToggleStatus = (p) => {
    router.patch(`/masters/parties/${p.id}/status`, { is_active: !p.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/masters/parties/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (p) => {
    router.post(`/masters/parties/${p.id}/restore`, {}, { preserveScroll: true });
  };

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="MASTERS / CLIENTS & SUPPLIERS">
      <Head title="Clients & Suppliers" />
      <SdPageHeader
        title="Clients & Suppliers"
        tag="Masters"
        subtitle="People and firms you buy from or sell to."
        actions={
          canManage ? (
            <div className="flex flex-wrap items-center gap-2.5">
              {isDeletedView ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: null })}>
                  {tab === 'client' ? 'ALL CLIENTS' : 'ALL SUPPLIERS'}
                </SdButton>
              ) : deletedCount > 0 ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: 'deleted' })}>
                  DELETED ({deletedCount})
                </SdButton>
              ) : null}
              <SdButton variant="saffron" size="md" onClick={openCreate}>
                {tab === 'client' ? '+ ADD CLIENT' : '+ ADD SUPPLIER'}
              </SdButton>
            </div>
          ) : null
        }
      />

      <div className="mb-4 flex flex-wrap gap-2">
        <button
          type="button"
          onClick={() => applyFilter({ tab: 'client' })}
          className={cn(
            'rounded-full border-2 border-[#111916] px-4 py-1.5 text-xs font-bold',
            tab === 'client' ? 'bg-[#111916] text-white' : 'bg-white text-[#111916]'
          )}
        >
          Clients ({counts.client ?? 0})
        </button>
        <button
          type="button"
          onClick={() => applyFilter({ tab: 'supplier' })}
          className={cn(
            'rounded-full border-2 border-[#111916] px-4 py-1.5 text-xs font-bold',
            tab === 'supplier' ? 'bg-[#111916] text-white' : 'bg-white text-[#111916]'
          )}
        >
          Suppliers ({counts.supplier ?? 0})
        </button>
      </div>

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search name or phone"
          />
        </form>
        <SdSelect wrapperClassName="w-full" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value || null })}>
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="deleted">Deleted</option>
        </SdSelect>
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Name</th>
              <th className="px-4 py-3.5">Contact</th>
              <th className="px-4 py-3.5">Phone</th>
              <th className="px-4 py-3.5">City</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(parties?.data || []).map((p) => (
              <tr key={p.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{p.name}</td>
                <td className="px-4 py-3.5">{p.contact_person}</td>
                <td className="px-4 py-3.5">{p.phone}</td>
                <td className="px-4 py-3.5">{p.city}</td>
                <td className="px-4 py-3.5">
                  {p.is_deleted ? (
                    <SdBadge tone="blush">Deleted</SdBadge>
                  ) : p.is_active ? (
                    <SdBadge tone="mint">Active</SdBadge>
                  ) : (
                    <SdBadge tone="amber">Inactive</SdBadge>
                  )}
                </td>
                <td className="px-5 py-3.5 text-right">
                  {canManage && (
                    <div className="inline-flex flex-nowrap items-center justify-end gap-2">
                      {p.is_deleted ? (
                        <SdButton variant="emerald" size="sm" className={actionBtnClass} onClick={() => handleRestore(p)}>
                          RESTORE
                        </SdButton>
                      ) : (
                        <>
                          <SdButton variant="white" size="sm" className={actionBtnClass} onClick={() => openEdit(p)}>
                            EDIT
                          </SdButton>
                          <SdButton
                            variant={p.is_active ? 'white' : 'emerald'}
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => handleToggleStatus(p)}
                          >
                            {p.is_active ? 'DEACTIVATE' : 'ACTIVATE'}
                          </SdButton>
                          <SdButton variant="crimson" size="sm" className={actionBtnClass} onClick={() => setDeleteTarget(p)}>
                            DELETE
                          </SdButton>
                        </>
                      )}
                    </div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={parties} />

      <SdModal
        open={modalOpen}
        title={editing ? `Edit ${editing.name}` : `Add ${tab === 'client' ? 'Client' : 'Supplier'}`}
        onClose={() => setModalOpen(false)}
      >
        <form onSubmit={handleSubmit} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">Name *</label>
            <SdInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required className="mt-1" />
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label className="font-bold">Contact Person</label>
              <SdInput value={form.contact_person} onChange={(e) => setForm({ ...form, contact_person: e.target.value })} className="mt-1" />
            </div>
            <div>
              <label htmlFor="party-phone" className="font-bold">Phone</label>
              <SdPhoneInput
                id="party-phone"
                value={form.phone}
                onChangeValue={(phone) => setForm({ ...form, phone })}
                className="mt-1"
              />
              {errors.phone && <p className="mt-1 text-[#D92D4B]">{errors.phone}</p>}
            </div>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label className="font-bold">City</label>
              <SdInput value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} className="mt-1" />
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
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE</SdButton>
          </div>
        </form>
      </SdModal>

      <SdModal
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        title={`Delete ${tab === 'client' ? 'Client' : 'Supplier'}`}
      >
        <p className="font-mono text-xs text-[#111916]">
          Move <strong>{deleteTarget?.name}</strong> to deleted list? Historical receipts and transfers are preserved.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteTarget(null)}>CANCEL</SdButton>
          <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDelete}>CONFIRM DELETE</SdButton>
        </div>
      </SdModal>
    </AppShell>
  );
}
