import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SdBadge, SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPagination, SdSearchInput, SdSelect } from '@/components/ui/SdComponents';

export default function Users({ users, filters = {}, departments = [], roles = [], canManage = true }) {
  const pageProps = usePage().props || {};
  const authUser = pageProps.auth?.user;
  const authUserId = authUser?.id;
  const authIsSuperAdmin = authUser?.role === 'super_admin';
  const errors = pageProps.errors || {};
  const [search, setSearch] = useState(filters.search || '');
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [resetTarget, setResetTarget] = useState(null);
  const [newPassword, setNewPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [resetProcessing, setResetProcessing] = useState(false);

  const applyFilter = (overrides) => {
    router.get('/people/users', { ...filters, search, ...overrides }, { preserveState: true, replace: true });
  };

  const handleToggleStatus = (u) => {
    router.patch(`/people/users/${u.id}/status`, { is_active: !u.is_active }, { preserveScroll: true });
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/people/users/${deleteTarget.id}`, {
      preserveScroll: true,
      onFinish: () => setDeleteTarget(null),
    });
  };

  const handleRestore = (u) => {
    router.post(`/people/users/${u.id}/restore`, {}, { preserveScroll: true });
  };

  const openResetModal = (u) => {
    setResetTarget(u);
    setNewPassword('');
    setShowPassword(false);
  };

  const closeResetModal = () => {
    setResetTarget(null);
    setNewPassword('');
    setShowPassword(false);
  };

  const handleResetPassword = (e) => {
    e.preventDefault();
    if (!resetTarget) return;
    router.post(`/people/users/${resetTarget.id}/reset-password`, { password: newPassword }, {
      preserveScroll: true,
      onStart: () => setResetProcessing(true),
      onFinish: () => setResetProcessing(false),
      onSuccess: () => closeResetModal(),
    });
  };

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / USERS">
      <Head title="Users" />
      <SdPageHeader
        title="Users"
        tag={authIsSuperAdmin ? 'SuperAdmin only' : 'Users'}
        subtitle="People who can sign in. Team Leaders use the mobile app."
        actions={
          canManage ? (
            <Link href="/people/users/create">
              <SdButton variant="saffron" size="md">+ ADD USER</SdButton>
            </Link>
          ) : null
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
        <SdSelect
          aria-label="Role filter"
          wrapperClassName="w-full"
          value={filters.role || ''}
          onChange={(e) => applyFilter({ role: e.target.value || null })}
        >
          <option value="">Role</option>
          {roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
        </SdSelect>
        <SdSelect
          aria-label="Department filter"
          wrapperClassName="w-full"
          value={filters.department_id || ''}
          onChange={(e) => applyFilter({ department_id: e.target.value || null })}
        >
          <option value="">Department</option>
          {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </SdSelect>
        <SdSelect
          aria-label="Status filter"
          wrapperClassName="w-full"
          value={filters.status || ''}
          onChange={(e) => applyFilter({ status: e.target.value || null })}
        >
          <option value="">Status</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="deleted">Deleted</option>
        </SdSelect>
      </div>

      <SdCard className="overflow-x-auto p-0">
        <table className="w-full text-left font-mono text-xs">
          <thead>
            <tr className="border-b-2 border-[#111916]/15 text-[11px] uppercase text-[#4B5E56]">
              <th className="whitespace-nowrap px-4 py-3">Name</th>
              <th className="whitespace-nowrap px-3 py-3">Login ID</th>
              <th className="whitespace-nowrap px-3 py-3">Role</th>
              <th className="whitespace-nowrap px-3 py-3">Department</th>
              <th className="whitespace-nowrap px-3 py-3">Houses</th>
              <th className="whitespace-nowrap px-3 py-3">Status</th>
              <th className="whitespace-nowrap px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#111916]/10">
            {(users?.data || []).map((u) => {
              const isSelf = Number(u.id) === Number(authUserId);
              const canMutateRow = canManage && (authIsSuperAdmin || u.role !== 'super_admin');
              const badgeTone = u.is_deleted ? 'blush' : u.is_active ? 'mint' : 'amber';
              const badgeLabel = u.is_deleted ? 'Deleted' : u.is_active ? 'Active' : 'Inactive';
              const actionBtnClass = 'whitespace-nowrap px-3 py-1 text-[11px]';

              return (
                <tr key={u.id} className="hover:bg-[#FAF7F0]">
                  <td className="whitespace-nowrap px-4 py-3 font-bold text-sm">{u.name}</td>
                  <td className="whitespace-nowrap px-3 py-3">{u.login_id}</td>
                  <td className="whitespace-nowrap px-3 py-3">
                    <div className="inline-flex flex-nowrap items-center gap-1.5">
                      <SdBadge tone="ice" className="whitespace-nowrap">{u.role_label}</SdBadge>
                      {u.platform_label === 'Mobile app' && (
                        <SdBadge tone="neutral" className="whitespace-nowrap">Mobile app</SdBadge>
                      )}
                    </div>
                  </td>
                  <td className="whitespace-nowrap px-3 py-3">{u.department_name}</td>
                  <td className="px-3 py-3">{u.houses_label}</td>
                  <td className="whitespace-nowrap px-3 py-3">
                    <SdBadge tone={badgeTone} className="whitespace-nowrap">{badgeLabel}</SdBadge>
                  </td>
                  <td className="whitespace-nowrap px-4 py-3 text-right">
                    <div className="inline-flex flex-nowrap items-center justify-end gap-1.5">
                      {!canMutateRow ? null : u.is_deleted ? (
                        <SdButton
                          type="button"
                          variant="emerald"
                          size="sm"
                          className={actionBtnClass}
                          onClick={() => handleRestore(u)}
                        >
                          RESTORE
                        </SdButton>
                      ) : (
                        <>
                          <SdButton
                            type="button"
                            variant={u.is_active ? 'white' : 'emerald'}
                            size="sm"
                            className={actionBtnClass}
                            disabled={isSelf}
                            title={isSelf ? 'You cannot deactivate your own account' : undefined}
                            onClick={() => handleToggleStatus(u)}
                          >
                            {u.is_active ? 'DEACTIVATE' : 'ACTIVATE'}
                          </SdButton>
                          <Link href={`/people/users/${u.id}/edit`}>
                            <SdButton variant="white" size="sm" className={actionBtnClass}>EDIT</SdButton>
                          </Link>
                          <SdButton
                            type="button"
                            variant="white"
                            size="sm"
                            className={actionBtnClass}
                            onClick={() => openResetModal(u)}
                          >
                            RESET PASSWORD
                          </SdButton>
                          <SdButton
                            type="button"
                            variant="crimson"
                            size="sm"
                            className={actionBtnClass}
                            disabled={isSelf}
                            title={isSelf ? 'You cannot delete your own account' : undefined}
                            onClick={() => setDeleteTarget(u)}
                          >
                            DELETE
                          </SdButton>
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </SdCard>

      <SdPagination paginator={users} />

      <SdModal open={Boolean(deleteTarget)} title="Delete User?" onClose={() => setDeleteTarget(null)}>
        {deleteTarget && (
          <div className="space-y-4 font-mono text-xs text-[#111916]">
            <p>
              Soft delete removes <strong>{deleteTarget.name}</strong> from sign-in and active users while keeping their stock, slip, and audit history. You can restore them anytime from <strong>Status: Deleted</strong>.
            </p>
            <div className="flex justify-end gap-2">
              <SdButton type="button" variant="white" size="sm" onClick={() => setDeleteTarget(null)}>
                CANCEL
              </SdButton>
              <SdButton type="button" variant="crimson" size="sm" onClick={handleConfirmDelete}>
                DELETE USER
              </SdButton>
            </div>
          </div>
        )}
      </SdModal>

      <SdModal open={Boolean(resetTarget)} title="Reset Password" onClose={closeResetModal}>
        {resetTarget && (
          <form onSubmit={handleResetPassword} className="space-y-4 font-mono text-xs text-[#111916]">
            <p className="text-[#4B5E56]">
              Set a new password for <strong className="text-[#111916]">{resetTarget.name}</strong> ({resetTarget.login_id}). Active sessions and mobile tokens will be signed out.
            </p>
            <div>
              <label htmlFor="reset-user-password" className="font-bold">
                New Password (min 8 characters) *
              </label>
              <div className="relative mt-1">
                <SdInput
                  id="reset-user-password"
                  type={showPassword ? 'text' : 'password'}
                  value={newPassword}
                  onChange={(e) => setNewPassword(e.target.value)}
                  minLength={8}
                  required
                  autoComplete="new-password"
                  className="pr-10"
                />
                <button
                  type="button"
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                  onClick={() => setShowPassword((prev) => !prev)}
                  className="absolute inset-y-0 right-2.5 flex items-center text-[#4B5E56] hover:text-[#111916]"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
              {errors.password && <p className="mt-1 text-[#D92D4B]">{errors.password}</p>}
            </div>
            <div className="flex justify-end gap-2">
              <SdButton type="button" variant="white" size="sm" onClick={closeResetModal}>
                CANCEL
              </SdButton>
              <SdButton type="submit" variant="saffron" size="sm" disabled={resetProcessing}>
                {resetProcessing ? 'SAVING...' : 'SAVE PASSWORD'}
              </SdButton>
            </div>
          </form>
        )}
      </SdModal>
    </AppShell>
  );
}
