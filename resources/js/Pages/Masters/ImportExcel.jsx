import React from 'react';
import { Head } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdPageHeader } from '@/components/ui/SdComponents';
import ProductImportWizard from '@/components/masters/ProductImportWizard';

export default function ImportExcel({ batch = null, houses = [], departments = [] }) {
  return (
    <AppShell breadcrumb="MASTERS / PRODUCTS & VARIANTS">
      <Head title="Import Excel" />
      <SdPageHeader
        title="Import Excel"
        tag="Masters"
        subtitle="Add or update many products at once."
      />

      <ProductImportWizard
        initialBatch={batch}
        houses={houses}
        departments={departments}
        mode="page"
      />
    </AppShell>
  );
}
