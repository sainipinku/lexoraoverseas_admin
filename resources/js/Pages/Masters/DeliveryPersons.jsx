import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPagination, SdPhoneInput, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function DeliveryPersons({ deliveryPersons, houses = [], filters = {} }) {
  const [search, setSearch] = useState(filters.search || '');
  const [selectedProfile, setSelectedProfile] = useState(deliveryPersons?.data?.[0] || null);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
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

  return (
    <AppShell breadcrumb="MASTERS / DELIVERY PERSONS">
      <Head title="Delivery Persons" />
      <SdPageHeader
        title="Delivery Persons"
        tag="Masters"
        subtitle="People who carry material between places."
        actions={
          <SdButton variant="saffron" size="md" onClick={openCreate}>+ ADD DELIVERY PERSON</SdButton>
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
                  <SdBadge tone={p.is_active ? 'mint' : 'blush'}>{p.is_active ? 'Active' : 'Inactive'}</SdBadge>
                </td>
                <td className="px-5 py-3.5 text-right space-x-2">
                  <SdButton variant="white" size="sm" onClick={() => setSelectedProfile(p)}>VIEW PROFILE</SdButton>
                  <SdButton variant="white" size="sm" onClick={() => openEdit(p)}>EDIT</SdButton>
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
    </AppShell>
  );
}
