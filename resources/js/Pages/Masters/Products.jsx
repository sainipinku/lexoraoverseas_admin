import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import {
  SdBadge,
  SdButton,
  SdCard,
  SdModal,
  SdPageHeader,
  SdPagination,
  SdSearchInput,
  SdSelect,
} from '@/components/ui/SdComponents';
import ProductImportWizard from '@/components/masters/ProductImportWizard';

export default function Products({
  products,
  deletedCount = 0,
  lastImport = null,
  filters = {},
  stageOptions = [],
  importOptions = {},
  canManage = true,
  canImport = true,
}) {
  const isDeletedView = filters.status === 'deleted';
  const [search, setSearch] = useState(filters.search || '');
  const [importOpen, setImportOpen] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState(null);

  const applyFilter = (overrides) => {
    router.get('/masters/products', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const handleToggleStatus = (p) => {
    router.patch(`/masters/products/${p.id}/status`, { is_active: !p.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/masters/products/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (p) => {
    router.post(`/masters/products/${p.id}/restore`, {}, { preserveScroll: true });
  };

  const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

  return (
    <AppShell breadcrumb="MASTERS / PRODUCTS & VARIANTS">
      <Head title="Products & Variants" />
      <SdPageHeader
        title="Products & Variants"
        tag="Masters"
        subtitle="All products, their variants and colours."
        actions={
          (canImport || canManage) ? (
            <div className="flex flex-wrap items-center gap-2.5">
              {canManage && isDeletedView ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: null })}>
                  ALL PRODUCTS
                </SdButton>
              ) : canManage && deletedCount > 0 ? (
                <SdButton type="button" variant="white" size="md" onClick={() => applyFilter({ status: 'deleted' })}>
                  DELETED ({deletedCount})
                </SdButton>
              ) : null}
              {canImport && (
                <SdButton type="button" variant="white" size="md" onClick={() => setImportOpen(true)}>
                  IMPORT EXCEL
                </SdButton>
              )}
              {canManage && (
                <Link href="/masters/products/create">
                  <SdButton variant="saffron" size="md">+ ADD PRODUCT</SdButton>
                </Link>
              )}
            </div>
          ) : null
        }
      />

      <div className="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search name, code or SKU"
          />
        </form>
        {stageOptions.length > 0 && (
          <SdSelect wrapperClassName="w-full" value={filters.stage || ''} onChange={(e) => applyFilter({ stage: e.target.value || null })}>
            <option value="">All Stages</option>
            {stageOptions.map((s) => (
              <option key={s.value} value={s.value}>{s.label}</option>
            ))}
          </SdSelect>
        )}
        <SdSelect wrapperClassName="w-full" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value || null })}>
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="deleted">Deleted</option>
        </SdSelect>
      </div>

      {lastImport && (
        <p className="mb-4 font-mono text-xs text-[#4B5E56]">
          Last import: {lastImport.date_label}. {lastImport.new_count} new, {lastImport.update_count} updated.
        </p>
      )}

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Code</th>
              <th className="px-4 py-3.5">Name</th>
              <th className="px-4 py-3.5">Stage</th>
              <th className="px-4 py-3.5">Cost Rate</th>
              <th className="px-4 py-3.5">Variants</th>
              <th className="px-4 py-3.5">Colours</th>
              <th className="px-4 py-3.5">BOM</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(products?.data || []).map((p) => (
              <tr key={p.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{p.code}</td>
                <td className="px-4 py-3.5 font-semibold">{p.name}</td>
                <td className="px-4 py-3.5 text-xs">{p.product_stage_label || 'Raw Material'}</td>
                <td className="px-4 py-3.5 text-xs">{p.cost_rate ?? '0.00'}</td>
                <td className="px-4 py-3.5">{p.variants_count}</td>
                <td className="px-4 py-3.5">{p.colours_count}</td>
                <td className="px-4 py-3.5 text-xs">{p.components_count ?? 0}</td>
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
                          <Link href={`/masters/products/${p.id}/edit`}>
                            <SdButton variant="white" size="sm" className={actionBtnClass}>EDIT</SdButton>
                          </Link>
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

      <SdPagination paginator={products} />

      {canImport && (
        <SdModal
          open={importOpen}
          title="Import Excel"
          maxWidth="max-w-5xl"
          onClose={() => setImportOpen(false)}
        >
          <div className="max-h-[80vh] overflow-y-auto pr-1">
            <ProductImportWizard
              houses={importOptions.houses || []}
              departments={importOptions.departments || []}
              mode="modal"
              onClose={() => setImportOpen(false)}
              onCompleted={() => router.reload({ only: ['products', 'lastImport'] })}
            />
          </div>
        </SdModal>
      )}

      <SdModal open={Boolean(deleteTarget)} onClose={() => setDeleteTarget(null)} title="Delete Product">
        <p className="font-mono text-xs text-[#111916]">
          Move product <strong>{deleteTarget?.name}</strong> ({deleteTarget?.code}) to deleted products? Historical slips and ledger entries remain intact.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteTarget(null)}>CANCEL</SdButton>
          <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDelete}>CONFIRM DELETE</SdButton>
        </div>
      </SdModal>
    </AppShell>
  );
}
