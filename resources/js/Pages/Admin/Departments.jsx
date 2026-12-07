import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdInput, SdModal, SdPageHeader } from '@/components/ui/SdComponents';

export default function Departments({ departments = [], teamLeaders = [], houses = [] }) {
  const [deptModal, setDeptModal] = useState(false);
  const [editingDept, setEditingDept] = useState(null);
  const [deptForm, setDeptForm] = useState({ name: '', code: '', description: '' });

  const [linkModal, setLinkModal] = useState(false);
  const [editingTl, setEditingTl] = useState(null);
  const [linkForm, setLinkForm] = useState({ department_id: '', house_ids: [] });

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

  const openTlLinks = (tl) => {
    setEditingTl(tl);
    setLinkForm({ department_id: tl.department_id || departments[0]?.id || '', house_ids: tl.house_ids || [] });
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

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / DEPARTMENTS">
      <Head title="Departments & TL Links" />
      <SdPageHeader
        title="Departments & TL Links"
        tag="SuperAdmin only"
        subtitle="Each Team Leader belongs to one department and sees only their own houses."
      />

      <div className="grid gap-5 lg:grid-cols-12">
        <SdCard className="lg:col-span-4 space-y-3">
          <h2 className="text-lg font-extrabold">Departments</h2>
          <div className="space-y-2.5 font-mono text-sm">
            {departments.map((d) => (
              <div key={d.id} className="flex items-center justify-between gap-2">
                <span>{d.name} · {d.tls_count} TLs</span>
                <SdButton variant="white" size="sm" onClick={() => openDeptEdit(d)}>EDIT</SdButton>
              </div>
            ))}
          </div>
          <div className="pt-2">
            <SdButton variant="white" size="sm" onClick={openDeptCreate}>+ ADD DEPARTMENT</SdButton>
          </div>
        </SdCard>

        <SdCard className="lg:col-span-8 overflow-x-auto p-0">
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
                  <td className="px-5 py-3.5 font-bold">{tl.name}</td>
                  <td className="px-4 py-3.5">{tl.department_name}</td>
                  <td className="px-4 py-3.5">{tl.houses_label}</td>
                  <td className="px-5 py-3.5 text-right">
                    <SdButton variant="white" size="sm" onClick={() => openTlLinks(tl)}>EDIT LINKS</SdButton>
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

      <SdModal open={linkModal} title={editingTl ? `Links: ${editingTl.name}` : ''} onClose={() => setLinkModal(false)}>
        <form onSubmit={submitTlLinks} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">Department</label>
            <select
              value={linkForm.department_id}
              onChange={(e) => setLinkForm({ ...linkForm, department_id: e.target.value })}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
            >
              {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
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
