import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPagination, SdPhoneInput, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function DeliveryPersons({ deliveryPersons, deletedCount = 0, houses = [], filters = {}, canManage = true }) {
  const isDeletedView = filters.status === 'deleted';
  const [search, setSearch] = useState(filters.search || '');
  const [selectedProfile, setSelectedProfile] = useState(deliveryPersons?.data?.[0] || null);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [form, setForm] = useState({ name: '', phone: '', vehicle_number: '', house_ids: [], is_active: true });
  const errors = usePage().props?.errors || {};

  const applyFilter = (overrides) => {
    router.get('/masters/delivery-persons', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const openCreate = () => {
    setEditing(null);
    setForm({ name: '', phone: '', vehicle_number: '', house_ids: [], is_active: true });
    setModalOpen(true);
  };

  const openEdit = (p) => {
    setEditing(p);
    setForm({
      name: p.name,
      phone: p.phone || '',
      vehicle_number: p.vehicle_number || '',
      house_ids: p.house_ids || [],
      is_active: p.is_active ?? true,
    });
    setModalOpen(true);
  };

  const toggleHouse = (houseId) => {
    setForm((prev) => ({
      ...prev,
      house_ids: prev.house_ids.includes(houseId)
        ? prev.house_ids.filter((id) => id !== houseId)
        : [...prev.house_ids, houseId],
    }));
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const opts = { onSuccess: () => setModalOpen(false) };
    if (editing) {
      router.put(`/masters/delivery-persons/${editing.id}`, form, opts);
    } else {
      router.post('/masters/delivery-persons', form, opts);
    }
  };

  const handleToggleStatus = (p) => {
    router.patch(`/masters/delivery-persons/${p.id}/status`, { is_active: !p.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/masters/delivery-persons/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (p) => {
    router.post(`/masters/delivery-persons/${p.id}/restore`, {}, { preserveScroll: true });
  };

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="MASTERS / DELIVERY PERSONS">
      <Head title="Delivery Persons" />
      <SdPageHeader
        title="Delivery Persons"
        tag="Masters"
        subtitle="People who carry material between places."
        actions={
          canManage ? (
            <div className="flex flex-wrap items-center gap-2.5">
              {isDeletedView ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: null })}>
                  ALL DELIVERY PERSONS
                </SdButton>
              ) : deletedCount > 0 ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: 'deleted' })}>
                  DELETED ({deletedCount})
                </SdButton>
              ) : null}
              <SdButton variant="saffron" size="md" onClick={openCreate}>+ ADD DELIVERY PERSON</SdButton>
            </div>
          ) : null
        }
      />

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
              <th className="px-4 py-3.5">Phone</th>
              <th className="px-4 py-3.5">Vehicle</th>
              <th className="px-4 py-3.5">Houses</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(deliveryPersons?.data || []).map((p) => (
              <tr key={p.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{p.name}</td>
                <td className="px-4 py-3.5">{p.phone}</td>
                <td className="px-4 py-3.5">{p.vehicle_number}</td>
                <td className="px-4 py-3.5">{p.houses_label || 'None'}</td>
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
                  <div className="inline-flex flex-nowrap items-center justify-end gap-2">
                    <SdButton variant="white" size="sm" className={actionBtnClass} onClick={() => setSelectedProfile(p)}>
                      VIEW PROFILE
                    </SdButton>
                    {canManage && (
                      p.is_deleted ? (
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
                      )
                    )}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      {selectedProfile && (
        <SdCard className="mt-5">
          <h3 className="text-lg font-extrabold">Profile: {selectedProfile.name}</h3>
          <div className="mt-2 space-y-1 font-mono text-xs text-[#4B5E56]">
            {selectedProfile.recent_deliveries?.length ? (
              selectedProfile.recent_deliveries.map((d) => (
                <div key={d.id}>
                  Recent deliveries: {d.date_label} · {d.memo_number} · {d.route_label} · {d.weight} kg
                </div>
              ))
            ) : (
              <div>No recent deliveries recorded yet.</div>
            )}
          </div>
        </SdCard>
      )}

      <SdPagination paginator={deliveryPersons} />

      <SdModal
        open={modalOpen}
        title={editing ? `Edit ${editing.name}` : 'Add Delivery Person'}
        onClose={() => setModalOpen(false)}
      >
        <form onSubmit={handleSubmit} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">Name *</label>
            <SdInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required className="mt-1" />
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div>
              <label htmlFor="delivery-phone" className="font-bold">Phone</label>
              <SdPhoneInput
                id="delivery-phone"
                value={form.phone}
                onChangeValue={(phone) => setForm({ ...form, phone })}
                className="mt-1"
              />
              {errors.phone && <p className="mt-1 text-[#D92D4B]">{errors.phone}</p>}
            </div>
            <div>
              <label className="font-bold">Vehicle</label>
              <SdInput value={form.vehicle_number} onChange={(e) => setForm({ ...form, vehicle_number: e.target.value })} className="mt-1" />
            </div>
          </div>
          <div>
            <label className="font-bold">Assigned Houses</label>
            <div className="mt-1.5 flex flex-wrap gap-2">
              {houses.map((h) => (
                <button
                  key={h.id}
                  type="button"
                  onClick={() => toggleHouse(h.id)}
                  className={`rounded-full border-[1.5px] border-[#111916] px-3 py-1 font-bold ${
                    form.house_ids.includes(h.id) ? 'bg-[#F9AF17]' : 'bg-white'
                  }`}
                >
                  {h.name}
                </button>
              ))}
            </div>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE</SdButton>
          </div>
        </form>
      </SdModal>

      <SdModal open={Boolean(deleteTarget)} onClose={() => setDeleteTarget(null)} title="Delete Delivery Person">
        <p className="font-mono text-xs text-[#111916]">
          Move <strong>{deleteTarget?.name}</strong> to deleted delivery persons? Past receipts and transfer memos stay linked.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteTarget(null)}>CANCEL</SdButton>
          <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDelete}>CONFIRM DELETE</SdButton>
        </div>
      </SdModal>
    </AppShell>
  );
}
