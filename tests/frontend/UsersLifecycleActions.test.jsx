import React from 'react';
import { render, screen, fireEvent, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import Users from '@/Pages/Admin/Users';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), patch: jest.fn(), delete: jest.fn(), get: jest.fn() },
  usePage: () => ({
    props: {
      auth: { user: { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' } },
      navCounts: { pending_slips: 0, in_transit: 0 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
      errors: {},
    },
    url: '/people/users',
  }),
}));

describe('Users table activate, deactivate, soft delete and restore actions', () => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  const sampleUsers = {
    data: [
      {
        id: 1,
        name: 'Neha Joshi',
        login_id: 'neha.joshi',
        role: 'super_admin',
        role_label: 'SuperAdmin',
        platform_label: 'Web',
        department_name: 'All',
        houses_label: 'All houses',
        is_active: true,
        is_deleted: false,
      },
      {
        id: 2,
        name: 'Anil Rao',
        login_id: 'anil.rao',
        role: 'admin',
        role_label: 'Admin',
        platform_label: 'Web',
        department_name: 'All',
        houses_label: 'All houses',
        is_active: true,
        is_deleted: false,
      },
      {
        id: 3,
        name: 'Ramesh Meena',
        login_id: 'ramesh.m',
        role: 'bottom_tl',
        role_label: 'Bottom TL',
        platform_label: 'Mobile app',
        department_name: 'Bottom Floor',
        houses_label: 'Main House',
        is_active: false,
        is_deleted: false,
      },
    ],
    links: [],
    total: 3,
    from: 1,
    to: 3,
  };

  test('Status filter includes Deleted option and rows show Deactivate, Activate and soft Delete controls with self protection', () => {
    render(<Users users={sampleUsers} filters={{}} departments={[]} roles={[]} />);

    const statusSelect = screen.getByRole('combobox', { name: /Status filter/i });
    const statusOptions = Array.from(statusSelect.querySelectorAll('option')).map((o) => o.value);
    expect(statusOptions).toEqual(['', 'active', 'inactive', 'deleted']);

    const table = screen.getByRole('table');
    const selfRow = within(table).getByText('Neha Joshi').closest('tr');
    expect(within(selfRow).getByRole('button', { name: /DEACTIVATE/i })).toBeDisabled();
    expect(within(selfRow).getByRole('button', { name: /DELETE/i })).toBeDisabled();

    // Active Admin row -> Deactivate calls PATCH /people/users/2/status with is_active: false
    const adminRow = within(table).getByText('Anil Rao').closest('tr');
    fireEvent.click(within(adminRow).getByRole('button', { name: /DEACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/users/2/status',
      { is_active: false },
      expect.objectContaining({ preserveScroll: true })
    );

    // Inactive TL row -> Activate calls PATCH /people/users/3/status with is_active: true
    const tlRow = screen.getByText('Ramesh Meena').closest('tr');
    fireEvent.click(within(tlRow).getByRole('button', { name: /ACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/users/3/status',
      { is_active: true },
      expect.objectContaining({ preserveScroll: true })
    );

    // Clicking DELETE opens confirmation modal, confirming calls DELETE /people/users/2
    fireEvent.click(within(adminRow).getByRole('button', { name: /DELETE/i }));
    expect(screen.getByText(/Delete User\?/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /DELETE USER/i }));
    expect(router.delete).toHaveBeenCalledWith(
      '/people/users/2',
      expect.objectContaining({ preserveScroll: true })
    );
  });

  test('Deleted status view renders Deleted badge and Restore button', () => {
    const deletedUsers = {
      data: [
        {
          id: 4,
          name: 'Deleted Person',
          login_id: 'del.user',
          role: 'admin',
          role_label: 'Admin',
          platform_label: 'Web',
          department_name: 'All',
          houses_label: 'All houses',
          is_active: false,
          is_deleted: true,
        },
      ],
      links: [],
      total: 1,
      from: 1,
      to: 1,
    };

    render(<Users users={deletedUsers} filters={{ status: 'deleted' }} departments={[]} roles={[]} />);

    const row = screen.getByText('Deleted Person').closest('tr');
    expect(within(row).getByText('Deleted')).toBeInTheDocument();
    expect(within(row).queryByRole('button', { name: /RESET PASSWORD/i })).not.toBeInTheDocument();

    fireEvent.click(within(row).getByRole('button', { name: /RESTORE/i }));
    expect(router.post).toHaveBeenCalledWith(
      '/people/users/4/restore',
      {},
      expect.objectContaining({ preserveScroll: true })
    );
  });

  test('row action buttons and badges align cleanly on a single line without wrapping', () => {
    render(<Users users={sampleUsers} filters={{}} departments={[]} roles={[]} />);

    const table = screen.getByRole('table');
    const tlRow = within(table).getByText('Ramesh Meena').closest('tr');
    const actionsCell = tlRow.querySelector('td:last-child');
    const actionsRow = actionsCell.firstElementChild;

    expect(actionsCell).toHaveClass('whitespace-nowrap');
    expect(actionsRow).toHaveClass('inline-flex', 'flex-nowrap', 'items-center', 'justify-end');
    expect(actionsRow).not.toHaveClass('flex-wrap');

    const buttons = within(actionsCell).getAllByRole('button');
    expect(buttons).toHaveLength(4);
    buttons.forEach((btn) => {
      expect(btn).toHaveClass('whitespace-nowrap');
    });
  });

  test('Reset Password button opens modal and submits new password for target user', () => {
    render(<Users users={sampleUsers} filters={{}} departments={[]} roles={[]} />);

    const table = screen.getByRole('table');
    const adminRow = within(table).getByText('Anil Rao').closest('tr');

    fireEvent.click(within(adminRow).getByRole('button', { name: /RESET PASSWORD/i }));

    expect(screen.getByRole('heading', { name: /Reset Password/i })).toBeInTheDocument();
    expect(screen.getByText(/Set a new password for/i)).toHaveTextContent('Anil Rao (anil.rao)');

    const passwordInput = screen.getByLabelText(/New Password/i);
    expect(passwordInput).toHaveAttribute('type', 'password');
    expect(passwordInput).toHaveAttribute('minLength', '8');
    expect(passwordInput).toBeRequired();

    fireEvent.click(screen.getByRole('button', { name: /Show password/i }));
    expect(passwordInput).toHaveAttribute('type', 'text');

    fireEvent.change(passwordInput, { target: { value: 'StrongPass99' } });
    fireEvent.click(screen.getByRole('button', { name: /SAVE PASSWORD/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/people/users/2/reset-password',
      { password: 'StrongPass99' },
      expect.objectContaining({
        preserveScroll: true,
        onSuccess: expect.any(Function),
      })
    );
  });

  test('Reset Password modal cancels cleanly without submitting and is hidden for deleted users', () => {
    render(<Users users={sampleUsers} filters={{}} departments={[]} roles={[]} />);

    const table = screen.getByRole('table');
    const selfRow = within(table).getByText('Neha Joshi').closest('tr');
    const resetBtn = within(selfRow).getByRole('button', { name: /RESET PASSWORD/i });
    expect(resetBtn).not.toBeDisabled();

    fireEvent.click(resetBtn);
    expect(screen.getByRole('heading', { name: /Reset Password/i })).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/New Password/i), { target: { value: 'TempPass123' } });
    fireEvent.click(screen.getByRole('button', { name: /CANCEL/i }));

    expect(screen.queryByRole('heading', { name: /Reset Password/i })).not.toBeInTheDocument();
    expect(router.post).not.toHaveBeenCalled();
  });

  test('hides + ADD USER and row management buttons when canManage is false', () => {
    render(<Users users={sampleUsers} filters={{}} departments={[]} roles={[]} canManage={false} />);

    expect(screen.queryByRole('button', { name: /\+ ADD USER/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /DEACTIVATE/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /EDIT/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /RESET PASSWORD/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /DELETE/i })).not.toBeInTheDocument();
  });
});
