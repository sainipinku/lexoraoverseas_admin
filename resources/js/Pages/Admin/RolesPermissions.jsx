import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { SdButton, SdCard, SdPageHeader, SdSelect } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function RolesPermissions({
  permissions = [],
  roles = [],
  roleMatrix = {},
  users = [],
  houses = [],
  userOverrides = {},
  houseOverrides = {},
}) {
  const [tab, setTab] = useState('role'); // role | person | house
  const [draftRoleMatrix, setDraftRoleMatrix] = useState(roleMatrix);
  const [dirty, setDirty] = useState(false);
  const [wiggleKey, setWiggleKey] = useState(null);

  const [selectedUserId, setSelectedUserId] = useState(users[0]?.id || '');
  const [draftUserOverrides, setDraftUserOverrides] = useState(userOverrides);

  const [selectedHouseId, setSelectedHouseId] = useState(houses[0]?.id || '');
  const [draftHouseOverrides, setDraftHouseOverrides] = useState(houseOverrides);

  useEffect(() => {
    if (!dirty) {
      setDraftRoleMatrix(roleMatrix);
      setDraftUserOverrides(userOverrides);
      setDraftHouseOverrides(houseOverrides);
    }
  }, [roleMatrix, userOverrides, houseOverrides, dirty]);

  const toggleRoleCell = (roleKey, perm) => {
    if (roleKey === 'super_admin') return;
    if (perm.is_locked_for_non_super_admin) {
      setWiggleKey(`${roleKey}-${perm.id}`);
      setTimeout(() => setWiggleKey(null), 350);
      return;
    }

    setDraftRoleMatrix((prev) => ({
      ...prev,
      [roleKey]: {
        ...(prev[roleKey] || {}),
        [perm.id]: !prev[roleKey]?.[perm.id],
      },
    }));
    setDirty(true);
  };

  const handleSave = () => {
    if (tab === 'role') {
      const updates = [];
      roles.forEach((r) => {
        permissions.forEach((p) => {
          updates.push({
            role: r.key,
            permission_id: p.id,
            allowed: Boolean(draftRoleMatrix[r.key]?.[p.id]),
          });
        });
      });
      router.put('/people/permissions/role', { updates }, {
        onSuccess: () => setDirty(false),
      });
      return;
    }

    if (tab === 'person' && selectedUserId) {
      const userMap = draftUserOverrides[selectedUserId] || {};
      const overrides = permissions.map((p) => ({
        permission_id: p.id,
        allowed: userMap[p.id] === undefined ? null : Boolean(userMap[p.id]),
      }));
      router.put('/people/permissions/user', { user_id: Number(selectedUserId), overrides }, {
        onSuccess: () => setDirty(false),
      });
      return;
    }

    if (tab === 'house' && selectedHouseId) {
      const houseMap = draftHouseOverrides[selectedHouseId] || {};
      const overrides = [];
      roles.forEach((r) => {
        permissions.forEach((p) => {
          const val = houseMap[r.key]?.[p.id];
          overrides.push({
            role: r.key,
            permission_id: p.id,
            allowed: val === undefined ? null : Boolean(val),
          });
        });
      });
      router.put('/people/permissions/house', { house_id: Number(selectedHouseId), overrides }, {
        onSuccess: () => setDirty(false),
      });
    }
  };

  const handleUndo = () => {
    setDraftRoleMatrix(roleMatrix);
    setDraftUserOverrides(userOverrides);
    setDraftHouseOverrides(houseOverrides);
    setDirty(false);
  };

  return (
    <AppShell breadcrumb="PEOPLE & PLACES / ROLES & PERMISSIONS">
      <Head title="Roles & Permissions" />
      <SdPageHeader
        title="Roles & Permissions"
        tag="SuperAdmin only"
        subtitle="Tick what each role can do. You can also set one person or one house."
      />

      <div className="mb-5 flex flex-wrap gap-2">
        {[
          { key: 'role', label: 'By role' },
          { key: 'person', label: 'By person' },
          { key: 'house', label: 'By house' },
        ].map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => setTab(t.key)}
            className={cn(
              'rounded-full border-2 border-[#111916] px-4 py-1.5 text-xs font-bold',
              tab === t.key ? 'bg-[#111916] text-white' : 'bg-white text-[#111916]'
            )}
          >
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'role' && (
        <SdCard className="overflow-x-auto p-0">
          <table className="w-full text-left font-mono text-sm">
            <thead>
              <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
                <th className="px-5 py-3.5">What they can do</th>
                {roles.map((r) => (
                  <th key={r.key} className="px-4 py-3.5">{r.label}</th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-[#111916]/10">
              {permissions.map((perm, idx) => {
                const showSection = perm.section && (idx === 0 || permissions[idx - 1]?.section !== perm.section);
                return (
                  <React.Fragment key={perm.id}>
                    {showSection && (
                      <tr className="bg-[#FAF7F0]">
                        <td colSpan={roles.length + 1} className="px-5 py-2 text-[11px] font-extrabold uppercase tracking-wider text-[#143A2E]">
                          {perm.section}
                        </td>
                      </tr>
                    )}
                    <tr>
                      <td className="px-5 py-3.5 font-semibold text-[#111916]">{perm.label}</td>
                      {roles.map((role) => {
                        const isLockedAdmin = role.key === 'admin' && perm.is_locked_for_non_super_admin;
                        const isLockedTl = role.key !== 'super_admin' && role.key !== 'admin' && perm.is_locked_for_non_super_admin;
                        const checked = Boolean(draftRoleMatrix[role.key]?.[perm.id]);

                        return (
                          <td key={role.key} className="px-4 py-3.5">
                            {isLockedAdmin ? (
                              <button
                                type="button"
                                onClick={() => toggleRoleCell(role.key, perm)}
                                className={cn(
                                  'font-mono text-xs font-semibold text-[#4B5E56]',
                                  wiggleKey === `${role.key}-${perm.id}` && 'sd-wiggle text-[#D92D4B]'
                                )}
                              >
                                Locked
                              </button>
                            ) : (
                              <input
                                type="checkbox"
                                checked={checked}
                                disabled={role.key === 'super_admin' || isLockedTl}
                                onChange={() => toggleRoleCell(role.key, perm)}
                                className="h-4 w-4 accent-[#143A2E]"
                              />
                            )}
                          </td>
                        );
                      })}
                    </tr>
                  </React.Fragment>
                );
              })}
            </tbody>
          </table>
        </SdCard>
      )}

      {tab === 'person' && (
        <div className="space-y-4">
          <SdSelect value={selectedUserId} onChange={(e) => setSelectedUserId(e.target.value)}>
            {users.map((u) => (
              <option key={u.id} value={u.id}>{u.name} ({u.role_label})</option>
            ))}
          </SdSelect>

          <SdCard className="p-0 overflow-x-auto">
            <table className="w-full text-left font-mono text-sm">
              <thead>
                <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
                  <th className="px-5 py-3.5">Permission</th>
                  <th className="px-5 py-3.5">Override</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#111916]/10">
                {permissions.map((perm, idx) => {
                  const val = draftUserOverrides[selectedUserId]?.[perm.id];
                  const showSection = perm.section && (idx === 0 || permissions[idx - 1]?.section !== perm.section);
                  return (
                    <React.Fragment key={perm.id}>
                      {showSection && (
                        <tr className="bg-[#FAF7F0]">
                          <td colSpan={2} className="px-5 py-2 text-[11px] font-extrabold uppercase tracking-wider text-[#143A2E]">
                            {perm.section}
                          </td>
                        </tr>
                      )}
                      <tr>
                        <td className="px-5 py-3 font-semibold text-[#111916]">{perm.label}</td>
                        <td className="px-5 py-3">
                          <select
                            value={val === undefined ? 'inherit' : val ? 'allow' : 'deny'}
                            disabled={perm.is_locked_for_non_super_admin}
                            onChange={(e) => {
                              const next = e.target.value === 'inherit' ? undefined : e.target.value === 'allow';
                              setDraftUserOverrides((prev) => ({
                                ...prev,
                                [selectedUserId]: { ...(prev[selectedUserId] || {}), [perm.id]: next },
                              }));
                              setDirty(true);
                            }}
                            className="rounded-full border-[1.5px] border-[#111916] bg-white px-3 py-1 text-xs"
                          >
                            <option value="inherit">Inherit from Role</option>
                            <option value="allow">Allow</option>
                            <option value="deny">Deny</option>
                          </select>
                        </td>
                      </tr>
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </SdCard>
        </div>
      )}

      {tab === 'house' && (
        <div className="space-y-4">
          <SdSelect value={selectedHouseId} onChange={(e) => setSelectedHouseId(e.target.value)}>
            {houses.map((h) => (
              <option key={h.id} value={h.id}>{h.name}</option>
            ))}
          </SdSelect>

          <SdCard className="overflow-x-auto p-0">
            <table className="w-full text-left font-mono text-sm">
              <thead>
                <tr className="border-b-2 border-[#111916]/15 text-xs uppercase text-[#4B5E56]">
                  <th className="px-5 py-3.5">Permission</th>
                  {roles.filter((r) => r.key !== 'super_admin').map((r) => (
                    <th key={r.key} className="px-4 py-3.5">{r.label}</th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-[#111916]/10">
                {permissions.map((perm, idx) => {
                  const showSection = perm.section && (idx === 0 || permissions[idx - 1]?.section !== perm.section);
                  return (
                    <React.Fragment key={perm.id}>
                      {showSection && (
                        <tr className="bg-[#FAF7F0]">
                          <td colSpan={roles.length} className="px-5 py-2 text-[11px] font-extrabold uppercase tracking-wider text-[#143A2E]">
                            {perm.section}
                          </td>
                        </tr>
                      )}
                      <tr>
                        <td className="px-5 py-3 font-semibold text-[#111916]">{perm.label}</td>
                        {roles.filter((r) => r.key !== 'super_admin').map((r) => {
                          const val = draftHouseOverrides[selectedHouseId]?.[r.key]?.[perm.id];
                          return (
                            <td key={r.key} className="px-4 py-3">
                              <select
                                value={val === undefined ? 'inherit' : val ? 'allow' : 'deny'}
                                disabled={perm.is_locked_for_non_super_admin}
                                onChange={(e) => {
                                  const next = e.target.value === 'inherit' ? undefined : e.target.value === 'allow';
                                  setDraftHouseOverrides((prev) => ({
                                    ...prev,
                                    [selectedHouseId]: {
                                      ...(prev[selectedHouseId] || {}),
                                      [r.key]: { ...(prev[selectedHouseId]?.[r.key] || {}), [perm.id]: next },
                                    },
                                  }));
                                  setDirty(true);
                                }}
                                className="rounded-full border-[1.5px] border-[#111916] bg-white px-2.5 py-1 text-xs"
                              >
                                <option value="inherit">Role</option>
                                <option value="allow">Allow</option>
                                <option value="deny">Deny</option>
                              </select>
                            </td>
                          );
                        })}
                      </tr>
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </SdCard>
        </div>
      )}

      {/* Unsaved Changes Bar */}
      <SdCard className="mt-5 flex flex-wrap items-center justify-between gap-4">
        <span className="font-mono text-sm text-[#4B5E56]">
          {dirty ? 'You have changes that are not saved' : 'All permission changes are saved.'}
        </span>
        <div className="flex gap-2.5">
          <SdButton type="button" variant="white" size="md" disabled={!dirty} onClick={handleUndo}>
            UNDO
          </SdButton>
          <SdButton type="button" variant="emerald" size="md" disabled={!dirty} onClick={handleSave}>
            SAVE CHANGES
          </SdButton>
        </div>
      </SdCard>
    </AppShell>
  );
}
