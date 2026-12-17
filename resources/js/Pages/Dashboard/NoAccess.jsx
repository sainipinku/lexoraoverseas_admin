import React from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdPageHeader } from '@/components/ui/SdComponents';

export default function NoAccess() {
  return (
    <AppShell breadcrumb="ACCOUNT / ACCESS">
      <Head title="No Panels Enabled" />
      <SdPageHeader
        title="No Panels Enabled"
        tag="Restricted"
        subtitle="Your account currently has no web actions enabled."
      />

      <SdCard className="max-w-xl space-y-4 font-mono text-xs text-[#111916]">
        <p className="text-sm font-semibold">
          Please contact your SuperAdmin to enable at least one section in Roles & Permissions.
        </p>
        <div>
          <SdButton type="button" variant="white" size="sm" onClick={() => router.post('/logout')}>
            LOG OUT
          </SdButton>
        </div>
      </SdCard>
    </AppShell>
  );
}
