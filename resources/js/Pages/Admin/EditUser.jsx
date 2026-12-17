import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdInput, SdModal, SdPageHeader, SdPhoneInput, SdToggle } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function EditUser({ editUser = null, departments = [] }) {
  const isEditing = Boolean(editUser?.id);
  const pageProps = usePage().props || {};
  const errors = pageProps.errors || {};
  const authIsSuperAdmin = pageProps.auth?.user?.role === 'super_admin';

  const [form, setForm] = useState({
    name: editUser?.name || '',
    phone: editUser?.phone || '',
    email: editUser?.email || '',
    login_id: editUser?.login_id || '',
    password: '',
    role: editUser?.role || 'admin',
    department_id: editUser?.department_id || departments[0]?.id || '',
    house_ids: editUser?.house_ids || [],
    is_active: editUser?.is_active ?? true,
  });

  const [resetOpen, setResetOpen] = useState(false);
  const [newPassword, setNewPassword] = useState('');
  const [processing, setProcessing] = useState(false);

  const selectedCard = form.role === 'super_admin'
    ? 'super_admin'
    : form.role === 'admin'
      ? 'admin'
      : 'tl';

  const handleSubmit = (e) => {
    e.preventDefault();
    const opts = {
      onStart: () => setProcessing(true),
      onFinish: () => setProcessing(false),
    };
    if (isEditing) {
      router.put(`/people/users/${editUser.id}`, form, opts);
    } else {
      router.post('/people/users', form, opts);
    }
  };

  const handleResetPassword = (e) => {
    e.preventDefault();
    router.post(`/people/users/${editUser.id}/reset-password`, { password: newPassword }, {
      onSuccess: () => {
        setResetOpen(false);
        setNewPassword('');
      },
    });
  };

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / USERS">
      <Head title={isEditing ? `Edit User: ${editUser.name}` : 'Add User'} />
      <SdPageHeader
        title={isEditing ? `Edit User: ${editUser.name}` : 'Add User'}
        tag="SuperAdmin only"
        subtitle="Creates or changes one person."
      />

      <Link
        href="/people/users"
        className="sd-btn mb-5 flex w-full items-center justify-center bg-white py-2.5 text-xs font-bold text-[#111916]"
      >
        ← BACK
      </Link>

      <form onSubmit={handleSubmit} className="space-y-5">
        <SdCard className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 font-mono text-xs">
          <div>
            <label className="font-bold uppercase">Full name *</label>
            <SdInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required className="mt-1" />
            {errors.name && <p className="mt-1 text-[#D92D4B]">{errors.name}</p>}
          </div>
          <div>
            <label htmlFor="user-phone" className="font-bold uppercase">Phone</label>
            <SdPhoneInput
              id="user-phone"
              value={form.phone}
              onChangeValue={(phone) => setForm({ ...form, phone })}
              className="mt-1"
            />
            {errors.phone && <p className="mt-1 text-[#D92D4B]">{errors.phone}</p>}
          </div>
          <div>
            <label className="font-bold uppercase">Email</label>
            <SdInput type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="mt-1" />
            {errors.email && <p className="mt-1 text-[#D92D4B]">{errors.email}</p>}
          </div>
          <div>
            <label className="font-bold uppercase">Login ID *</label>
            <SdInput value={form.login_id} onChange={(e) => setForm({ ...form, login_id: e.target.value })} required className="mt-1" />
            {errors.login_id && <p className="mt-1 text-[#D92D4B]">{errors.login_id}</p>}
          </div>
          <div className="flex items-end">
            {isEditing ? (
              <SdButton type="button" variant="white" size="md" onClick={() => setResetOpen(true)} className="w-full">
                RESET PASSWORD
              </SdButton>
            ) : (
              <div className="w-full">
                <label className="font-bold uppercase">Password *</label>
                <SdInput type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required className="mt-1" />
              </div>
            )}
          </div>
          <div>
            <label htmlFor="account-status" className="font-bold uppercase">Account Status</label>
            <div className="mt-1">
              <SdToggle
                id="account-status"
                checked={form.is_active}
                onChange={(isActive) => setForm({ ...form, is_active: isActive })}
                onLabel="Active"
                offLabel="Inactive"
                className="w-full"
              />
            </div>
          </div>
        </SdCard>

        {/* Role Selector Cards */}
        <div className="grid gap-4 md:grid-cols-3">
          {[
            ...(authIsSuperAdmin
              ? [
                  {
                    key: 'super_admin',
                    roleValue: 'super_admin',
                    title: 'SUPERADMIN',
                    desc: 'Everything, including users and permissions.',
                  },
                ]
              : []),
            {
              key: 'admin',
              roleValue: 'admin',
              title: 'ADMIN',
              desc: 'Approves slips, manages products and masters, sees reports.',
            },
            {
              key: 'tl',
              roleValue: selectedCard === 'tl' ? form.role : 'bottom_tl',
              title: 'TEAM LEADER',
              desc: 'Works on the mobile app, on one floor.',
            },
          ].map((card) => {
            const isSelected = selectedCard === card.key;
            return (
              <button
                key={card.key}
                type="button"
                aria-pressed={isSelected}
                onClick={() => setForm({ ...form, role: card.roleValue })}
                className={cn(
                  'sd-card sd-card-lift sd-role-card cursor-pointer p-5 text-left',
                  isSelected && 'sd-role-card-active'
                )}
              >
                <div className="flex items-center justify-between gap-2">
                  <span className="font-mono text-sm font-extrabold">{card.title}</span>
                  {isSelected && (
                    <span className="inline-flex items-center gap-1.5 rounded-full border-[1.5px] border-[#111916] bg-[#F9AF17] px-2.5 py-0.5 font-mono text-[10px] font-extrabold uppercase text-[#111916]">
                      <span className="h-1.5 w-1.5 rounded-full bg-[#143A2E]" />
                      Selected
                    </span>
                  )}
                </div>
                <p className={cn('mt-1.5 font-mono text-xs', isSelected ? 'text-[#E2EFE9]' : 'text-[#4B5E56]')}>
                  {card.desc}
                </p>
              </button>
            );
          })}
        </div>

        {/* TL Role & Department */}
        {selectedCard === 'tl' && (
          <SdCard className="font-mono text-xs">
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="tl-role" className="font-bold uppercase">Team Leader Role</label>
                <select
                  id="tl-role"
                  value={form.role}
                  onChange={(e) => setForm({ ...form, role: e.target.value })}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  <option value="bottom_tl">Bottom TL</option>
                  <option value="top_tl">Top TL</option>
                  <option value="mid_tl">Mid TL</option>
                </select>
              </div>
              <div>
                <label htmlFor="tl-department" className="font-bold uppercase">Department</label>
                <select
                  id="tl-department"
                  value={form.department_id || ''}
                  onChange={(e) => setForm({ ...form, department_id: e.target.value })}
                  className="mt-1 w-full rounded-xl border-2 border-[#111916] bg-white p-2"
                >
                  {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                </select>
              </div>
            </div>
          </SdCard>
        )}

        <div className="flex items-center gap-3">
          <Link href="/people/users">
            <SdButton type="button" variant="white" size="md">CANCEL</SdButton>
          </Link>
          <SdButton type="submit" variant="emerald" size="md" disabled={processing}>
            {processing ? 'SAVING...' : 'SAVE USER'}
          </SdButton>
        </div>
      </form>

      <SdModal open={resetOpen} title="Reset Password" onClose={() => setResetOpen(false)}>
        <form onSubmit={handleResetPassword} className="space-y-3 font-mono text-xs">
          <div>
            <label className="font-bold">New Password (min 8 characters) *</label>
            <SdInput
              type="password"
              value={newPassword}
              onChange={(e) => setNewPassword(e.target.value)}
              minLength={8}
              required
              className="mt-1"
            />
          </div>
          <div className="flex justify-end gap-2">
            <SdButton type="button" variant="white" size="sm" onClick={() => setResetOpen(false)}>CANCEL</SdButton>
            <SdButton type="submit" variant="saffron" size="sm">SAVE PASSWORD</SdButton>
          </div>
        </form>
      </SdModal>
    </AppShell>
  );
}
