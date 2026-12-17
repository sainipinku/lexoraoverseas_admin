import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdBadge,
  SdButton,
  SdCard,
  SdInput,
  SdModal,
  SdPageHeader,
  SdSearchInput,
  SdSelect,
} from '@/components/ui/SdComponents';

export default function Machines({
  machines = [],
  deletedCount = 0,
  houses = [],
  departments = [],
  filters = {},
  canManage = true,
}) {
  const isDeletedView = filters.status === 'deleted';
  const [search, setSearch] = useState(filters.search || '');
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [form, setForm] = useState({
    name: '',
    code: '',
    house_id: houses[0]?.id ? String(houses[0].id) : '',
    department_id: '',
    is_active: true,
  });

  const applyFilter = (overrides) => {
    router.get('/masters/machines', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const openCreate = () => {
    setEditing(null);
    setForm({
      name: '',
      code: '',
      house_id: houses[0]?.id ? String(houses[0].id) : '',
      department_id: '',
      is_active: true,
    });
    setModalOpen(true);
  };

  const openEdit = (m) => {
    setEditing(m);
    setForm({
      name: m.name,
      code: m.code,
      house_id: String(m.house_id || ''),
      department_id: m.department_id ? String(m.department_id) : '',
      is_active: m.is_active,
    });
    setModalOpen(true);
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const payload = {
      ...form,
      house_id: Number(form.house_id),
      department_id: form.department_id ? Number(form.department_id) : null,
    };
    const opts = { onSuccess: () => setModalOpen(false) };
    if (editing) {
      router.put(`/masters/machines/${editing.id}`, payload, opts);
    } else {
      router.post('/masters/machines', payload, opts);
    }
  };

  const handleToggleStatus = (m) => {
    router.patch(`/masters/machines/${m.id}/status`, { is_active: !m.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/masters/machines/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (m) => {
    router.post(`/masters/machines/${m.id}/restore`, {}, { preserveScroll: true });
  };

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="MASTERS / MACHINES">
      <Head title="Machines" />
      <SdPageHeader
        title="Machines"
        subtitle="Cutting and processing machines assigned to houses and floors."
        actions={
          canManage ? (
            <div className="flex flex-wrap items-center gap-2.5">
              {isDeletedView ? (
                <SdButton type="button" variant="white" size="md" onClick={() => router.get('/masters/machines', { status: null })}>
                  ALL MACHINES
                </SdButton>
              ) : deletedCount > 0 ? (
                <SdButton type="button" variant="white" size="md" onClick={() => router.get('/masters/machines', { status: 'deleted' })}>
                  DELETED MACHINES ({deletedCount})
                </SdButton>
              ) : null}
              <SdButton variant="saffron" size="md" onClick={openCreate}>+ ADD MACHINE</SdButton>
            </div>
          ) : null
        }
      />

      <form
        onSubmit={(e) => {
          e.preventDefault();
          applyFilter({ search });
        }}
        className="mb-5 grid gap-3 sm:grid-cols-3"
      >
        <SdSearchInput
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search machine name or code"
        />
        <SdSelect
          value={filters.house_id || ''}
          onChange={(e) => applyFilter({ house_id: e.target.value || null })}
          wrapperClassName="w-full"
        >
          <option value="">All Houses</option>
          {houses.map((h) => (
            <option key={h.id} value={h.id}>{h.name}</option>
          ))}
        </SdSelect>
        <SdSelect
          value={filters.status || ''}
          onChange={(e) => applyFilter({ status: e.target.value || null })}
          wrapperClassName="w-full"
        >
          <option value="">All Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="deleted">Deleted</option>
        </SdSelect>
      </form>

      <SdCard className="overflow-hidden p-0">
        <table className="w-full text-left text-sm">
          <thead className="border-b-2 border-[#111916] bg-[#F7F4EE] font-mono text-[11px] uppercase tracking-wider text-[#5E6E66]">
            <tr>
              <th className="px-4 py-3">Machine</th>
              <th className="px-4 py-3">Code</th>
              <th className="px-4 py-3">House</th>
              <th className="px-4 py-3">Department</th>
              <th className="px-4 py-3 text-right">Pending Tasks</th>
              <th className="px-4 py-3">Status</th>
              <th className="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#E8E2D7]">
            {machines.map((m) => (
              <tr key={m.id} className="hover:bg-[#FFFDF8]">
                <td className="px-4 py-3 font-bold text-[#111916]">{m.name}</td>
                <td className="px-4 py-3 font-mono text-xs text-[#5E6E66]">{m.code}</td>
                <td className="px-4 py-3 text-[#111916]">{m.house_name}</td>
                <td className="px-4 py-3 text-[#5E6E66]">{m.department_name}</td>
                <td className="px-4 py-3 text-right font-mono font-bold text-[#111916]">{m.pending_tasks_count ?? 0}</td>
                <td className="px-4 py-3">
                  {m.is_deleted ? (
                    <SdBadge tone="blush">Deleted</SdBadge>
                  ) : m.is_active ? (
                    <SdBadge tone="mint">Active</SdBadge>
                  ) : (
                    <SdBadge tone="amber">Inactive</SdBadge>
                  )}
                </td>
                <td className="px-4 py-3 text-right">
                  {canManage && (
                    <div className="inline-flex flex-wrap justify-end gap-2">
                      {m.is_deleted ? (
                        <SdButton size="sm" variant="emerald" className={actionBtnClass} onClick={() => handleRestore(m)}>
                          RESTORE
                        </SdButton>
                      ) : (
                        <>
                          <SdButton size="sm" variant="white" className={actionBtnClass} onClick={() => openEdit(m)}>
                            EDIT
                          </SdButton>
                          <SdButton
                            size="sm"
                            variant={m.is_active ? 'white' : 'emerald'}
                            className={actionBtnClass}
                            onClick={() => handleToggleStatus(m)}
                          >
                            {m.is_active ? 'DEACTIVATE' : 'ACTIVATE'}
                          </SdButton>
                          <SdButton size="sm" variant="crimson" className={actionBtnClass} onClick={() => setDeleteTarget(m)}>
                            DELETE
                          </SdButton>
                        </>
                      )}
                    </div>
                  )}
                </td>
              </tr>
            ))}
            {machines.length === 0 && (
              <tr>
                <td colSpan="7" className="px-4 py-8 text-center font-mono text-xs text-[#5E6E66]">
                  No machines match your filter.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </SdCard>

      <SdModal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? `Edit ${editing.name}` : 'Add Machine'}>
        <form onSubmit={handleSubmit} className="space-y-4 font-mono text-xs">
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="machine-name" className="font-bold">Machine Name *</label>
              <SdInput id="machine-name" className="mt-1" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
            </div>
            <div>
              <label htmlFor="machine-code" className="font-bold">Machine Code *</label>
              <SdInput id="machine-code" className="mt-1" value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} placeholder="MC-01" required />
            </div>
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="machine-house" className="font-bold">House *</label>
              <SdSelect id="machine-house" wrapperClassName="mt-1 w-full" value={form.house_id} onChange={(e) => setForm({ ...form, house_id: e.target.value })} required>
                {houses.map((h) => (
                  <option key={h.id} value={h.id}>{h.name}</option>
                ))}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="machine-dept" className="font-bold">Department (Optional)</label>
              <SdSelect id="machine-dept" wrapperClassName="mt-1 w-full" value={form.department_id} onChange={(e) => setForm({ ...form, department_id: e.target.value })}>
                <option value="">All Departments</option>
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}</option>
                ))}
              </SdSelect>
            </div>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" onClick={() => setModalOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="saffron">{editing ? 'SAVE MACHINE' : 'CREATE MACHINE'}</SdButton>
          </div>
        </form>
      </SdModal>

      <SdModal open={Boolean(deleteTarget)} onClose={() => setDeleteTarget(null)} title="Delete Machine">
        <p className="text-sm text-[#111916]">
          Move machine <strong>{deleteTarget?.name}</strong> ({deleteTarget?.code}) to deleted machines? Historical cutting tasks are preserved.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <SdButton type="button" variant="white" onClick={() => setDeleteTarget(null)}>CANCEL</SdButton>
          <SdButton type="button" variant="crimson" onClick={handleConfirmDelete}>CONFIRM DELETE</SdButton>
        </div>
      </SdModal>
    </AppShell>
  );
}
