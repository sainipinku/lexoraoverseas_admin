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
});
