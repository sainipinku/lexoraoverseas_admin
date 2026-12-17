import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdBadge,
  SdButton,
  SdCard,
  SdInput,
  SdModal,
  SdPageHeader,
  SdPagination,
  SdSearchInput,
  SdSelect,
} from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function CuttingTasks({
  tasks,
  counts = { pending: 0, completed: 0, all: 0 },
  filters = {},
  formOptions = {},
  canManage = false,
  canTransferHouseWork = false,
}) {
  const errors = usePage().props?.errors || {};
  const houses = formOptions.houses || [];
  const departments = formOptions.departments || [];
  const machines = formOptions.machines || [];
  const operators = formOptions.operators || [];
  const products = formOptions.products || [];

  const [search, setSearch] = useState(filters.search || '');
  const [assignOpen, setAssignOpen] = useState(false);
  const [completeTarget, setCompleteTarget] = useState(null);

  const [assignForm, setAssignForm] = useState({
    house_id: houses[0]?.id ? String(houses[0].id) : '',
    department_id: '',
    location_name: 'Bottom Cutting Floor',
    machine_id: '',
    assigned_to: '',
    input_product_id: '',
    input_variant_id: '',
    input_colour_id: '',
    output_product_id: '',
    output_variant_id: '',
    output_colour_id: '',
    issued_qty: '0',
    issued_weight: '',
    notes: '',
  });

  const [completeForm, setCompleteForm] = useState({
    consumed_qty: '0',
    consumed_weight: '',
    output_qty: '0',
    output_weight: '',
    auto_transfer_to_house_work: true,
    notes: '',
  });

  const applyFilter = (overrides) => {
    router.get('/stock/cutting', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const filteredMachines = useMemo(() => {
    if (!assignForm.house_id) return machines;
    return machines.filter((m) => String(m.house_id) === String(assignForm.house_id));
  }, [machines, assignForm.house_id]);

  const inputVariants = useMemo(
    () => products.find((p) => String(p.id) === String(assignForm.input_product_id))?.variants || [],
    [products, assignForm.input_product_id]
  );
  const inputColours = useMemo(
    () => inputVariants.find((v) => String(v.id) === String(assignForm.input_variant_id))?.colours || [],
    [inputVariants, assignForm.input_variant_id]
  );

  const outputVariants = useMemo(
    () => products.find((p) => String(p.id) === String(assignForm.output_product_id))?.variants || [],
    [products, assignForm.output_product_id]
  );
  const outputColours = useMemo(
    () => outputVariants.find((v) => String(v.id) === String(assignForm.output_variant_id))?.colours || [],
    [outputVariants, assignForm.output_variant_id]
  );

  const openAssign = () => {
    const defaultHouse = houses[0]?.id ? String(houses[0].id) : '';
    const defaultMachine = machines.find((m) => String(m.house_id) === defaultHouse)?.id || machines[0]?.id || '';
    const firstProd = products[0];
    const firstVar = firstProd?.variants?.[0];
    const firstCol = firstVar?.colours?.[0];
    const cutProd = products.find((p) => p.product_stage !== 'raw_material') || firstProd;
    const cutVar = cutProd?.variants?.[0];
    const cutCol = cutVar?.colours?.[0];

    setAssignForm({
      house_id: defaultHouse,
      department_id: '',
      location_name: 'Bottom Cutting Floor',
      machine_id: String(defaultMachine || ''),
      assigned_to: '',
      input_product_id: String(firstProd?.id || ''),
      input_variant_id: String(firstVar?.id || ''),
      input_colour_id: String(firstCol?.id || ''),
      output_product_id: String(cutProd?.id || ''),
      output_variant_id: String(cutVar?.id || ''),
      output_colour_id: String(cutCol?.id || ''),
      issued_qty: '0',
      issued_weight: '',
      notes: '',
    });
    setAssignOpen(true);
  };

  const openComplete = (task) => {
    setCompleteTarget(task);
    setCompleteForm({
      consumed_qty: String(task.issued_qty ?? 0),
      consumed_weight: String(task.issued_weight ?? ''),
      output_qty: String(task.issued_qty ?? 0),
      output_weight: String(task.issued_weight ?? ''),
      auto_transfer_to_house_work: Boolean(canTransferHouseWork),
      notes: task.notes || '',
    });
  };

  const handleAssignSubmit = (e) => {
    e.preventDefault();
    router.post('/stock/cutting', {
      ...assignForm,
      house_id: Number(assignForm.house_id),
      department_id: assignForm.department_id ? Number(assignForm.department_id) : null,
      machine_id: Number(assignForm.machine_id),
      assigned_to: assignForm.assigned_to ? Number(assignForm.assigned_to) : null,
      input_product_id: Number(assignForm.input_product_id),
      input_variant_id: Number(assignForm.input_variant_id),
      input_colour_id: Number(assignForm.input_colour_id),
      output_product_id: Number(assignForm.output_product_id),
      output_variant_id: Number(assignForm.output_variant_id),
      output_colour_id: Number(assignForm.output_colour_id),
      issued_qty: Number(assignForm.issued_qty || 0),
      issued_weight: Number(assignForm.issued_weight),
    }, {
      onSuccess: () => setAssignOpen(false),
    });
  };

  const handleCompleteSubmit = (e) => {
    e.preventDefault();
    if (!completeTarget) return;
    router.post(`/stock/cutting/${completeTarget.id}/complete`, {
      consumed_qty: Number(completeForm.consumed_qty || 0),
      consumed_weight: Number(completeForm.consumed_weight),
      output_qty: Number(completeForm.output_qty || 0),
      output_weight: Number(completeForm.output_weight || 0),
      auto_transfer_to_house_work: Boolean(completeForm.auto_transfer_to_house_work),
      notes: completeForm.notes,
    }, {
      onSuccess: () => setCompleteTarget(null),
    });
  };

  const handleTransferToHouseWork = (task) => {
    router.post(`/stock/cutting/${task.id}/transfer-house-work`, {}, { preserveScroll: true });
  };

  const liveBalance = completeTarget
    ? Math.max(0, Number(completeTarget.issued_weight || 0) - Number(completeForm.consumed_weight || 0))
    : 0;
  const liveWastage = completeTarget
    ? Math.max(0, Number(completeForm.consumed_weight || 0) - Number(completeForm.output_weight || 0))
    : 0;

  return (
    <AppShell breadcrumb="STOCK / CUTTING TASKS">
      <Head title="Cutting Tasks" />
      <SdPageHeader
        title="Cutting Tasks"
        tag="Bottom floor"
        subtitle="Machine-wise issued, consumed, output, balance, wastage and transfer to house-work stock."
        actions={
          canManage ? (
            <SdButton variant="saffron" size="md" onClick={openAssign}>
              + ASSIGN CUTTING TASK
            </SdButton>
          ) : null
        }
      />

      {/* Tabs */}
      <div className="mb-4 flex flex-wrap gap-2">
        {[
          { key: 'pending', label: `Pending (${counts.pending ?? 0})` },
          { key: 'completed', label: `Completed (${counts.completed ?? 0})` },
          { key: 'all', label: `All (${counts.all ?? 0})` },
        ].map((t) => {
          const active = (filters.tab || 'pending') === t.key;
          return (
            <button
              key={t.key}
              type="button"
              onClick={() => applyFilter({ tab: t.key })}
              className={`rounded-full border-2 border-[#111916] px-4 py-1.5 font-mono text-xs font-extrabold transition ${
                active ? 'bg-[#111916] text-white' : 'bg-white text-[#111916] hover:bg-[#FAF7F0]'
              }`}
            >
              {t.label}
            </button>
          );
        })}
      </div>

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
          placeholder="Search task number (CUT-0001)"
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
          value={filters.machine_id || ''}
          onChange={(e) => applyFilter({ machine_id: e.target.value || null })}
          wrapperClassName="w-full"
        >
          <option value="">All Machines</option>
          {machines.map((m) => (
            <option key={m.id} value={m.id}>{m.name}</option>
          ))}
        </SdSelect>
      </form>

      <div className="space-y-4">
        {(tasks?.data || []).map((task) => (
          <SdCard key={task.id} className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <h2 className="text-lg font-extrabold text-[#111916]">{task.task_number}</h2>
                  <SdBadge tone={task.status === 'completed' ? 'mint' : 'amber'}>
                    {task.status_label}
                  </SdBadge>
                  {task.transferred_to_house_work && (
                    <SdBadge tone="saffron">In House-Work Stock</SdBadge>
                  )}
                </div>
                <p className="mt-1 font-mono text-xs text-[#4B5E56]">
                  {task.house_name} · {task.department_name} · Machine: <strong>{task.machine_name} ({task.machine_code})</strong> · Operator: {task.assignee_name}
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                {canManage && task.status !== 'completed' && (
                  <SdButton variant="saffron" size="sm" onClick={() => openComplete(task)}>
                    COMPLETE / RECORD OUTPUT
                  </SdButton>
                )}
                {canTransferHouseWork && task.status === 'completed' && !task.transferred_to_house_work && Number(task.output_weight) > 0 && (
                  <SdButton variant="emerald" size="sm" onClick={() => handleTransferToHouseWork(task)}>
                    TRANSFER TO HOUSE-WORK STOCK
                  </SdButton>
                )}
              </div>
            </div>

            <div className="grid gap-3 rounded-xl border border-[#111916]/15 bg-[#FAF7F0] p-3 font-mono text-xs sm:grid-cols-2 lg:grid-cols-6">
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Input Raw Material</span>
                <strong className="text-[#111916]">{task.input_label}</strong>
              </div>
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Output Material</span>
                <strong className="text-[#111916]">{task.output_label}</strong>
              </div>
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Issued</span>
                <strong>{formatKg(task.issued_weight)}</strong> ({task.issued_qty} qty)
              </div>
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Consumed</span>
                <strong>{formatKg(task.consumed_weight)}</strong> ({task.consumed_qty} qty)
              </div>
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Cut Output</span>
                <strong className="text-[#168351]">{formatKg(task.output_weight)}</strong> ({task.output_qty} qty)
              </div>
              <div>
                <span className="block text-[10px] uppercase text-[#5E6E66]">Balance / Wastage</span>
                <strong>{formatKg(task.balance_weight)}</strong> / <span className="text-[#D92D4B]">{formatKg(task.wastage_weight)} ({task.wastage_percent}%)</span>
              </div>
            </div>
          </SdCard>
        ))}

        {(tasks?.data || []).length === 0 && (
          <SdCard className="py-10 text-center font-mono text-sm text-[#5E6E66]">
            No cutting tasks in this view.
          </SdCard>
        )}
      </div>

      <SdPagination paginator={tasks} />

      {/* Assign Cutting Task Modal */}
      <SdModal open={assignOpen} onClose={() => setAssignOpen(false)} title="Assign Machine Cutting Task" maxWidth="max-w-3xl">
        <form onSubmit={handleAssignSubmit} className="space-y-4 font-mono text-xs">
          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="assign-house" className="font-bold">House *</label>
              <SdSelect
                id="assign-house"
                wrapperClassName="mt-1 w-full"
                value={assignForm.house_id}
                onChange={(e) => {
                  const hid = e.target.value;
                  const firstM = machines.find((m) => String(m.house_id) === hid)?.id || '';
                  setAssignForm({ ...assignForm, house_id: hid, machine_id: String(firstM) });
                }}
                required
              >
                {houses.map((h) => (
                  <option key={h.id} value={h.id}>{h.name}</option>
                ))}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="assign-machine" className="font-bold">Machine *</label>
              <SdSelect
                id="assign-machine"
                wrapperClassName="mt-1 w-full"
                value={assignForm.machine_id}
                onChange={(e) => setAssignForm({ ...assignForm, machine_id: e.target.value })}
                required
              >
                <option value="">Select Machine</option>
                {filteredMachines.map((m) => (
                  <option key={m.id} value={m.id}>{m.name} ({m.code})</option>
                ))}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="assign-operator" className="font-bold">Operator / TL</label>
              <SdSelect
                id="assign-operator"
                wrapperClassName="mt-1 w-full"
                value={assignForm.assigned_to}
                onChange={(e) => setAssignForm({ ...assignForm, assigned_to: e.target.value })}
              >
                <option value="">Unassigned</option>
                {operators.map((op) => (
                  <option key={op.id} value={op.id}>{op.name}</option>
                ))}
              </SdSelect>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="assign-department" className="font-bold">Department</label>
              <SdSelect
                id="assign-department"
                wrapperClassName="mt-1 w-full"
                value={assignForm.department_id}
                onChange={(e) => setAssignForm({ ...assignForm, department_id: e.target.value })}
              >
                <option value="">Default Machine Department</option>
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}</option>
                ))}
              </SdSelect>
            </div>
            <div>
              <label htmlFor="assign-location" className="font-bold">Work Location</label>
              <SdInput
                id="assign-location"
                className="mt-1"
                value={assignForm.location_name}
                onChange={(e) => setAssignForm({ ...assignForm, location_name: e.target.value })}
                placeholder="Bottom Cutting Floor"
              />
            </div>
          </div>

          <div className="rounded-xl border border-[#111916]/20 bg-[#FAF7F0] p-3">
            <p className="mb-2 text-[11px] font-bold uppercase text-[#143A2E]">Input Raw Material</p>
            <div className="grid gap-3 sm:grid-cols-3">
              <SdSelect
                value={assignForm.input_product_id}
                onChange={(e) => {
                  const prod = products.find((p) => String(p.id) === e.target.value);
                  const firstVar = prod?.variants?.[0];
                  const firstCol = firstVar?.colours?.[0];
                  setAssignForm({
                    ...assignForm,
                    input_product_id: e.target.value,
                    input_variant_id: String(firstVar?.id || ''),
                    input_colour_id: String(firstCol?.id || ''),
                  });
                }}
                required
              >
                {products.map((p) => (
                  <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                ))}
              </SdSelect>
              <SdSelect
                value={assignForm.input_variant_id}
                onChange={(e) => {
                  const v = inputVariants.find((iv) => String(iv.id) === e.target.value);
                  setAssignForm({
                    ...assignForm,
                    input_variant_id: e.target.value,
                    input_colour_id: String(v?.colours?.[0]?.id || ''),
                  });
                }}
                required
              >
                {inputVariants.map((v) => (
                  <option key={v.id} value={v.id}>{v.name}</option>
                ))}
              </SdSelect>
              <SdSelect
                value={assignForm.input_colour_id}
                onChange={(e) => setAssignForm({ ...assignForm, input_colour_id: e.target.value })}
                required
              >
                {inputColours.map((c) => (
                  <option key={c.id} value={c.id}>{c.name}</option>
                ))}
              </SdSelect>
            </div>
          </div>

          <div className="rounded-xl border border-[#111916]/20 bg-[#FFF8E6] p-3">
            <p className="mb-2 text-[11px] font-bold uppercase text-[#143A2E]">Target Output Material</p>
            <div className="grid gap-3 sm:grid-cols-3">
              <SdSelect
                value={assignForm.output_product_id}
                onChange={(e) => {
                  const prod = products.find((p) => String(p.id) === e.target.value);
                  const firstVar = prod?.variants?.[0];
                  const firstCol = firstVar?.colours?.[0];
                  setAssignForm({
                    ...assignForm,
                    output_product_id: e.target.value,
                    output_variant_id: String(firstVar?.id || ''),
                    output_colour_id: String(firstCol?.id || ''),
                  });
                }}
                required
              >
                {products.map((p) => (
                  <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                ))}
              </SdSelect>
              <SdSelect
                value={assignForm.output_variant_id}
                onChange={(e) => {
                  const v = outputVariants.find((ov) => String(ov.id) === e.target.value);
                  setAssignForm({
                    ...assignForm,
                    output_variant_id: e.target.value,
                    output_colour_id: String(v?.colours?.[0]?.id || ''),
                  });
                }}
                required
              >
                {outputVariants.map((v) => (
                  <option key={v.id} value={v.id}>{v.name}</option>
                ))}
              </SdSelect>
              <SdSelect
                value={assignForm.output_colour_id}
                onChange={(e) => setAssignForm({ ...assignForm, output_colour_id: e.target.value })}
                required
              >
                {outputColours.map((c) => (
                  <option key={c.id} value={c.id}>{c.name}</option>
                ))}
              </SdSelect>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label htmlFor="assign-issued-qty" className="font-bold">Issued Qty</label>
              <SdInput
                id="assign-issued-qty"
                className="mt-1"
                type="number"
                min="0"
                value={assignForm.issued_qty}
                onChange={(e) => setAssignForm({ ...assignForm, issued_qty: e.target.value })}
              />
            </div>
            <div>
              <label htmlFor="assign-issued-weight" className="font-bold">Issued Weight (kg) *</label>
              <SdInput
                id="assign-issued-weight"
                className="mt-1"
                type="number"
                step="0.001"
                min="0.001"
                value={assignForm.issued_weight}
                onChange={(e) => setAssignForm({ ...assignForm, issued_weight: e.target.value })}
                required
              />
              {errors.issued_weight && <p className="mt-1 text-[#D92D4B]">{errors.issued_weight}</p>}
            </div>
            <div>
              <label htmlFor="assign-notes" className="font-bold">Notes</label>
              <SdInput
                id="assign-notes"
                className="mt-1"
                value={assignForm.notes}
                onChange={(e) => setAssignForm({ ...assignForm, notes: e.target.value })}
                placeholder="Shift / cutting instructions"
              />
            </div>
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" onClick={() => setAssignOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="saffron">ASSIGN CUTTING TASK</SdButton>
          </div>
        </form>
      </SdModal>

      {/* Complete / Record Output Modal */}
      <SdModal open={Boolean(completeTarget)} onClose={() => setCompleteTarget(null)} title={`Record Output: ${completeTarget?.task_number || ''}`}>
        <form onSubmit={handleCompleteSubmit} className="space-y-4 font-mono text-xs">
          <p className="rounded-xl bg-[#FAF7F0] p-3 text-[#111916]">
            Issued Weight: <strong>{formatKg(completeTarget?.issued_weight || 0)}</strong> ({completeTarget?.issued_qty || 0} qty) · {completeTarget?.machine_name}
          </p>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="complete-consumed-qty" className="font-bold">Consumed Qty</label>
              <SdInput
                id="complete-consumed-qty"
                className="mt-1"
                type="number"
                min="0"
                value={completeForm.consumed_qty}
                onChange={(e) => setCompleteForm({ ...completeForm, consumed_qty: e.target.value })}
              />
            </div>
            <div>
              <label htmlFor="complete-consumed-weight" className="font-bold">Consumed Weight (kg) *</label>
              <SdInput
                id="complete-consumed-weight"
                className="mt-1"
                type="number"
                step="0.001"
                min="0.001"
                value={completeForm.consumed_weight}
                onChange={(e) => setCompleteForm({ ...completeForm, consumed_weight: e.target.value })}
                required
              />
              {errors.consumed_weight && <p className="mt-1 text-[#D92D4B]">{errors.consumed_weight}</p>}
            </div>
            <div>
              <label htmlFor="complete-output-qty" className="font-bold">Output Cut Qty</label>
              <SdInput
                id="complete-output-qty"
                className="mt-1"
                type="number"
                min="0"
                value={completeForm.output_qty}
                onChange={(e) => setCompleteForm({ ...completeForm, output_qty: e.target.value })}
              />
            </div>
            <div>
              <label htmlFor="complete-output-weight" className="font-bold">Output Cut Weight (kg) *</label>
              <SdInput
                id="complete-output-weight"
                className="mt-1"
                type="number"
                step="0.001"
                min="0"
                value={completeForm.output_weight}
                onChange={(e) => setCompleteForm({ ...completeForm, output_weight: e.target.value })}
                required
              />
            </div>
          </div>

          <div className="flex flex-wrap justify-between gap-2 rounded-xl border border-[#111916]/15 bg-[#FFF8E6] p-3">
            <span>Returned Balance to Raw Stock: <strong>{formatKg(liveBalance)}</strong></span>
            <span>Wastage: <strong className="text-[#D92D4B]">{formatKg(liveWastage)}</strong></span>
          </div>

          {canTransferHouseWork && (
            <label className="flex items-center gap-2 font-bold text-[#143A2E]">
              <input
                type="checkbox"
                checked={completeForm.auto_transfer_to_house_work}
                onChange={(e) => setCompleteForm({ ...completeForm, auto_transfer_to_house_work: e.target.checked })}
              />
              Auto-transfer cut output immediately to House-Work Stock
            </label>
          )}

          <div>
            <label htmlFor="complete-notes" className="font-bold">Completion Notes</label>
            <SdInput
              id="complete-notes"
              className="mt-1"
              value={completeForm.notes}
              onChange={(e) => setCompleteForm({ ...completeForm, notes: e.target.value })}
            />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <SdButton type="button" variant="white" onClick={() => setCompleteTarget(null)}>CANCEL</SdButton>
            <SdButton type="submit" variant="emerald">COMPLETE CUTTING TASK</SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
