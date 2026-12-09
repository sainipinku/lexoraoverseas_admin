import React from 'react';
import { render, screen, fireEvent, within, act } from '@testing-library/react';
import { router } from '@inertiajs/react';
import Departments from '@/Pages/Admin/Departments';
import Houses from '@/Pages/Admin/Houses';
import { SdAlert } from '@/components/ui/SdComponents';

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
      flash: global.__MOCK_FLASH__ || {},
      errors: global.__MOCK_ERRORS__ || {},
    },
    url: '/people/departments',
  }),
}));

describe('Departments deactivate, activate, soft delete and restore actions', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    global.__MOCK_ERRORS__ = {};
    global.__MOCK_FLASH__ = {};
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  const sampleDepartments = [
    { id: 1, name: 'Bottom Floor', code: 'bottom_floor', description: '', tls_count: 2, is_active: true, is_deleted: false },
    { id: 2, name: 'Top Floor', code: 'top_floor', description: '', tls_count: 0, is_active: true, is_deleted: false },
    { id: 3, name: 'Mid Floor', code: 'mid_floor', description: '', tls_count: 0, is_active: false, is_deleted: false },
  ];

  test('hides DELETED DEPARTMENTS button when deletedCount is 0 and shows/navigates when deletedCount > 0', () => {
    const { rerender } = render(
      <Departments
        departments={sampleDepartments}
        teamLeaders={[]}
        houses={[{ id: 1, name: 'Main House' }]}
        deletedCount={0}
        filters={{}}
      />
    );
    expect(screen.queryByRole('button', { name: /DELETED DEPARTMENTS/i })).not.toBeInTheDocument();

    rerender(
      <Departments
        departments={sampleDepartments}
        teamLeaders={[]}
        houses={[{ id: 1, name: 'Main House' }]}
        deletedCount={2}
        filters={{}}
      />
    );
    fireEvent.click(screen.getByRole('button', { name: /DELETED DEPARTMENTS/i }));
    expect(router.get).toHaveBeenCalledWith(
      '/people/departments',
      { status: 'deleted' },
      expect.objectContaining({ preserveState: true, replace: true })
    );

    // ALL DEPARTMENTS remains available while in ?status=deleted even if deletedCount reaches 0
    rerender(
      <Departments
        departments={[]}
        teamLeaders={[]}
        houses={[{ id: 1, name: 'Main House' }]}
        deletedCount={0}
        filters={{ status: 'deleted' }}
      />
    );
    fireEvent.click(screen.getByRole('button', { name: /ALL DEPARTMENTS/i }));
    expect(router.get).toHaveBeenCalledWith(
      '/people/departments',
      { status: null },
      expect.objectContaining({ preserveState: true, replace: true })
    );
  });

  test('renders status filter including Deleted and single-line Deactivate, Activate, Edit and Delete buttons', () => {
    render(
      <Departments
        departments={sampleDepartments}
        teamLeaders={[]}
        houses={[{ id: 1, name: 'Main House' }]}
        filters={{}}
      />
    );

    const statusSelect = screen.getByRole('combobox', { name: /Department status filter/i });
    const statusOptions = Array.from(statusSelect.querySelectorAll('option')).map((o) => o.value);
    expect(statusOptions).toEqual(['', 'active', 'inactive', 'deleted']);

    fireEvent.change(statusSelect, { target: { value: 'deleted' } });
    expect(router.get).toHaveBeenCalledWith(
      '/people/departments',
      { status: 'deleted' },
      expect.objectContaining({ preserveState: true, replace: true })
    );

    const topRow = screen.getByText(/Top Floor/i).closest('[data-dept-row]');
    expect(within(topRow).getByText('Active')).toBeInTheDocument();
    const btnGroup = within(topRow).getByRole('button', { name: /DEACTIVATE/i }).parentElement;
    expect(btnGroup).toHaveClass('inline-flex', 'flex-nowrap');

    fireEvent.click(within(topRow).getByRole('button', { name: /DEACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/departments/2/status',
      { is_active: false },
      expect.objectContaining({ preserveScroll: true })
    );

    const midRow = screen.getByText(/Mid Floor/i).closest('[data-dept-row]');
    expect(within(midRow).getByText('Inactive')).toBeInTheDocument();
    fireEvent.click(within(midRow).getByRole('button', { name: /ACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/departments/3/status',
      { is_active: true },
      expect.objectContaining({ preserveScroll: true })
    );

    fireEvent.click(within(topRow).getByRole('button', { name: /DELETE/i }));
    expect(screen.getByText(/Delete Department\?/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /DELETE DEPARTMENT/i }));
    expect(router.delete).toHaveBeenCalledWith(
      '/people/departments/2',
      expect.objectContaining({ preserveScroll: true })
    );
  });

  test('renders Deleted badge, Restore button, and single auto-closing error banner after 6s', () => {
    jest.useFakeTimers();
    const errorMsg = 'Bottom Floor still has 2 assigned Team Leader(s). Reassign them before making it inactive.';
    global.__MOCK_ERRORS__ = { is_active: errorMsg };
    // Even if flash.error were absent, only one error banner should render
    global.__MOCK_FLASH__ = {};

    render(
      <Departments
        departments={[
          { id: 4, name: 'Archived Floor', code: 'archived_floor', tls_count: 0, is_active: false, is_deleted: true },
        ]}
        teamLeaders={[]}
        houses={[]}
        filters={{ status: 'deleted' }}
      />
    );

    const alerts = screen.getAllByText(/Bottom Floor still has 2 assigned Team Leader/i);
    expect(alerts).toHaveLength(1);
    const alertEl = alerts[0].closest('[role="alert"]');
    expect(alertEl).toHaveAttribute('data-alert-phase', 'visible');

    // Still visible just before 6s
    act(() => {
      jest.advanceTimersByTime(5900);
    });
    expect(screen.getByText(/Bottom Floor still has 2 assigned Team Leader/i)).toBeInTheDocument();

    // Enters animated closing phase at 6s and removes itself cleanly shortly after
    act(() => {
      jest.advanceTimersByTime(100);
    });
    expect(screen.getByRole('alert')).toHaveAttribute('data-alert-phase', 'closing');
    expect(screen.getByRole('alert')).toHaveClass('opacity-0');

    act(() => {
      jest.advanceTimersByTime(350);
    });
    expect(screen.queryByText(/Bottom Floor still has 2 assigned Team Leader/i)).not.toBeInTheDocument();

    const row = screen.getByText(/Archived Floor/i).closest('[data-dept-row]');
    expect(within(row).getByText('Deleted')).toBeInTheDocument();

    fireEvent.click(within(row).getByRole('button', { name: /RESTORE/i }));
    expect(router.post).toHaveBeenCalledWith(
      '/people/departments/4/restore',
      {},
      expect.objectContaining({ preserveScroll: true })
    );
  });
});

describe('SdAlert unit tests', () => {
  afterEach(() => {
    jest.useRealTimers();
  });

  test('displays message and auto-closes smoothly after 6 seconds', () => {
    jest.useFakeTimers();
    render(<SdAlert tone="success" message="Department restored." />);

    const alert = screen.getByRole('alert');
    expect(alert).toHaveTextContent('Department restored.');
    expect(alert).toHaveAttribute('data-alert-phase', 'visible');

    act(() => {
      jest.advanceTimersByTime(6000);
    });
    expect(screen.getByRole('alert')).toHaveAttribute('data-alert-phase', 'closing');

    act(() => {
      jest.advanceTimersByTime(350);
    });
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  test('Houses page renders single 6s auto-closing SdAlert banner for errors.is_active', () => {
    jest.useFakeTimers();
    global.__MOCK_ERRORS__ = { is_active: 'Main House still holds 50.0 kg.' };
    global.__MOCK_FLASH__ = {};

    render(<Houses houses={[]} filters={{}} />);

    const alertEl = screen.getByRole('alert');
    expect(alertEl).toHaveTextContent('Main House still holds 50.0 kg.');
    expect(alertEl).toHaveAttribute('data-alert-phase', 'visible');

    act(() => {
      jest.advanceTimersByTime(6000);
    });
    expect(screen.getByRole('alert')).toHaveAttribute('data-alert-phase', 'closing');

    act(() => {
      jest.advanceTimersByTime(350);
    });
    expect(screen.queryByText(/Main House still holds 50\.0 kg\./i)).not.toBeInTheDocument();
  });
});
