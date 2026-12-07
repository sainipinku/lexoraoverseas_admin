import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdPageHeader, SdStatCard } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function ImportExcel({ batch = null }) {
  const [file, setFile] = useState(null);
  const [mapping, setMapping] = useState(
    batch?.column_mapping || { code: '', name: '', variant: '', colour: '', unit: '' }
  );
  const [processing, setProcessing] = useState(false);
  const errors = usePage().props?.errors || {};

  const currentStep = !batch
    ? 1
    : batch.status === 'uploaded'
      ? 2
      : batch.status === 'previewed'
        ? 3
        : 4;

  const handleUpload = (e) => {
    e.preventDefault();
    if (!file) return;
    router.post('/masters/products/import/upload', { file }, {
      forceFormData: true,
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    });
  };

  const handlePreview = (e) => {
    e.preventDefault();
    router.post(`/masters/products/import/${batch.id}/preview`, { mapping }, {
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    });
  };

  const handleConfirm = () => {
    router.post(`/masters/products/import/${batch.id}/confirm`, {}, {
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    });
  };

  const validCount = (batch?.new_count || 0) + (batch?.update_count || 0);

  return (
    <AppShell breadcrumb="MASTERS / PRODUCTS & VARIANTS">
      <Head title="Import Excel" />
      <SdPageHeader
        title="Import Excel"
        tag="Masters"
        subtitle="Add or update many products at once."
      />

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

      {/* Step 1: Upload */}
      {currentStep === 1 && (
        <SdCard className="max-w-xl">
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
                required
              />
              {errors.file && <p className="mt-1 text-xs text-[#D92D4B]">{errors.file}</p>}
            </div>
            <div className="flex gap-2">
              <Link href="/masters/products">
                <SdButton type="button" variant="white" size="md">BACK</SdButton>
              </Link>
              <SdButton type="submit" variant="saffron" size="md" disabled={processing || !file}>
                {processing ? 'READING FILE...' : 'UPLOAD & CONTINUE'}
              </SdButton>
            </div>
          </form>
        </SdCard>
      )}

      {/* Step 2: Match Columns */}
      {currentStep === 2 && (
        <SdCard className="max-w-2xl">
          <h2 className="text-lg font-extrabold">Match Excel columns ({batch.filename})</h2>
          <form onSubmit={handlePreview} className="mt-4 grid gap-4 sm:grid-cols-2 font-mono text-xs">
            {[
              { key: 'code', label: 'Product Code *' },
              { key: 'name', label: 'Product Name *' },
              { key: 'variant', label: 'Variant *' },
              { key: 'colour', label: 'Colour *' },
              { key: 'unit', label: 'Counting Unit' },
            ].map((field) => (
              <div key={field.key}>
                <label className="block font-bold uppercase">{field.label}</label>
                <select
                  value={mapping[field.key] || ''}
                  onChange={(e) => setMapping({ ...mapping, [field.key]: e.target.value })}
                  required={field.key !== 'unit'}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  <option value="">Select column</option>
                  {(batch.headers || []).map((h) => (
                    <option key={h} value={h}>{h}</option>
                  ))}
                </select>
              </div>
            ))}
            <div className="sm:col-span-2 flex gap-2 pt-2">
              <Link href="/masters/products/import">
                <SdButton type="button" variant="white" size="md">START OVER</SdButton>
              </Link>
              <SdButton type="submit" variant="saffron" size="md" disabled={processing}>
                CHECK ROWS
              </SdButton>
            </div>
          </form>
        </SdCard>
      )}

      {/* Step 3: Check Rows */}
      {currentStep === 3 && (
        <>
          <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <SdStatCard label="ALL ROWS" value={batch.total_rows} />
            <SdStatCard label="NEW" value={batch.new_count} valueColor="text-[#168351]" />
            <SdStatCard label="WILL UPDATE" value={batch.update_count} valueColor="text-[#5B3CC4]" />
            <SdStatCard label="PROBLEMS" value={batch.problem_count} valueColor="text-[#D92D4B]" />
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
                  <th className="px-4 py-3.5">Status</th>
                  <th className="px-4 py-3.5">Message</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#111916]/10">
                {(batch.preview_rows || []).map((r) => (
                  <tr key={r.row} className={r.status === 'problem' ? 'bg-[#FFF5F7]' : ''}>
                    <td className="px-4 py-3">{r.row}</td>
                    <td className="px-4 py-3 font-bold">{r.code}</td>
                    <td className="px-4 py-3">{r.name}</td>
                    <td className="px-4 py-3">{r.variant}</td>
                    <td className="px-4 py-3">{r.colour}</td>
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
            <Link href="/masters/products/import">
              <SdButton type="button" variant="white" size="md">BACK</SdButton>
            </Link>
            {batch.problem_count > 0 && (
              <a href={`/masters/products/import/${batch.id}/errors`}>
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
              IMPORT {validCount} ROWS
            </SdButton>
          </div>
          <p className="mt-3 font-mono text-xs text-[#4B5E56]">
            Rows with problems are skipped. Fix them in Excel and import again.
          </p>
        </>
      )}

      {/* Step 4: Done */}
      {currentStep === 4 && (
        <SdCard className="max-w-xl space-y-4">
          <h2 className="text-2xl font-extrabold text-[#168351]">Import complete</h2>
          <p className="font-mono text-sm text-[#111916]">
            {batch.new_count} new rows created, {batch.update_count} existing rows updated, {batch.problem_count} problem rows skipped.
          </p>
          <div className="flex flex-wrap gap-3">
            {batch.problem_count > 0 && (
              <a href={`/masters/products/import/${batch.id}/errors`}>
                <SdButton type="button" variant="white" size="md">DOWNLOAD ERROR SHEET</SdButton>
              </a>
            )}
            <Link href="/masters/products">
              <SdButton variant="saffron" size="md">VIEW PRODUCTS & VARIANTS</SdButton>
            </Link>
          </div>
        </SdCard>
      )}
    </AppShell>
  );
}
