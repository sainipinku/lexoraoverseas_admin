import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { SdBadge, SdButton, SdCard, SdStatCard } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

function makeDefaultMapping(columnMapping = null, houses = []) {
  return columnMapping || {
    code: '',
    name: '',
    variant: '',
    colour: '',
    unit: '',
    product_stage: '',
    sku_code: '',
    cost_rate: '',
    opening_qty: '',
    opening_weight: '',
    opening_house: '',
    opening_department: '',
    opening_location: '',
    default_house_id: houses[0]?.id ? String(houses[0].id) : '',
  };
}

function csrfHeaders() {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  const headers = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (token) {
    headers['X-CSRF-TOKEN'] = token;
  }
  return headers;
}

export default function ProductImportWizard({
  initialBatch = null,
  houses = [],
  departments = [],
  mode = 'page',
  onClose = null,
  onCompleted = null,
}) {
  const isModal = mode === 'modal';
  const [batch, setBatch] = useState(initialBatch);
  const [file, setFile] = useState(null);
  const [mapping, setMapping] = useState(() => makeDefaultMapping(initialBatch?.column_mapping, houses));
  const [processing, setProcessing] = useState(false);
  const [localError, setLocalError] = useState(null);
  const pageErrors = usePage().props?.errors || {};
  const fileError = localError || pageErrors.file;

  const activeBatch = isModal ? batch : initialBatch;

  const currentStep = !activeBatch
    ? 1
    : activeBatch.status === 'uploaded'
      ? 2
      : activeBatch.status === 'previewed'
        ? 3
        : 4;

  const applyNewBatch = (nextBatch) => {
    setBatch(nextBatch);
    if (nextBatch?.column_mapping) {
      setMapping((prev) => ({ ...makeDefaultMapping(null, houses), ...prev, ...nextBatch.column_mapping }));
    }
  };

  const resetWizard = () => {
    setBatch(null);
    setFile(null);
    setMapping(makeDefaultMapping(null, houses));
    setLocalError(null);
  };

  const handleUpload = async (e) => {
    e.preventDefault();
    if (!file) return;
    setLocalError(null);

    if (!isModal) {
      router.post('/masters/products/import/upload', { file }, {
        forceFormData: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
      });
      return;
    }

    setProcessing(true);
    try {
      const formData = new FormData();
      formData.append('file', file);
      const response = await fetch('/masters/products/import/upload', {
        method: 'POST',
        headers: csrfHeaders(),
        credentials: 'same-origin',
        body: formData,
      });
      const data = await response.json();
      if (!response.ok) {
        setLocalError(data?.errors?.file?.[0] || data?.message || 'Unable to read this file.');
      } else {
        applyNewBatch(data.batch);
      }
    } catch {
      setLocalError('Upload failed. Please try again.');
    } finally {
      setProcessing(false);
    }
  };

  const normalizedMapping = () => ({
    ...mapping,
    default_house_id: mapping.default_house_id ? Number(mapping.default_house_id) : null,
  });

  const handlePreview = async (e) => {
    e.preventDefault();
    if (!activeBatch) return;
    setLocalError(null);
    const payload = { mapping: normalizedMapping() };

    if (!isModal) {
      router.post(`/masters/products/import/${activeBatch.id}/preview`, payload, {
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
      });
      return;
    }

    setProcessing(true);
    try {
      const response = await fetch(`/masters/products/import/${activeBatch.id}/preview`, {
        method: 'POST',
        headers: {
          ...csrfHeaders(),
          'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
      });
      const data = await response.json();
      if (!response.ok) {
        setLocalError(data?.message || 'Unable to preview rows. Please check column selections.');
      } else {
        applyNewBatch(data.batch);
      }
    } catch {
      setLocalError('Preview check failed. Please try again.');
    } finally {
      setProcessing(false);
    }
  };

  const handleConfirm = async () => {
    if (!activeBatch) return;
    setLocalError(null);

    if (!isModal) {
      router.post(`/masters/products/import/${activeBatch.id}/confirm`, {}, {
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
      });
      return;
    }

    setProcessing(true);
    try {
      const response = await fetch(`/masters/products/import/${activeBatch.id}/confirm`, {
        method: 'POST',
        headers: {
          ...csrfHeaders(),
          'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify({}),
      });
      const data = await response.json();
      if (!response.ok) {
        setLocalError(data?.message || 'Unable to complete import.');
      } else {
        applyNewBatch(data.batch);
        onCompleted?.(data.batch);
      }
    } catch {
      setLocalError('Import failed. Please try again.');
    } finally {
      setProcessing(false);
    }
  };

  const validCount = (activeBatch?.new_count || 0) + (activeBatch?.update_count || 0);

  return (
    <div>
      {/* 4-Step Pill Indicator */}
      <div className="mb-5 flex flex-wrap gap-2">
        {[
          { step: 1, label: '1 Upload' },
          { step: 2, label: '2 Match columns' },
          { step: 3, label: '3 Check rows' },
          { step: 4, label: '4 Done' },
        ].map((item) => (
          <span
            key={item.step}
            className={cn(
              'rounded-full border-2 border-[#111916] px-4 py-1.5 font-mono text-xs font-bold',
              currentStep === item.step
                ? 'bg-[#111916] text-white'
                : currentStep > item.step
                  ? 'bg-[#DCF8E9] text-[#145335]'
                  : 'bg-white text-[#4B5E56]'
            )}
          >
            {item.label}
          </span>
        ))}
      </div>

      {localError && currentStep !== 1 && (
        <p className="mb-4 rounded-xl border border-[#D92D4B]/30 bg-[#FFF5F7] px-4 py-2 font-mono text-xs font-semibold text-[#D92D4B]">
          {localError}
        </p>
      )}

      {/* Step 1: Upload */}
      {currentStep === 1 && (
        <SdCard className={isModal ? 'border-0 bg-white shadow-none' : 'max-w-xl'}>
          <form onSubmit={handleUpload} className="space-y-4 font-mono text-sm">
            <div>
              <label className="block text-xs font-bold uppercase text-[#111916]">
                Select Excel / CSV file (.xlsx, .xls, .csv)
              </label>
              <input
                type="file"
                accept=".xlsx,.xls,.csv"
                onChange={(e) => setFile(e.target.files?.[0] || null)}
                className="mt-2 block w-full rounded-xl border-2 border-dashed border-[#111916] bg-[#FAF7F0] p-4 text-xs"
              />
              {fileError && <p className="mt-1 text-xs text-[#D92D4B]">{fileError}</p>}
            </div>
            <div className="flex gap-2">
              {isModal ? (
                <SdButton type="button" variant="white" size="md" onClick={() => onClose?.()}>CANCEL</SdButton>
              ) : (
                <Link href="/masters/products">
                  <SdButton type="button" variant="white" size="md">BACK</SdButton>
                </Link>
              )}
              <SdButton type="submit" variant="saffron" size="md" disabled={processing || !file}>
                {processing ? 'READING FILE...' : 'UPLOAD & CONTINUE'}
              </SdButton>
            </div>
          </form>
        </SdCard>
      )}

      {/* Step 2: Match Columns */}
      {currentStep === 2 && (
        <SdCard className={isModal ? 'border-0 bg-white shadow-none' : 'max-w-3xl'}>
          <h2 className="text-lg font-extrabold">Match Excel columns ({activeBatch.filename})</h2>
          <p className="mt-1 font-mono text-xs text-[#4B5E56]">
            Map required product columns plus optional stage, variant colour SKU, costing rate, and opening stock columns.
          </p>
          <form onSubmit={handlePreview} className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 font-mono text-xs">
            {[
              { key: 'code', label: 'Product Code *', required: true },
              { key: 'name', label: 'Product Name *', required: true },
              { key: 'variant', label: 'Variant *', required: true },
              { key: 'colour', label: 'Colour *', required: true },
              { key: 'unit', label: 'Counting Unit' },
              { key: 'product_stage', label: 'Product Stage' },
              { key: 'sku_code', label: 'Variant Colour SKU' },
              { key: 'cost_rate', label: 'Costing Rate' },
              { key: 'opening_qty', label: 'Opening Qty' },
              { key: 'opening_weight', label: 'Opening Weight (kg)' },
              { key: 'opening_house', label: 'Opening House Name' },
              { key: 'opening_department', label: 'Opening Department' },
              { key: 'opening_location', label: 'Opening Location / Bay' },
            ].map((field) => (
              <div key={field.key}>
                <label className="block font-bold uppercase">{field.label}</label>
                <select
                  value={mapping[field.key] || ''}
                  onChange={(e) => setMapping({ ...mapping, [field.key]: e.target.value })}
                  required={Boolean(field.required)}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  <option value="">{field.required ? 'Select column' : 'Not mapped'}</option>
                  {(activeBatch.headers || []).map((h) => (
                    <option key={h} value={h}>{h}</option>
                  ))}
                </select>
              </div>
            ))}
            {houses.length > 0 && (
              <div>
                <label className="block font-bold uppercase">Default Opening House</label>
                <select
                  value={mapping.default_house_id || ''}
                  onChange={(e) => setMapping({ ...mapping, default_house_id: e.target.value })}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  <option value="">None (only if House column mapped)</option>
                  {houses.map((h) => (
                    <option key={h.id} value={h.id}>{h.name}</option>
                  ))}
                </select>
              </div>
            )}
            <div className="sm:col-span-2 lg:col-span-3 flex gap-2 pt-2">
              {isModal ? (
                <SdButton type="button" variant="white" size="md" onClick={resetWizard}>START OVER</SdButton>
              ) : (
                <Link href="/masters/products/import">
                  <SdButton type="button" variant="white" size="md">START OVER</SdButton>
                </Link>
              )}
              <SdButton type="submit" variant="saffron" size="md" disabled={processing}>
                {processing ? 'CHECKING...' : 'CHECK ROWS'}
              </SdButton>
            </div>
          </form>
        </SdCard>
      )}

      {/* Step 3: Check Rows */}
      {currentStep === 3 && (
        <>
          <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <SdStatCard label="ALL ROWS" value={activeBatch.total_rows} />
            <SdStatCard label="NEW" value={activeBatch.new_count} valueColor="text-[#168351]" />
            <SdStatCard label="WILL UPDATE" value={activeBatch.update_count} valueColor="text-[#5B3CC4]" />
            <SdStatCard label="PROBLEMS" value={activeBatch.problem_count} valueColor="text-[#D92D4B]" />
          </div>

          <SdCard className="overflow-x-auto p-0">
            <table className="w-full text-left font-mono text-xs sm:text-sm">
              <thead>
                <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
                  <th className="px-4 py-3.5">Row</th>
                  <th className="px-4 py-3.5">Code</th>
                  <th className="px-4 py-3.5">Name</th>
                  <th className="px-4 py-3.5">Variant</th>
                  <th className="px-4 py-3.5">Colour</th>
                  <th className="px-4 py-3.5">Stage / Rate</th>
                  <th className="px-4 py-3.5">Opening</th>
                  <th className="px-4 py-3.5">Status</th>
                  <th className="px-4 py-3.5">Message</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#111916]/10">
                {(activeBatch.preview_rows || []).map((r) => (
                  <tr key={r.row} className={r.status === 'problem' ? 'bg-[#FFF5F7]' : ''}>
                    <td className="px-4 py-3">{r.row}</td>
                    <td className="px-4 py-3 font-bold">{r.code}</td>
                    <td className="px-4 py-3">{r.name}</td>
                    <td className="px-4 py-3">{r.variant}</td>
                    <td className="px-4 py-3">{r.colour}</td>
                    <td className="px-4 py-3 text-xs">
                      {r.product_stage || 'raw_material'}{r.cost_rate !== null && r.cost_rate !== undefined ? ` · ${r.cost_rate}` : ''}
                    </td>
                    <td className="px-4 py-3 text-xs">
                      {Number(r.opening_weight || 0) > 0 ? `${r.opening_weight} kg (${r.opening_house || 'Default'})` : '—'}
                    </td>
                    <td className="px-4 py-3">
                      <SdBadge tone={r.status === 'new' ? 'mint' : r.status === 'update' ? 'ice' : 'blush'}>
                        {r.status === 'new' ? 'New' : r.status === 'update' ? 'Update' : 'Problem'}
                      </SdBadge>
                    </td>
                    <td className="px-4 py-3 text-[#8F1D33]">{r.message}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </SdCard>

          <div className="mt-5 flex flex-wrap items-center gap-3">
            {isModal ? (
              <SdButton type="button" variant="white" size="md" onClick={() => setBatch({ ...activeBatch, status: 'uploaded' })}>
                BACK
              </SdButton>
            ) : (
              <Link href="/masters/products/import">
                <SdButton type="button" variant="white" size="md">BACK</SdButton>
              </Link>
            )}
            {activeBatch.problem_count > 0 && (
              <a href={`/masters/products/import/${activeBatch.id}/errors`}>
                <SdButton type="button" variant="white" size="md">DOWNLOAD ERROR SHEET</SdButton>
              </a>
            )}
            <SdButton
              type="button"
              variant="emerald"
              size="md"
              disabled={processing || validCount === 0}
              onClick={handleConfirm}
            >
              {processing ? 'IMPORTING...' : `IMPORT ${validCount} ROWS`}
            </SdButton>
          </div>
          <p className="mt-3 font-mono text-xs text-[#4B5E56]">
            Rows with problems are skipped. Fix them in Excel and import again.
          </p>
        </>
      )}

      {/* Step 4: Done */}
      {currentStep === 4 && (
        <SdCard className={isModal ? 'border-0 bg-white space-y-4 shadow-none' : 'max-w-xl space-y-4'}>
          <h2 className="text-2xl font-extrabold text-[#168351]">Import complete</h2>
          <p className="font-mono text-sm text-[#111916]">
            {activeBatch.new_count} new rows created, {activeBatch.update_count} existing rows updated, {activeBatch.problem_count} problem rows skipped.
          </p>
          <div className="flex flex-wrap gap-3">
            {activeBatch.problem_count > 0 && (
              <a href={`/masters/products/import/${activeBatch.id}/errors`}>
                <SdButton type="button" variant="white" size="md">DOWNLOAD ERROR SHEET</SdButton>
              </a>
            )}
            {isModal ? (
              <SdButton type="button" variant="saffron" size="md" onClick={() => onClose?.()}>
                VIEW PRODUCTS & VARIANTS
              </SdButton>
            ) : (
              <Link href="/masters/products">
                <SdButton variant="saffron" size="md">VIEW PRODUCTS & VARIANTS</SdButton>
              </Link>
            )}
          </div>
        </SdCard>
      )}
    </div>
  );
}
