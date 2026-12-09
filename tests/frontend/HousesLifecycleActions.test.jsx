import React from 'react';
import { render, screen, fireEvent, within, act } from '@testing-library/react';
import { router } from '@inertiajs/react';
import Houses from '@/Pages/Admin/Houses';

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
      errors: global.__MOCK_ERRORS__ || {},
    },
    url: '/people/houses',
  }),
}));

describe('Houses delete, deactivate, deleted list button, restore and code removal', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    global.__MOCK_ERRORS__ = {};
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  const sampleHouses = [
    { id: 1, name: 'Main House', code: 'MH', area: 'Sanganer', tls_count: 1, raw_stock: 1340.5, is_active: true, is_deleted: false },
    { id: 2, name: 'Annex House', code: 'AH', area: 'Sitapura', tls_count: 0, raw_stock: 0, is_active: false, is_deleted: false },
  ];

  test('hides DELETED HOUSES button when deletedCount is 0 and shows it when deleted houses exist', () => {
    const { rerender } = render(<Houses houses={sampleHouses} filters={{}} deletedCount={0} />);
    expect(screen.queryByRole('button', { name: /DELETED HOUSES/i })).not.toBeInTheDocument();

    rerender(<Houses houses={sampleHouses} filters={{}} deletedCount={2} />);
    expect(screen.getByRole('button', { name: /DELETED HOUSES/i })).toBeInTheDocument();

    // Even when deletedCount drops to 0 while viewing ?status=deleted, ALL HOUSES button remains visible
    rerender(<Houses houses={[]} filters={{ status: 'deleted' }} deletedCount={0} />);
    expect(screen.getByRole('button', { name: /ALL HOUSES/i })).toBeInTheDocument();
  });

  test('removes Code column and Code input, navigates to ?status=deleted via DELETED HOUSES button, and performs row actions', () => {
    render(<Houses houses={sampleHouses} filters={{}} deletedCount={1} />);

    const table = screen.getByRole('table');
    expect(within(table).queryByText('Code')).not.toBeInTheDocument();
    expect(within(table).queryByText('MH')).not.toBeInTheDocument();
    expect(within(table).queryByText('AH')).not.toBeInTheDocument();

    // Status dropdown contains deleted
    const statusSelect = screen.getByRole('combobox', { name: /House status filter/i });
    const statusOptions = Array.from(statusSelect.querySelectorAll('option')).map((o) => o.value);
    expect(statusOptions).toEqual(['', 'active', 'inactive', 'deleted']);

    // Clicking DELETED HOUSES button navigates to URL ?status=deleted
    fireEvent.click(screen.getByRole('button', { name: /DELETED HOUSES/i }));
    expect(router.get).toHaveBeenCalledWith(
      '/people/houses',
      { status: 'deleted' },
      expect.objectContaining({ preserveState: true, replace: true })
    );

    // Row actions stay on one line cleanly
    const mainRow = within(table).getByText('Main House').closest('tr');
    const actionGroup = within(mainRow).getByRole('button', { name: /DEACTIVATE/i }).parentElement;
    expect(actionGroup).toHaveClass('inline-flex', 'flex-nowrap');

    fireEvent.click(within(mainRow).getByRole('button', { name: /DEACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/houses/1/status',
      { is_active: false },
      expect.objectContaining({ preserveScroll: true })
    );

    const annexRow = within(table).getByText('Annex House').closest('tr');
    fireEvent.click(within(annexRow).getByRole('button', { name: /ACTIVATE/i }));
    expect(router.patch).toHaveBeenCalledWith(
      '/people/houses/2/status',
      { is_active: true },
      expect.objectContaining({ preserveScroll: true })
    );

    // Delete modal confirmation
    fireEvent.click(within(annexRow).getByRole('button', { name: /DELETE/i }));
    expect(screen.getByText(/Delete House\?/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /DELETE HOUSE/i }));
    expect(router.delete).toHaveBeenCalledWith(
      '/people/houses/2',
      expect.objectContaining({ preserveScroll: true })
    );

    // Add House modal has NO Code field and submits without code
    fireEvent.click(screen.getByRole('button', { name: /\+ ADD HOUSE/i }));
    expect(screen.queryByText(/Code \*/i)).not.toBeInTheDocument();
    expect(screen.getByText(/House Name \*/i)).toBeInTheDocument();
  });

  test('Deleted list view shows ALL HOUSES button, Deleted badge, Restore button and single 6s auto-closing error banner', () => {
    jest.useFakeTimers();
    global.__MOCK_ERRORS__ = {
      house: 'Main House still holds 1,340.5 kg. Move the stock before deleting.',
    };

    render(
      <Houses
        houses={[
          { id: 3, name: 'Old Shed', code: 'OS', area: 'Zone 3', tls_count: 0, raw_stock: 0, is_active: false, is_deleted: true },
        ]}
        filters={{ status: 'deleted' }}
      />
    );

    // Single auto-closing alert
    expect(screen.getAllByRole('alert')).toHaveLength(1);
    act(() => {
      jest.advanceTimersByTime(6350);
    });
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();

    // ALL HOUSES button returns cleanly to /people/houses
    fireEvent.click(screen.getByRole('button', { name: /ALL HOUSES/i }));
    expect(router.get).toHaveBeenCalledWith(
      '/people/houses',
      { status: null },
      expect.objectContaining({ preserveState: true, replace: true })
    );

    const row = within(screen.getByRole('table')).getByText('Old Shed').closest('tr');
    expect(within(row).getByText('Deleted')).toBeInTheDocument();
    fireEvent.click(within(row).getByRole('button', { name: /RESTORE/i }));
    expect(router.post).toHaveBeenCalledWith(
      '/people/houses/3/restore',
      {},
      expect.objectContaining({ preserveScroll: true })
    );
  });
});
