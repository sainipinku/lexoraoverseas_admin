import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdPageHeader, SdSelect, SdStatCard } from '@/components/ui/SdComponents';
import { formatKg } from '@/lib/utils';

export default function RawStock({ houseCards = [], rows = [], filters = {}, filterOptions = {} }) {
  const applyFilter = (overrides) => {
    router.get('/stock/raw', { ...filters, ...overrides }, { preserveState: true, replace: true });
  };

  const selectedProduct = (filterOptions.products || []).find((p) => p.id === filters.product_id);
  const variants = selectedProduct?.variants || [];
  const selectedVariant = variants.find((v) => v.id === filters.variant_id);
  const colours = selectedVariant?.colours || [];

  return (
    <AppShell breadcrumb="STOCK / RAW STOCK">
      <Head title="Raw Stock by House" />
      <SdPageHeader
        title="Raw Stock by House"
        tag="Stock"
        subtitle="Approved raw material at each house. Held and rejected weight is not counted."
      />

      {/* Clickable House Summary Cards */}
      <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {houseCards.map((card) => (
          <SdStatCard
            key={card.id}
            label={card.name}
            value={formatKg(card.total_weight, 1)}
            subtext={`${card.slip_count} slips`}
            active={Number(filters.house_id) === Number(card.id)}
            onClick={() => applyFilter({
              house_id: Number(filters.house_id) === Number(card.id) ? null : card.id,
            })}
          />
        ))}
      </div>

      {/* Filters */}
      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <SdSelect
          wrapperClassName="w-full"
          value={filters.house_id || ''}
          onChange={(e) => applyFilter({ house_id: e.target.value || null })}
        >
          <option value="">House</option>
          {(filterOptions.houses || []).map((h) => (
            <option key={h.id} value={h.id}>{h.name}</option>
          ))}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.product_id || ''}
          onChange={(e) => applyFilter({ product_id: e.target.value || null, variant_id: null, colour_id: null })}
        >
          <option value="">Product</option>
          {(filterOptions.products || []).map((p) => (
            <option key={p.id} value={p.id}>{p.name}</option>
          ))}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.variant_id || ''}
          onChange={(e) => applyFilter({ variant_id: e.target.value || null, colour_id: null })}
        >
          <option value="">Variant</option>
          {variants.map((v) => (
            <option key={v.id} value={v.id}>{v.name}</option>
          ))}
        </SdSelect>

        <SdSelect
          wrapperClassName="w-full"
          value={filters.colour_id || ''}
          onChange={(e) => applyFilter({ colour_id: e.target.value || null })}
        >
          <option value="">Colour</option>
          {colours.map((c) => (
            <option key={c.id} value={c.id}>{c.name}</option>
          ))}
        </SdSelect>
      </div>

      {/* Stock Breakdown Table */}
      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">House</th>
              <th className="px-4 py-3.5">Product</th>
              <th className="px-4 py-3.5">Variant</th>
              <th className="px-4 py-3.5">Colour</th>
              <th className="px-4 py-3.5">Qty</th>
              <th className="px-4 py-3.5">Weight</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {rows.length === 0 ? (
              <tr>
                <td colSpan={7} className="px-5 py-8 text-center text-[#4B5E56]">
                  No approved raw stock balances for the selected filters.
                </td>
              </tr>
            ) : (
              rows.map((row, idx) => (
                <tr key={idx} className="hover:bg-[#FAF7F0]">
                  <td className="px-5 py-3.5 font-semibold">{row.house_name}</td>
                  <td className="px-4 py-3.5">{row.product_name}</td>
                  <td className="px-4 py-3.5">{row.variant_name}</td>
                  <td className="px-4 py-3.5">{row.colour_name}</td>
                  <td className="px-4 py-3.5">{row.qty}</td>
                  <td className="px-4 py-3.5 font-bold">{row.weight} kg</td>
                  <td className="px-5 py-3.5 text-right">
                    <Link
                      href={`/stock/history?house_id=${row.house_id}&product_id=${row.product_id}&variant_id=${row.product_variant_id}&colour_id=${row.colour_id}`}
                    >
                      <SdButton variant="white" size="sm">HISTORY</SdButton>
                    </Link>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </SdCard>

      <p className="mt-3 font-mono text-xs text-[#4B5E56]">
        These numbers are added up from Stock History. Nobody types them in.
      </p>
    </AppShell>
  );
}
