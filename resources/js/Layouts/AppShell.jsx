import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { SdSelect } from '@/components/ui/SdComponents';
import { cn } from '@/lib/utils';

export default function AppShell({ breadcrumb = 'START / HOME', children }) {
  const { props, url } = usePage();
  const user = props?.auth?.user;
  const houses = props?.houses || [];
  const selectedHouseId = props?.selectedHouseId || '';
  const navCounts = props?.navCounts || { pending_slips: 0, in_transit: 0 };
  const flash = props?.flash || {};
  const isSuperAdmin = user?.role === 'super_admin';

  const sections = [
    {
      heading: 'START',
      items: [{ label: 'Home', href: '/', match: (u) => u === '/' }],
    },
    {
      heading: 'APPROVALS',
      items: [
        {
          label: 'Approval Inbox',
          href: '/approvals',
          badge: navCounts.pending_slips > 0 ? navCounts.pending_slips : null,
          match: (u) => u.startsWith('/approvals'),
        },
      ],
    },
    {
      heading: 'STOCK',
      items: [
        { label: 'Receipts', href: '/stock/receipts', match: (u) => u.startsWith('/stock/receipts') },
        { label: 'Raw Stock', href: '/stock/raw', match: (u) => u.startsWith('/stock/raw') },
        { label: 'Stock History', href: '/stock/history', match: (u) => u.startsWith('/stock/history') },
        { label: 'Mix Batches', href: '/stock/mix-batches', match: (u) => u.startsWith('/stock/mix-batches') },
        {
          label: 'Transfers',
          href: '/stock/transfers',
          badge: navCounts.in_transit > 0 ? navCounts.in_transit : null,
          match: (u) => u.startsWith('/stock/transfers'),
        },
      ],
    },
    {
      heading: 'MASTERS',
      items: [
        { label: 'Products & Variants', href: '/masters/products', match: (u) => u.startsWith('/masters/products') },
        { label: 'Clients & Suppliers', href: '/masters/parties', match: (u) => u.startsWith('/masters/parties') },
        { label: 'Delivery Persons', href: '/masters/delivery-persons', match: (u) => u.startsWith('/masters/delivery-persons') },
      ],
    },
    ...(isSuperAdmin
      ? [
          {
            heading: 'PEOPLE & PLACES',
            items: [
              { label: 'Users', href: '/people/users', match: (u) => u.startsWith('/people/users') },
              { label: 'Roles & Permissions', href: '/people/permissions', match: (u) => u.startsWith('/people/permissions') },
              { label: 'Houses', href: '/people/houses', match: (u) => u.startsWith('/people/houses') },
              { label: 'Departments', href: '/people/departments', match: (u) => u.startsWith('/people/departments') },
            ],
          },
        ]
      : []),
    {
      heading: 'HISTORY',
      items: [{ label: 'Who Did What', href: '/history', match: (u) => u.startsWith('/history') }],
    },
  ];

  const handleHouseChange = (e) => {
    const val = e.target.value;
    router.post('/house-filter', { house_id: val ? Number(val) : null }, { preserveScroll: true });
  };

  const handleLogout = () => {
    router.post('/logout');
  };

  return (
    <div className="min-h-screen bg-[#F7F4EE] text-[#111916] lg:flex">
      {/* Forest Green Sidebar */}
      <aside className="flex w-full shrink-0 flex-col bg-[#143A2E] px-4 py-5 text-white lg:w-64 lg:min-h-screen">
        <div className="flex items-center gap-3 px-1">
          <div className="h-10 w-10 shrink-0 overflow-hidden rounded-xl border-2 border-[#F9AF17] bg-white shadow-sm">
            <img
              src="/Images/Logo.jpeg"
              alt="Lexora Overseas Logo"
              className="h-full w-full object-cover"
            />
          </div>
          <span className="text-base font-extrabold leading-tight tracking-tight">Lexora Overseas</span>
        </div>

        <div className="mt-4 rounded-xl border border-white/15 bg-[#0E2C23] p-3">
          <div className="text-sm font-semibold text-white">{user?.name || 'Admin User'}</div>
          <span
            className={cn(
              'mt-1.5 inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold',
              isSuperAdmin ? 'bg-[#D6BCFA] text-[#2D1B4E]' : 'bg-[#F9AF17] text-[#111916]'
            )}
          >
            {user?.role_label || 'Admin'}
          </span>
        </div>

        <nav className="mt-5 flex-1 space-y-5 overflow-y-auto">
          {sections.map((section) => (
            <div key={section.heading}>
              <div className="px-2 font-mono text-[11px] font-semibold tracking-wider text-white/55">
                {section.heading}
              </div>
              <div className="mt-1.5 space-y-1">
                {section.items.map((item) => {
                  const active = item.match(url || '/');
                  return (
                    <Link
                      key={item.href}
                      href={item.href}
                      className={cn(
                        'flex items-center justify-between rounded-full px-3.5 py-2 text-sm font-semibold transition-colors',
                        active
                          ? 'bg-[#F9AF17] font-bold text-[#111916]'
                          : 'text-white/90 hover:bg-white/10'
                      )}
                    >
                      <span>{item.label}</span>
                      {item.badge != null && (
                        <span
                          className={cn(
                            'rounded-full px-2 py-0.5 font-mono text-[11px] font-bold',
                            active ? 'bg-[#111916] text-white' : 'bg-[#F9AF17] text-[#111916]'
                          )}
                        >
                          {item.badge}
                        </span>
                      )}
                    </Link>
                  );
                })}
              </div>
            </div>
          ))}
        </nav>
      </aside>

      {/* Main Content */}
      <div className="flex-1 px-4 py-5 sm:px-8 lg:px-10">
        {/* Top Breadcrumb & Controls */}
        <header className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <span className="inline-flex items-center rounded-full border-[1.75px] border-[#111916] bg-[#FFF8E6] px-4 py-1.5 font-mono text-xs font-bold tracking-wider text-[#111916]">
            {breadcrumb}
          </span>

          <div className="flex flex-wrap items-center gap-3">
            <SdSelect
              aria-label="House filter"
              value={selectedHouseId}
              onChange={handleHouseChange}
              className="h-9 pl-4 pr-9"
            >
              <option value="">All houses</option>
              {houses.map((h) => (
                <option key={h.id} value={h.id}>
                  {h.name}
                </option>
              ))}
            </SdSelect>

            <span className="font-mono text-xs font-semibold text-[#111916]">
              {user?.name}
            </span>

            <button
              type="button"
              onClick={handleLogout}
              className="sd-btn bg-white px-4 py-1.5 text-xs font-bold text-[#111916]"
            >
              LOG OUT
            </button>
          </div>
        </header>

        {flash.success && (
          <div className="mb-4 rounded-xl border-2 border-[#111916] bg-[#DCF8E9] px-4 py-2.5 text-sm font-semibold text-[#145335]">
            {flash.success}
          </div>
        )}
        {flash.error && (
          <div className="mb-4 rounded-xl border-2 border-[#111916] bg-[#FDE4E8] px-4 py-2.5 text-sm font-semibold text-[#8F1D33]">
            {flash.error}
          </div>
        )}

        <main>{children}</main>
      </div>
    </div>
  );
}
