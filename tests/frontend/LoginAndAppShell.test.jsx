import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import Login from '@/Pages/Auth/Login';
import Home from '@/Pages/Dashboard/Home';
import AppShell from '@/Layouts/AppShell';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), get: jest.fn() },
  useForm: (initial) => ({
    data: initial,
    setData: jest.fn(),
    post: jest.fn(),
    processing: false,
    errors: {},
  }),
  usePage: () => ({
    props: {
      auth: {
        user: global.__MOCK_USER__ || { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' },
      },
      navCounts: { pending_slips: 6, in_transit: 2 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
    },
    url: '/',
  }),
}));

describe('Lexora Overseas Login, Home & AppShell', () => {
  test('renders Option B login screen with Lexora Overseas branding, Logo.jpeg, GSAP floating text wrappers, no Milestone 1 text, and password toggle', () => {
    const { container } = render(<Login />);
    expect(screen.getByText('Lexora Overseas')).toBeInTheDocument();
    expect(screen.queryByText(/Stock Desk/i)).not.toBeInTheDocument();
    expect(screen.getByText(/Slips, stock and approvals in one place/i)).toBeInTheDocument();
    expect(screen.getByText(/Team Leaders: please use the mobile app/i)).toBeInTheDocument();
    expect(screen.queryByText(/Milestone 1/i)).not.toBeInTheDocument();

    const logos = screen.getAllByRole('img', { name: /Lexora Overseas/i });
    expect(logos[0]).toHaveAttribute('src', '/Images/Logo.jpeg');

    expect(container.querySelectorAll('[data-gsap="text-wrapper"]').length).toBeGreaterThanOrEqual(2);
    expect(container.querySelectorAll('[data-gsap="float-text"]').length).toBeGreaterThanOrEqual(1);

    const passwordInput = screen.getByPlaceholderText(/Your password/i);
    expect(passwordInput).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: /show/i }));
    expect(passwordInput).toHaveAttribute('type', 'text');
  });

  test('shows Lexora Overseas branding, Logo.jpeg and People & Places for SuperAdmin and hides People & Places for Admin', () => {
    global.__MOCK_USER__ = { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' };
    const { rerender } = render(<AppShell breadcrumb="START / HOME">Content</AppShell>);
    expect(screen.getByText('Lexora Overseas')).toBeInTheDocument();
    expect(screen.queryByText(/^Stock Desk$/i)).not.toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Lexora Overseas/i })).toHaveAttribute('src', '/Images/Logo.jpeg');
    expect(screen.getByText('PEOPLE & PLACES')).toBeInTheDocument();
    expect(screen.getByText('Roles & Permissions')).toBeInTheDocument();

    global.__MOCK_USER__ = { id: 2, name: 'Anil Rao', role: 'admin', role_label: 'Admin' };
    rerender(<AppShell breadcrumb="APPROVALS / APPROVAL INBOX">Content</AppShell>);
    expect(screen.queryByText('PEOPLE & PLACES')).not.toBeInTheDocument();
  });

  test('hides individual navbar items and hides entire section when every action in that section is denied', () => {
    global.__MOCK_USER__ = {
      id: 2,
      name: 'Anil Rao',
      role: 'admin',
      role_label: 'Admin',
      permissions: {
        see_home: true,
        approve_slips: false,
        approve_part: false,
        see_receipts: true,
        see_raw_stock: false,
        manage_raw_stock: false,
        see_stock_history: false,
        post_ledger_correction: false,
        see_mix_batches: false,
        see_transfers: false,
        see_products: false,
        manage_products: false,
        import_excel: false,
        see_parties: false,
        manage_parties: false,
        see_delivery_persons: false,
        manage_delivery_persons: false,
        see_users: true,
        manage_users: false,
        change_permissions: false,
        see_houses: false,
        manage_houses: false,
        see_departments: false,
        manage_departments: false,
        see_audit_logs: false,
      },
    };

    const { rerender } = render(<AppShell breadcrumb="STOCK / RECEIPTS">Content</AppShell>);

    // START visible (see_home = true)
    expect(screen.getByText('START')).toBeInTheDocument();
    expect(screen.getByText('Home')).toBeInTheDocument();

    // APPROVALS completely hidden (approve_slips = false & approve_part = false)
    expect(screen.queryByText('APPROVALS')).not.toBeInTheDocument();
    expect(screen.queryByText('Approval Inbox')).not.toBeInTheDocument();

    // STOCK section visible because Receipts is permitted, while denied items are hidden
    expect(screen.getByText('STOCK')).toBeInTheDocument();
    expect(screen.getByText('Receipts')).toBeInTheDocument();
    expect(screen.queryByText('Raw Stock')).not.toBeInTheDocument();
    expect(screen.queryByText('Stock History')).not.toBeInTheDocument();
    expect(screen.queryByText('Mix Batches')).not.toBeInTheDocument();
    expect(screen.queryByText('Transfers')).not.toBeInTheDocument();

    // MASTERS and HISTORY completely hidden because every action inside them is false
    expect(screen.queryByText('MASTERS')).not.toBeInTheDocument();
    expect(screen.queryByText('HISTORY')).not.toBeInTheDocument();

    // PEOPLE & PLACES shows only Users because see_users = true
    expect(screen.getByText('PEOPLE & PLACES')).toBeInTheDocument();
    expect(screen.getByText('Users')).toBeInTheDocument();
    expect(screen.queryByText('Roles & Permissions')).not.toBeInTheDocument();
    expect(screen.queryByText('Houses')).not.toBeInTheDocument();
    expect(screen.queryByText('Departments')).not.toBeInTheDocument();

    // When approve_part is enabled (even with approve_slips false), APPROVALS reappears
    global.__MOCK_USER__ = {
      ...global.__MOCK_USER__,
      permissions: { ...global.__MOCK_USER__.permissions, approve_part: true, see_home: false, see_receipts: false, see_users: false },
    };
    rerender(<AppShell breadcrumb="APPROVALS / APPROVAL INBOX">Content</AppShell>);
    expect(screen.getByText('APPROVALS')).toBeInTheDocument();
    expect(screen.getByText('Approval Inbox')).toBeInTheDocument();
    expect(screen.queryByText('START')).not.toBeInTheDocument();
    expect(screen.queryByText('STOCK')).not.toBeInTheDocument();
    expect(screen.queryByText('PEOPLE & PLACES')).not.toBeInTheDocument();
  });

  test('renders Home page with Lexora Overseas Logo.jpeg and GSAP text wrappers', () => {
    global.__MOCK_USER__ = { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' };
    const { container } = render(
      <Home
        metrics={{ waiting_for_approval: 3, oldest_days: 2, slips_today_count: 5, slips_today_weight: 300, raw_stock_weight: 4210, in_transit: 1 }}
        waitingForYou={[]}
        houseStock={[]}
        latestActivity={[]}
      />
    );

    const logos = screen.getAllByRole('img', { name: /Lexora Overseas/i });
    expect(logos.length).toBeGreaterThanOrEqual(1);
    expect(logos[0]).toHaveAttribute('src', '/Images/Logo.jpeg');
    expect(container.querySelectorAll('[data-gsap="text-wrapper"]').length).toBeGreaterThanOrEqual(1);
  });

  test('keeps desktop sidebar fixed to viewport while main page content scrolls', () => {
    global.__MOCK_USER__ = { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' };
    const { container } = render(<AppShell breadcrumb="PEOPLE & PLACES / ROLES & PERMISSIONS">Body</AppShell>);

    const aside = container.querySelector('aside');
    expect(aside).toHaveClass('lg:fixed', 'lg:inset-y-0', 'lg:left-0', 'lg:h-screen', 'lg:w-64');
    expect(aside.nextElementSibling).toHaveClass('lg:pl-64');
  });
});
