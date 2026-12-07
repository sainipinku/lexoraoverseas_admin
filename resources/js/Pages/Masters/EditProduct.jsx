import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdInput, SdPageHeader } from '@/components/ui/SdComponents';

export default function EditProduct({ product = null }) {
  const isEditing = Boolean(product?.id);
  const errors = usePage().props?.errors || {};

  const [name, setName] = useState(product?.name || '');
  const [code, setCode] = useState(product?.code || '');
  const [countingUnit, setCountingUnit] = useState(product?.counting_unit || 'kg');
  const [isActive, setIsActive] = useState(product?.is_active ?? true);
  const [variants, setVariants] = useState(
    product?.variants?.length
      ? product.variants.map((v) => ({ name: v.name, colours: [...v.colours], newColour: '' }))
      : [{ name: '', colours: [], newColour: '' }]
  );
  const [processing, setProcessing] = useState(false);

  const addColour = (vIndex) => {
    setVariants((prev) => prev.map((v, idx) => {
      if (idx !== vIndex) return v;
      const val = v.newColour.trim();
      if (!val || v.colours.some((c) => c.toLowerCase() === val.toLowerCase())) return { ...v, newColour: '' };
      return { ...v, colours: [...v.colours, val], newColour: '' };
    }));
  };

  const removeColour = (vIndex, colourName) => {
    setVariants((prev) => prev.map((v, idx) => (
      idx === vIndex ? { ...v, colours: v.colours.filter((c) => c !== colourName) } : v
    )));
  };

  const addVariant = () => {
    setVariants((prev) => [...prev, { name: '', colours: [], newColour: '' }]);
  };

  const removeVariant = (vIndex) => {
    setVariants((prev) => prev.filter((_, idx) => idx !== vIndex));
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    const payload = {
      name,
      code,
      counting_unit: countingUnit,
      is_active: isActive,
      variants: variants
        .filter((v) => v.name.trim() !== '')
        .map((v) => ({ name: v.name.trim(), colours: v.colours })),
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
        tag="Masters"
        subtitle="One product with its variants and colours."
      />

      <Link
        href="/masters/products"
        className="sd-btn mb-5 flex w-full items-center justify-center bg-white py-2.5 text-xs font-bold text-[#111916]"
      >
        ← BACK
      </Link>

      <form onSubmit={handleSubmit} className="space-y-5">
        <SdCard className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 font-mono text-sm">
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Product name *</label>
            <SdInput value={name} onChange={(e) => setName(e.target.value)} placeholder="Poly Sheet" required className="mt-1" />
            {errors.name && <p className="mt-1 text-xs text-[#D92D4B]">{errors.name}</p>}
          </div>
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Product code *</label>
            <SdInput value={code} onChange={(e) => setCode(e.target.value)} placeholder="P-101" required className="mt-1" />
            {errors.code && <p className="mt-1 text-xs text-[#D92D4B]">{errors.code}</p>}
          </div>
          <div>
            <label className="block text-xs font-bold uppercase text-[#4B5E56]">Counting unit *</label>
            <SdInput value={countingUnit} onChange={(e) => setCountingUnit(e.target.value)} placeholder="kg" required className="mt-1" />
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

            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs font-bold text-[#4B5E56]">Colours:</span>
              {variant.colours.map((colour) => (
                <button
                  key={colour}
                  type="button"
                  onClick={() => removeColour(vIndex, colour)}
                  className="inline-flex items-center gap-1.5 rounded-full border-[1.5px] border-[#111916] bg-[#FAF7F0] px-3 py-1 text-xs font-semibold hover:bg-[#FDE4E8]"
                >
                  {colour} ×
                </button>
              ))}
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
              <SdButton type="button" variant="white" size="sm" onClick={() => addColour(vIndex)}>
                ADD
              </SdButton>
            </div>
          </SdCard>
        ))}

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
