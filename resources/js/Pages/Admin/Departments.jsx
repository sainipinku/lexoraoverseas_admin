import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdSelect } from '@/components/ui/SdComponents';

export default function Departments({
  departments = [],
  deletedCount = 0,
  activeDepartments = null,
  teamLeaders = [],
  houses = [],
  filters = {},
  canManage = true,
}) {
  const isDeletedView = filters.status === 'deleted';
  const [deptModal, setDeptModal] = useState(false);
  const [editingDept, setEditingDept] = useState(null);
  const [deptForm, setDeptForm] = useState({ name: '', code: '', description: '' });
  const [deleteDeptTarget, setDeleteDeptTarget] = useState(null);

  const [linkModal, setLinkModal] = useState(false);
  const [editingTl, setEditingTl] = useState(null);
  const [linkForm, setLinkForm] = useState({ department_id: '', house_ids: [] });

  const assignableDepartments = activeDepartments || departments.filter((d) => !d.is_deleted && d.is_active !== false);

  const applyFilter = (overrides) => {
    router.get('/people/departments', { ...filters, ...overrides }, { preserveState: true, replace: true });
  };

  const openDeletedList = () => {
    router.get('/people/departments', { status: 'deleted' }, { preserveState: true, replace: true });
  };

  const openAllDepartments = () => {
    router.get('/people/departments', { status: null }, { preserveState: true, replace: true });
  };

  const openDeptCreate = () => {
    setEditingDept(null);
    setDeptForm({ name: '', code: '', description: '' });
    setDeptModal(true);
  };

  const openDeptEdit = (d) => {
    setEditingDept(d);
    setDeptForm({ name: d.name, code: d.code, description: d.description || '' });
    setDeptModal(true);
  };

  const submitDept = (e) => {
    e.preventDefault();
    const opts = { onSuccess: () => setDeptModal(false) };
    if (editingDept) {
      router.put(`/people/departments/${editingDept.id}`, deptForm, opts);
    } else {
      router.post('/people/departments', deptForm, opts);
    }
  };

  const handleToggleDeptStatus = (d) => {
    router.patch(`/people/departments/${d.id}/status`, { is_active: !d.is_active }, { preserveScroll: true });
  };

  const handleConfirmDeleteDept = () => {
    if (!deleteDeptTarget) return;
    router.delete(`/people/departments/${deleteDeptTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteDeptTarget(null),
    });
  };

  const handleRestoreDept = (d) => {
    router.post(`/people/departments/${d.id}/restore`, {}, { preserveScroll: true });
  };

  const openTlLinks = (tl) => {
    setEditingTl(tl);
    setLinkForm({ department_id: tl.department_id || assignableDepartments[0]?.id || '', house_ids: tl.house_ids || [] });
    setLinkModal(true);
  };

  const toggleHouse = (id) => {
    setLinkForm((prev) => ({
      ...prev,
      house_ids: prev.house_ids.includes(id)
        ? prev.house_ids.filter((x) => x !== id)
        : [...prev.house_ids, id],
    }));
  };

  const submitTlLinks = (e) => {
    e.preventDefault();
    router.put(`/people/tl-links/${editingTl.id}`, linkForm, {
      onSuccess: () => setLinkModal(false),
    });
  };

  const actionBtnClass = 'whitespace-nowrap px-2.5 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / DEPARTMENTS">
      <Head title="Departments & TL Links" />
      <SdPageHeader
        title="Departments & TL Links"
        tag="SuperAdmin only"
        subtitle="Each Team Leader belongs to one department and sees only their own houses."
        actions={
          !canManage ? null : isDeletedView ? (
            <SdButton type="button" variant="white" size="md" onClick={openAllDepartments}>
              ALL DEPARTMENTS
            </SdButton>
          ) : deletedCount > 0 ? (
            <SdButton type="button" variant="white" size="md" onClick={openDeletedList}>
              DELETED DEPARTMENTS
            </SdButton>
          ) : null
        }
      />

      <div className="grid gap-5 lg:grid-cols-12">
        <SdCard className="lg:col-span-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-extrabold">Departments</h2>
            <SdSelect
              aria-label="Department status filter"
              wrapperClassName="w-40"
              className="h-9 pl-3.5 pr-9"
              value={filters.status || ''}
              onChange={(e) => applyFilter({ status: e.target.value || null })}
            >
              <option value="">Status</option>
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="deleted">Deleted</option>
            </SdSelect>
          </div>

          <div className="divide-y divide-[#111916]/10 font-mono text-xs">
            {departments.length === 0 ? (
              <p className="py-4 text-[#4B5E56]">No departments match the selected status.</p>
            ) : (
              departments.map((d) => {
                const badgeTone = d.is_deleted ? 'blush' : d.is_active !== false ? 'mint' : 'amber';
                const badgeLabel = d.is_deleted ? 'Deleted' : d.is_active !== false ? 'Active' : 'Inactive';

                return (
                  <div
                    key={d.id}
                    data-dept-row={d.id}
                    className="space-y-2 py-3 first:pt-0 last:pb-0"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <span className="text-sm font-bold text-[#111916]">
                        {d.name} · {d.tls_count} TLs
                      </span>
                      <SdBadge tone={badgeTone} className="whitespace-nowrap">{badgeLabel}</SdBadge>
                    </div>
                    <div className="inline-flex flex-nowrap items-center gap-1.5">
                      {!canManage ? null : d.is_deleted ? (
                        <SdButton
                          type="button"
                          variant="emerald"
                          size="sm"
                          className={actionBtnClass}
                          onClick={() => handleRestoreDept(d)}
                        >
                          RESTORE
                        </SdButton>
                      ) : (
                        <>
                          <SdButton
                            type="button"
                            variant={d.is_active !== false ? 'white' : 'emerald'}
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => handleToggleDeptStatus(d)}
                          >
                            {d.is_active !== false ? 'DEACTIVATE' : 'ACTIVATE'}
                          </SdButton>
                          <SdButton
                            type="button"
                            variant="white"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => openDeptEdit(d)}
                          >
                            EDIT
                          </SdButton>
                          <SdButton
                            type="button"
                            variant="crimson"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => setDeleteDeptTarget(d)}
                          >
                            DELETE
                          </SdButton>
                        </>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>

          {canManage && (
            <div className="pt-1">
              <SdButton variant="white" size="sm" onClick={openDeptCreate}>+ ADD DEPARTMENT</SdButton>
            </div>
          )}
        </SdCard>

        <SdCard className="lg:col-span-7 overflow-x-auto p-0">
          <table className="w-full text-left font-mono text-sm">
            <thead>
              <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
                <th className="px-5 py-3.5">Team Leader</th>
                <th className="px-4 py-3.5">Department</th>
                <th className="px-4 py-3.5">Houses</th>
                <th className="px-5 py-3.5 text-right" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#111916]/10">
              {teamLeaders.map((tl) => (
                <tr key={tl.id} className="hover:bg-[#FAF7F0]">
                  <td className="whitespace-nowrap px-5 py-3.5 font-bold">{tl.name}</td>
                  <td className="whitespace-nowrap px-4 py-3.5">{tl.department_name}</td>
                  <td className="px-4 py-3.5">{tl.houses_label}</td>
                  <td className="whitespace-nowrap px-5 py-3.5 text-right">
                    {canManage && (
                      <SdButton variant="white" size="sm" className="whitespace-nowrap" onClick={() => openTlLinks(tl)}>EDIT LINKS</SdButton>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </SdCard>
      </div>

      <p className="mt-4 font-mono text-xs text-[#4B5E56]">
        A Team Leader sees only their own houses and their own floor’s entries.
      </p>

      <SdModal open={deptModal} title={editingDept ? `Edit ${editingDept.name}` : 'Add Department'} onClose={() => setDeptModal(false)}>
        <form onSubmit={submitDept} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">Name *</label>
            <SdInput value={deptForm.name} onChange={(e) => setDeptForm({ ...deptForm, name: e.target.value })} required className="mt-1" />
          </div>
          <div>
            <label className="font-bold">Code *</label>
            <SdInput value={deptForm.code} onChange={(e) => setDeptForm({ ...deptForm, code: e.target.value })} required className="mt-1" />
          </div>
          <div>
            <label className="font-bold">Description</label>
            <SdInput value={deptForm.description} onChange={(e) => setDeptForm({ ...deptForm, description: e.target.value })} className="mt-1" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setDeptModal(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE</SdButton>
          </div>
        </form>
      </SdModal>

      <SdModal open={Boolean(deleteDeptTarget)} title="Delete Department?" onClose={() => setDeleteDeptTarget(null)}>
        {deleteDeptTarget && (
          <div className="space-y-4 font-mono text-xs text-[#111916]">
            <p>
              Soft delete moves <strong>{deleteDeptTarget.name}</strong> to Deleted departments while keeping historical batch records intact. You can restore it anytime from <strong>Status: Deleted</strong>.
            </p>
            <div className="flex justify-end gap-2">
              <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteDeptTarget(null)}>CANCEL</SdButton>
              <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDeleteDept}>DELETE DEPARTMENT</SdButton>
            </div>
          </div>
        )}
      </SdModal>

      <SdModal open={linkModal} title={editingTl ? `Links: ${editingTl.name}` : ''} onClose={() => setLinkModal(false)}>
        <form onSubmit={submitTlLinks} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">Department</label>
            <select
              value={linkForm.department_id}
              onChange={(e) => setLinkForm({ ...linkForm, department_id: e.target.value })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              {assignableDepartments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
            </select>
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
                    linkForm.house_ids.includes(h.id) ? 'bg-[#F9AF17]' : 'bg-white'
                  }`}
                >
                  {h.name}
                </button>
              ))}
            </div>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setLinkModal(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald" size="sm">SAVE LINKS</SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
