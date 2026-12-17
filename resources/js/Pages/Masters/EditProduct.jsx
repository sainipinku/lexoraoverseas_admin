import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdInput, SdPageHeader } from '@/components/ui/SdComponents';

const DEFAULT_STAGES = [
  { value: 'raw_material', label: 'Raw Material' },
  { value: 'semi_finished', label: 'Semi-Finished / House-Work' },
  { value: 'finished', label: 'Finished Product' },
];

function normalizeColour(c) {
  if (typeof c === 'string') {
    return { name: c, sku_code: '', cost_rate: '' };
  }
  return {
    id: c.id,
    name: c.name || '',
    sku_code: c.sku_code || '',
    cost_rate: c.cost_rate ?? '',
  };
}

export default function EditProduct({ product = null, stageOptions = DEFAULT_STAGES, availableProducts = [] }) {
  const isEditing = Boolean(product?.id);
  const errors = usePage().props?.errors || {};

  const [name, setName] = useState(product?.name || '');
  const [productStage, setProductStage] = useState(product?.product_stage || 'raw_material');
  const [countingUnit, setCountingUnit] = useState(product?.counting_unit || 'kg');
  const [costRate, setCostRate] = useState(product?.cost_rate ?? '0.00');
  const [isActive, setIsActive] = useState(product?.is_active ?? true);

  const [variants, setVariants] = useState(
    product?.variants?.length
      ? product.variants.map((v) => ({
          name: v.name,
          colours: (v.colours || []).map(normalizeColour),
          newColour: '',
          newSku: '',
          newRate: '',
        }))
      : [{ name: '', colours: [], newColour: '', newSku: '', newRate: '' }]
  );

  const [components, setComponents] = useState(
    (product?.components || []).map((c) => ({
      component_product_id: String(c.component_product_id || ''),
      component_variant_id: c.component_variant_id ? String(c.component_variant_id) : '',
      component_colour_id: c.component_colour_id ? String(c.component_colour_id) : '',
      required_qty: String(c.required_qty ?? 0),
      required_weight: String(c.required_weight ?? 0),
      wastage_percent: String(c.wastage_percent ?? 0),
      notes: c.notes || '',
    }))
  );

  const [processing, setProcessing] = useState(false);

  const addColour = (vIndex) => {
    setVariants((prev) => prev.map((v, idx) => {
      if (idx !== vIndex) return v;
      const val = v.newColour.trim();
      if (!val || v.colours.some((c) => c.name.toLowerCase() === val.toLowerCase())) {
        return { ...v, newColour: '' };
      }
      return {
        ...v,
        colours: [
          ...v.colours,
          { name: val, sku_code: v.newSku.trim(), cost_rate: v.newRate.trim() },
        ],
        newColour: '',
        newSku: '',
        newRate: '',
      };
    }));
  };

  const removeColour = (vIndex, colourName) => {
    setVariants((prev) => prev.map((v, idx) => (
      idx === vIndex ? { ...v, colours: v.colours.filter((c) => c.name !== colourName) } : v
    )));
  };

  const updateColourField = (vIndex, cIndex, field, value) => {
    setVariants((prev) => prev.map((v, idx) => {
      if (idx !== vIndex) return v;
      const nextColours = v.colours.map((c, ci) => (ci === cIndex ? { ...c, [field]: value } : c));
      return { ...v, colours: nextColours };
    }));
  };

  const addVariant = () => {
    setVariants((prev) => [...prev, { name: '', colours: [], newColour: '', newSku: '', newRate: '' }]);
  };

  const removeVariant = (vIndex) => {
    setVariants((prev) => prev.filter((_, idx) => idx !== vIndex));
  };

  const addComponent = () => {
    const firstProd = availableProducts[0];
    setComponents((prev) => [
      ...prev,
      {
        component_product_id: firstProd ? String(firstProd.id) : '',
        component_variant_id: '',
        component_colour_id: '',
        required_qty: '1',
        required_weight: '0.500',
        wastage_percent: '0',
        notes: '',
      },
    ]);
  };

  const updateComponent = (idx, field, value) => {
    setComponents((prev) => prev.map((c, i) => {
      if (i !== idx) return c;
      if (field === 'component_product_id') {
        return { ...c, component_product_id: value, component_variant_id: '', component_colour_id: '' };
      }
      if (field === 'component_variant_id') {
        return { ...c, component_variant_id: value, component_colour_id: '' };
      }
      return { ...c, [field]: value };
    }));
  };

  const removeComponent = (idx) => {
    setComponents((prev) => prev.filter((_, i) => i !== idx));
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const payload = {
      name,
      product_stage: productStage,
      counting_unit: countingUnit,
      cost_rate: costRate === '' ? 0 : Number(costRate),
      is_active: isActive,
      variants: variants
        .filter((v) => v.name.trim() !== '')
        .map((v) => ({
          name: v.name.trim(),
          colours: v.colours.map((c) => ({
            name: c.name,
            sku_code: c.sku_code?.trim() || null,
            cost_rate: c.cost_rate !== '' && c.cost_rate !== null ? Number(c.cost_rate) : null,
          })),
        })),
      components: components
        .filter((c) => c.component_product_id)
        .map((c) => ({
          component_product_id: Number(c.component_product_id),
          component_variant_id: c.component_variant_id ? Number(c.component_variant_id) : null,
          component_colour_id: c.component_colour_id ? Number(c.component_colour_id) : null,
          required_qty: Number(c.required_qty || 0),
          required_weight: Number(c.required_weight || 0),
          wastage_percent: Number(c.wastage_percent || 0),
          notes: c.notes?.trim() || null,
        })),
    };

    const options = {
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    };

    if (isEditing) {
      router.put(`/masters/products/${product.id}`, payload, options);
    } else {
      router.post('/masters/products', payload, options);
    }
  };

  return (
    <AppShell breadcrumb="MASTERS / PRODUCTS & VARIANTS">
      <Head title={isEditing ? `Edit Product: ${product.name}` : 'Add Product'} />
      <SdPageHeader
        title={isEditing ? `Edit Product: ${product.name}` : 'Add Product'}
        tag={isEditing ? `Code: ${product.code}` : 'Auto-code'}
        subtitle="Manage product stage, costing rate, variants, colour SKUs, and component BOM."
      />

      <Link
        href="/masters/products"
        className="sd-btn mb-5 flex w-full items-center justify-center bg-white py-2.5 text-xs font-bold text-[#111916]"
      >
        ← BACK
      </Link>

      <form onSubmit={handleSubmit} className="space-y-5">
        <SdCard className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 font-mono text-sm">
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Product name *</label>
            <SdInput value={name} onChange={(e) => setName(e.target.value)} placeholder="Poly Sheet" required className="mt-1" />
            {errors.name && <p className="mt-1 text-xs text-[#D92D4B]">{errors.name}</p>}
          </div>
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Product stage</label>
            <select
              value={productStage}
              onChange={(e) => setProductStage(e.target.value)}
              className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white px-3 py-2 text-sm font-semibold"
            >
              {stageOptions.map((s) => (
                <option key={s.value} value={s.value}>{s.label}</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Counting unit *</label>
            <SdInput value={countingUnit} onChange={(e) => setCountingUnit(e.target.value)} placeholder="kg" required className="mt-1" />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold uppercase text-[#4B5E56]">Cost rate</label>
              <SdInput type="number" step="0.01" min="0" value={costRate} onChange={(e) => setCostRate(e.target.value)} className="mt-1" />
            </div>
            <div>
              <label className="block text-xs font-bold uppercase text-[#4B5E56]">Status</label>
              <select
                value={isActive ? '1' : '0'}
                onChange={(e) => setIsActive(e.target.value === '1')}
                className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white px-3 py-2 text-sm font-semibold"
              >
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
            </div>
          </div>
        </SdCard>

        {variants.map((variant, vIndex) => (
          <SdCard key={vIndex} className="space-y-4 font-mono text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-3">
                <span className="text-xs font-bold uppercase text-[#4B5E56]">VARIANT:</span>
                <SdInput
                  value={variant.name}
                  onChange={(e) => setVariants((prev) => prev.map((v, idx) => (idx === vIndex ? { ...v, name: e.target.value } : v)))}
                  placeholder="2 mm"
                  className="w-44"
                  required
                />
              </div>
              <div className="flex gap-2">
                {variants.length > 1 && (
                  <SdButton type="button" variant="crimson" size="sm" onClick={() => removeVariant(vIndex)}>
                    REMOVE VARIANT
                  </SdButton>
                )}
                <SdButton type="button" variant="white" size="sm" onClick={addVariant}>
                  + ADD VARIANT
                </SdButton>
              </div>
            </div>

            {variant.colours.length > 0 && (
              <div className="space-y-2">
                {variant.colours.map((colour, cIndex) => (
                  <div key={`${colour.name}-${cIndex}`} className="grid items-center gap-2 rounded-xl border border-[#111916]/15 bg-[#FAF7F0] p-2.5 sm:grid-cols-4">
                    <span className="font-bold text-[#111916]">{colour.name}</span>
                    <input
                      type="text"
                      value={colour.sku_code}
                      onChange={(e) => updateColourField(vIndex, cIndex, 'sku_code', e.target.value)}
                      placeholder="SKU / Scan code"
                      className="rounded-lg border border-[#111916]/30 bg-white px-2.5 py-1 text-xs"
                    />
                    <input
                      type="number"
                      step="0.01"
                      min="0"
                      value={colour.cost_rate}
                      onChange={(e) => updateColourField(vIndex, cIndex, 'cost_rate', e.target.value)}
                      placeholder="Rate override"
                      className="rounded-lg border border-[#111916]/30 bg-white px-2.5 py-1 text-xs"
                    />
                    <div className="text-right">
                      <button
                        type="button"
                        onClick={() => removeColour(vIndex, colour.name)}
                        className="rounded-full border border-[#111916] bg-white px-3 py-1 text-[11px] font-bold hover:bg-[#FDE4E8]"
                      >
                        REMOVE ×
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}

            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs font-bold text-[#4B5E56]">Add Colour:</span>
              <input
                type="text"
                value={variant.newColour}
                onChange={(e) => setVariants((prev) => prev.map((v, idx) => (idx === vIndex ? { ...v, newColour: e.target.value } : v)))}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    addColour(vIndex);
                  }
                }}
                placeholder="Type a colour"
                className="rounded-full border-[1.75px] border-[#111916] bg-white px-3.5 py-1 text-xs"
              />
              <input
                type="text"
                value={variant.newSku}
                onChange={(e) => setVariants((prev) => prev.map((v, idx) => (idx === vIndex ? { ...v, newSku: e.target.value } : v)))}
                placeholder="Optional SKU"
                className="rounded-full border border-[#111916]/40 bg-white px-3 py-1 text-xs"
              />
              <input
                type="number"
                step="0.01"
                min="0"
                value={variant.newRate}
                onChange={(e) => setVariants((prev) => prev.map((v, idx) => (idx === vIndex ? { ...v, newRate: e.target.value } : v)))}
                placeholder="Rate"
                className="w-24 rounded-full border border-[#111916]/40 bg-white px-3 py-1 text-xs"
              />
              <SdButton type="button" variant="white" size="sm" onClick={() => addColour(vIndex)}>
                ADD
              </SdButton>
            </div>
          </SdCard>
        ))}

        {/* Product Combinations / Component Requirements (BOM) */}
        <SdCard className="space-y-4 font-mono text-sm">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 className="text-base font-extrabold text-[#111916]">Component Requirements / Combination BOM</h2>
              <p className="text-xs text-[#4B5E56]">Required raw or semi-finished components per unit of this product.</p>
            </div>
            <SdButton type="button" variant="white" size="sm" onClick={addComponent} disabled={availableProducts.length === 0}>
              + ADD COMPONENT
            </SdButton>
          </div>

          {components.map((comp, idx) => {
            const selectedProd = availableProducts.find((p) => String(p.id) === String(comp.component_product_id));
            const compVariants = selectedProd?.variants || [];
            const selectedVar = compVariants.find((v) => String(v.id) === String(comp.component_variant_id));
            const compColours = selectedVar?.colours || [];

            return (
              <div key={idx} className="grid gap-2.5 rounded-xl border border-[#111916]/15 bg-[#FAF7F0] p-3 sm:grid-cols-6">
                <select
                  value={comp.component_product_id}
                  onChange={(e) => updateComponent(idx, 'component_product_id', e.target.value)}
                  className="rounded-lg border border-[#111916] bg-white px-2 py-1.5 text-xs sm:col-span-2"
                >
                  <option value="">Component Product *</option>
                  {availableProducts.map((p) => (
                    <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                  ))}
                </select>
                <select
                  value={comp.component_variant_id}
                  onChange={(e) => updateComponent(idx, 'component_variant_id', e.target.value)}
                  className="rounded-lg border border-[#111916]/40 bg-white px-2 py-1.5 text-xs"
                >
                  <option value="">Any Variant</option>
                  {compVariants.map((v) => (
                    <option key={v.id} value={v.id}>{v.name}</option>
                  ))}
                </select>
                <select
                  value={comp.component_colour_id}
                  onChange={(e) => updateComponent(idx, 'component_colour_id', e.target.value)}
                  className="rounded-lg border border-[#111916]/40 bg-white px-2 py-1.5 text-xs"
                >
                  <option value="">Any Colour</option>
                  {compColours.map((col) => (
                    <option key={col.id} value={col.id}>{col.name}</option>
                  ))}
                </select>
                <input
                  type="number"
                  step="0.001"
                  min="0"
                  value={comp.required_weight}
                  onChange={(e) => updateComponent(idx, 'required_weight', e.target.value)}
                  placeholder="Req. kg"
                  className="rounded-lg border border-[#111916]/40 bg-white px-2 py-1.5 text-xs"
                />
                <div className="flex items-center justify-between gap-2">
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    max="100"
                    value={comp.wastage_percent}
                    onChange={(e) => updateComponent(idx, 'wastage_percent', e.target.value)}
                    placeholder="Wastage %"
                    className="w-20 rounded-lg border border-[#111916]/40 bg-white px-2 py-1.5 text-xs"
                  />
                  <SdButton type="button" variant="crimson" size="sm" onClick={() => removeComponent(idx)}>
                    ×
                  </SdButton>
                </div>
              </div>
            );
          })}

          {components.length === 0 && (
            <p className="text-xs text-[#5E6E66]">No component requirements configured for this product.</p>
          )}
        </SdCard>

        <div className="flex items-center gap-3">
          <Link href="/masters/products">
            <SdButton type="button" variant="white" size="md">CANCEL</SdButton>
          </Link>
          <SdButton type="submit" variant="emerald" size="md" disabled={processing}>
            {processing ? 'SAVING...' : 'SAVE PRODUCT'}
          </SdButton>
        </div>
      </form>
    </AppShell>
  );
}
