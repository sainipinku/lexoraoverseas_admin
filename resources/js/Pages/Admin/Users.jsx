import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function Users({ users, filters = {}, departments = [], roles = [] }) {
  const [search, setSearch] = useState(filters.search || '');

  const applyFilter = (overrides) => {
    router.get('/people/users', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / USERS">
      <Head title="Users" />
      <SdPageHeader
        title="Users"
        tag="SuperAdmin only"
        subtitle="People who can sign in. Team Leaders use the mobile app."
        actions={
          <Link href="/people/users/create">
            <SdButton variant="saffron" size="md">+ ADD USER</SdButton>
          </Link>
        }
      />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <form onSubmit={(e) => { e.preventDefault(); applyFilter({ search }); }}>
          <SdSearchInput
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search name or login ID"
          />
        </form>
        <SdSelect wrapperClassName="w-full" value={filters.role || ''} onChange={(e) => applyFilter({ role: e.target.value || null })}>
          <option value="">Role</option>
          {roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
        </SdSelect>
        <SdSelect wrapperClassName="w-full" value={filters.department_id || ''} onChange={(e) => applyFilter({ department_id: e.target.value || null })}>
          <option value="">Department</option>
          {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </SdSelect>
        <SdSelect wrapperClassName="w-full" value={filters.status || ''} onChange={(e) => applyFilter({ status: e.target.value || null })}>
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </SdSelect>
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-sm">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
              <th className="px-5 py-3.5">Name</th>
              <th className="px-4 py-3.5">Login ID</th>
              <th className="px-4 py-3.5">Role</th>
              <th className="px-4 py-3.5">Department</th>
              <th className="px-4 py-3.5">Houses</th>
              <th className="px-4 py-3.5">Status</th>
              <th className="px-5 py-3.5 text-right" />
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(users?.data || []).map((u) => (
              <tr key={u.id} className="hover:bg-[#FAF7F0]">
                <td className="px-5 py-3.5 font-bold">{u.name}</td>
                <td className="px-4 py-3.5">{u.login_id}</td>
                <td className="px-4 py-3.5 space-x-1.5">
                  <SdBadge tone="ice">{u.role_label}</SdBadge>
                  {u.platform_label === 'Mobile app' && (
                    <SdBadge tone="neutral">Mobile app</SdBadge>
                  )}
                </td>
                <td className="px-4 py-3.5">{u.department_name}</td>
                <td className="px-4 py-3.5">{u.houses_label}</td>
                <td className="px-4 py-3.5">
                  <SdBadge tone={u.is_active ? 'mint' : 'blush'}>
                    {u.is_active ? 'Active' : 'Inactive'}
                  </SdBadge>
                </td>
                <td className="px-5 py-3.5 text-right">
                  <Link href={`/people/users/${u.id}/edit`}>
                    <SdButton variant="white" size="sm">EDIT</SdButton>
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={users} />
    </AppShell>
  );
}
