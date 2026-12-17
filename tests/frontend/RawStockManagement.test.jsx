import React from 'react';
import { render, screen, fireEvent, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import RawStock from '@/Pages/Stock/RawStock';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), delete: jest.fn(), get: jest.fn() },
  usePage: () => ({
    props: {
      auth: { user: { id: 2, name: 'Anil Rao', role: 'admin', role_label: 'Admin' } },
      navCounts: { pending_slips: 0, in_transit: 0 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      notifications: [],
      flash: {},
      errors: global.__MOCK_ERRORS__ || {},
    },
    url: '/stock/raw',
  }),
}));

describe('Raw Stock manual Add, Edit, and Clear/Delete actions with RBAC flags', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    global.__MOCK_ERRORS__ = {};
  });

  const sampleHouseCards = [
    { id: 1, name: 'Main House', total_weight: 740, slip_count: 2 },
    { id: 2, name: 'House 2', total_weight: 980, slip_count: 1 },
  ];

  const sampleProducts = [
    {
      id: 10,
      name: 'Poly Sheet',
      variants: [
        { id: 100, name: '2 mm', colours: [{ id: 1000, name: 'White' }] },
        { id: 101, name: '3 mm', colours: [{ id: 1001, name: 'Blue' }] },
      ],
    },
  ];

  const sampleRows = [
    {
      house_id: 1,
      house_name: 'Main House',
      product_id: 10,
      product_name: 'Poly Sheet',
      product_variant_id: 100,
      variant_name: '2 mm',
      colour_id: 1000,
      colour_name: 'White',
      qty: 60,
      weight: 740,
      can_manage: true,
    },
    {
      house_id: 2,
      house_name: 'House 2',
      product_id: 10,
      product_name: 'Poly Sheet',
      product_variant_id: 101,
      variant_name: '3 mm',
      colour_id: 1001,
      colour_name: 'Blue',
      qty: 40,
      weight: 980,
      can_manage: false,
    },
  ];

  test('hides + ADD STOCK and Edit/Delete controls when permission is revoked', () => {
    render(
      <RawStock
        houseCards={sampleHouseCards}
        rows={sampleRows.map((r) => ({ ...r, can_manage: false }))}
        canAddStock={false}
        filters={{}}
        filterOptions={{ houses: sampleHouseCards, products: sampleProducts }}
        formOptions={{ houses: [], products: sampleProducts, floors: [{ value: 'bottom_floor', label: 'Bottom Floor' }] }}
      />
    );

    expect(screen.queryByRole('button', { name: /\+ ADD STOCK/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^EDIT$/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^DELETE$/i })).not.toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /HISTORY/i })).toHaveLength(2);
  });

  test('shows + ADD STOCK and per-row Edit/Delete controls and submits Add, Edit, and Clear requests', () => {
    render(
      <RawStock
        houseCards={sampleHouseCards}
        rows={sampleRows}
        canAddStock
        filters={{}}
        filterOptions={{ houses: sampleHouseCards, products: sampleProducts }}
        formOptions={{
          houses: [{ id: 1, name: 'Main House' }],
          products: sampleProducts,
          floors: [{ value: 'bottom_floor', label: 'Bottom Floor' }],
        }}
      />
    );

    // Row 1 (can_manage: true) renders single-line HISTORY + EDIT + DELETE; Row 2 (can_manage: false) renders only HISTORY
    const table = screen.getByRole('table');
    const mainRow = within(table).getByText('White').closest('tr');
    const actionGroup = within(mainRow).getByRole('button', { name: /^EDIT$/i }).parentElement;
    expect(actionGroup).toHaveClass('inline-flex', 'flex-nowrap');
    expect(within(mainRow).getByRole('button', { name: /^DELETE$/i })).toBeInTheDocument();

    const house2Row = within(table).getByText('Blue').closest('tr');
    expect(within(house2Row).queryByRole('button', { name: /^EDIT$/i })).not.toBeInTheDocument();
    expect(within(house2Row).queryByRole('button', { name: /^DELETE$/i })).not.toBeInTheDocument();

    // 1. Add Stock modal (Reference input removed; backend auto-generates MAN-xxxx)
    fireEvent.click(screen.getByRole('button', { name: /\+ ADD STOCK/i }));
    const addDialog = screen.getByText(/Add Raw Stock/i).closest('.sd-card');
    expect(within(addDialog).queryByLabelText(/Reference/i)).not.toBeInTheDocument();
    fireEvent.change(within(addDialog).getByLabelText(/Qty/i), { target: { value: '12' } });
    fireEvent.change(within(addDialog).getByLabelText(/Weight \(kg\)/i), { target: { value: '125.5' } });
    fireEvent.change(within(addDialog).getByLabelText(/Reason \*/i), { target: { value: 'Manual floor entry' } });
    fireEvent.click(within(addDialog).getByRole('button', { name: /SAVE STOCK/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/stock/raw',
      expect.objectContaining({
        house_id: 1,
        product_id: 10,
        product_variant_id: 100,
        colour_id: 1000,
        qty: '12',
        weight: '125.5',
        reason: 'Manual floor entry',
      }),
      expect.any(Object)
    );

    // 2. Row Edit modal (pre-filled with current qty=60, weight=740 and shows live diff preview)
    fireEvent.click(within(mainRow).getByRole('button', { name: /^EDIT$/i }));
    const editDialog = screen.getByText(/Edit Stock Balance/i).closest('.sd-card');
    expect(within(editDialog).getByLabelText(/Target Qty/i)).toHaveValue(60);
    expect(within(editDialog).getByLabelText(/Target Weight \(kg\)/i)).toHaveValue(740);

    fireEvent.change(within(editDialog).getByLabelText(/Target Qty/i), { target: { value: '65' } });
    fireEvent.change(within(editDialog).getByLabelText(/Target Weight \(kg\)/i), { target: { value: '720' } });
    expect(within(editDialog).getByText(/\+5 qty/i)).toBeInTheDocument();
    expect(within(editDialog).getByText(/-20\.000 kg/i)).toBeInTheDocument();

    fireEvent.change(within(editDialog).getByLabelText(/Reason \*/i), { target: { value: 'Re-weighed pallet' } });
    fireEvent.click(within(editDialog).getByRole('button', { name: /UPDATE BALANCE/i }));

    expect(router.put).toHaveBeenCalledWith(
      '/stock/raw/adjust',
      expect.objectContaining({
        house_id: 1,
        product_id: 10,
        product_variant_id: 100,
        colour_id: 1000,
        target_qty: '65',
        target_weight: '720',
        reason: 'Re-weighed pallet',
      }),
      expect.any(Object)
    );

    // 3. Row Delete/Clear modal
    fireEvent.click(within(mainRow).getByRole('button', { name: /^DELETE$/i }));
    const clearDialog = screen.getByText(/Clear Stock Balance\?/i).closest('.sd-card');
    fireEvent.change(within(clearDialog).getByLabelText(/Reason \*/i), { target: { value: 'Damaged batch cleared' } });
    fireEvent.click(within(clearDialog).getByRole('button', { name: /CLEAR STOCK/i }));

    expect(router.delete).toHaveBeenCalledWith(
      '/stock/raw/clear',
      expect.objectContaining({
        data: expect.objectContaining({
          house_id: 1,
          product_id: 10,
          product_variant_id: 100,
          colour_id: 1000,
          reason: 'Damaged batch cleared',
        }),
      })
    );
  });
});
