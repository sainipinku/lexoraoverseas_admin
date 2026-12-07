import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function Products({ products, lastImport = null, filters = {} }) {
  const [search, setSearch] = useState(filters.search || '');

  const applyFilter = (overrides) => {
    router.get('/masters/products', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  return (
    <AppShell breadcrumb="MASTERS / PRODUCTS & VARIANTS">
      <Head title="Products & Variants" />
      <SdPageHeader
        title="Products & Variants"
        tag="Masters"
        subtitle="All products, their variants and colours."
        actions={
          <>
            <Link href="/masters/products/import">
              <SdButton variant="white" size="md">IMPORT EXCEL</SdButton>
            </Link>
            <Link href="/masters/products/create">
              <SdButton variant="saffron" size="md">+ ADD PRODUCT</SdButton>
            </Link>
          </>
        }
      />

      <div className="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search product name or code"
          />
        </form>
        <SdSelect wrapperClassName="w-full" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value || null })}>
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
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
              <th className="px-4 py-3.5">Variants</th>
              <th className="px-4 py-3.5">Colours</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(products?.data || []).map((p) => (
              <tr key={p.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{p.code}</td>
                <td className="px-4 py-3.5 font-semibold">{p.name}</td>
                <td className="px-4 py-3.5">{p.variants_count}</td>
                <td className="px-4 py-3.5">{p.colours_count}</td>
                <td className="px-4 py-3.5">
                  <SdBadge tone={p.is_active ? 'mint' : 'blush'}>
                    {p.is_active ? 'Active' : 'Inactive'}
                  </SdBadge>
                </td>
                <td className="px-5 py-3.5 text-right">
                  <Link href={`/masters/products/${p.id}/edit`}>
                    <SdButton variant="white" size="sm">EDIT</SdButton>
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={products} />
    </AppShell>
  );
}
