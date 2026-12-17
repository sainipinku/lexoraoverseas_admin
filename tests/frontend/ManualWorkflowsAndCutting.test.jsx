import React from 'react';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import CuttingTasks from '@/Pages/Stock/CuttingTasks';
import Machines from '@/Pages/Masters/Machines';
import Receipts from '@/Pages/Stock/Receipts';
import Transfers from '@/Pages/Stock/Transfers';
import EditProduct from '@/Pages/Masters/EditProduct';
import ImportExcel from '@/Pages/Masters/ImportExcel';
import Products from '@/Pages/Masters/Products';
import Home from '@/Pages/Dashboard/Home';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: {
    post: jest.fn(),
    put: jest.fn(),
    patch: jest.fn(),
    delete: jest.fn(),
    get: jest.fn(),
    reload: jest.fn(),
  },
  usePage: () => ({
    props: {
      auth: {
        user: {
          id: 1,
          name: 'Neha Joshi',
          role: 'super_admin',
          role_label: 'SuperAdmin',
          permissions: {
            see_home: true,
            scan_lookup: true,
            see_cutting_tasks: true,
            manage_cutting_tasks: true,
            transfer_house_work: true,
            see_machines: true,
            manage_machines: true,
            see_receipts: true,
            record_check_in: true,
            approve_slips: true,
            see_transfers: true,
            record_check_out: true,
            confirm_transfers_web: true,
          },
        },
      },
      navCounts: { pending_slips: 1, in_transit: 1 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }, { id: 2, name: 'House 2', code: 'H2' }],
      selectedHouseId: null,
      flash: {},
      errors: {},
    },
    url: '/stock/cutting',
  }),
}));

describe('Manual Web Workflows, BOM, Machines, Cutting & Scan Lookup UI', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    global.fetch = jest.fn();
  });

  const sampleProducts = [
    {
      id: 10,
      name: 'Poly Roll',
      code: 'RAW-100',
      product_stage: 'raw_material',
      variants: [{ id: 100, name: '2 mm', colours: [{ id: 1000, name: 'White' }] }],
    },
    {
      id: 20,
      name: 'Cut Disc',
      code: 'CUT-200',
      product_stage: 'semi_finished',
      variants: [{ id: 200, name: '50 mm', colours: [{ id: 2000, name: 'Natural' }] }],
    },
  ];

  test('CuttingTasks assign, complete live balance/wastage preview, and transfer-house-work actions', () => {
    render(
      <CuttingTasks
        tasks={{
          data: [
            {
              id: 7,
              task_number: 'CUT-0007',
              house_name: 'Main House',
              department_name: 'Bottom Floor',
              machine_name: 'Laser Cutter #1',
              machine_code: 'LC-01',
              assignee_name: 'Ramesh Meena',
              input_label: 'Poly Roll · 2 mm · White',
              output_label: 'Cut Disc · 50 mm · Natural',
              issued_qty: 5,
              issued_weight: 50,
              consumed_qty: 0,
              consumed_weight: 0,
              output_qty: 0,
              output_weight: 0,
              balance_weight: 0,
              wastage_weight: 0,
              wastage_percent: 0,
              status: 'pending',
              status_label: 'Pending',
              transferred_to_house_work: false,
            },
            {
              id: 8,
              task_number: 'CUT-0008',
              house_name: 'Main House',
              department_name: 'Bottom Floor',
              machine_name: 'Laser Cutter #1',
              machine_code: 'LC-01',
              assignee_name: 'Ramesh Meena',
              input_label: 'Poly Roll · 2 mm · White',
              output_label: 'Cut Disc · 50 mm · Natural',
              issued_qty: 5,
              issued_weight: 50,
              consumed_qty: 4,
              consumed_weight: 40,
              output_qty: 30,
              output_weight: 37.5,
              balance_weight: 10,
              wastage_weight: 2.5,
              wastage_percent: 6.25,
              status: 'completed',
              status_label: 'Completed',
              transferred_to_house_work: false,
            },
          ],
          links: [],
        }}
        counts={{ pending: 1, completed: 1, all: 2 }}
        filters={{ tab: 'pending' }}
        formOptions={{
          houses: [{ id: 1, name: 'Main House' }],
          departments: [{ id: 1, name: 'Bottom Floor' }],
          machines: [{ id: 5, name: 'Laser Cutter #1', code: 'LC-01', house_id: 1 }],
          operators: [{ id: 3, name: 'Ramesh Meena' }],
          products: sampleProducts,
        }}
        canManage
        canTransferHouseWork
      />
    );

    // Assign modal
    fireEvent.click(screen.getByRole('button', { name: /\+ ASSIGN CUTTING TASK/i }));
    const assignDialog = screen.getByText(/Assign Machine Cutting Task/i).closest('.sd-card');
    fireEvent.change(within(assignDialog).getByLabelText(/Issued Weight/i), { target: { value: '50' } });
    fireEvent.click(within(assignDialog).getByRole('button', { name: /ASSIGN CUTTING TASK/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/stock/cutting',
      expect.objectContaining({ house_id: 1, machine_id: 5, issued_weight: 50 }),
      expect.any(Object)
    );

    // Complete modal with live balance/wastage preview
    fireEvent.click(screen.getByRole('button', { name: /COMPLETE \/ RECORD OUTPUT/i }));
    const completeDialog = screen.getByText(/Record Output: CUT-0007/i).closest('.sd-card');
    fireEvent.change(within(completeDialog).getByLabelText(/Consumed Weight/i), { target: { value: '40' } });
    fireEvent.change(within(completeDialog).getByLabelText(/Output Cut Weight/i), { target: { value: '37.5' } });
    expect(within(completeDialog).getByText(/10\.0 kg/i)).toBeInTheDocument();
    expect(within(completeDialog).getByText(/2\.5 kg/i)).toBeInTheDocument();
    fireEvent.click(within(completeDialog).getByRole('button', { name: /COMPLETE CUTTING TASK/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/stock/cutting/7/complete',
      expect.objectContaining({ consumed_weight: 40, output_weight: 37.5 }),
      expect.any(Object)
    );

    // Transfer to house-work button
    fireEvent.click(screen.getByRole('button', { name: /TRANSFER TO HOUSE-WORK STOCK/i }));
    expect(router.post).toHaveBeenCalledWith('/stock/cutting/8/transfer-house-work', {}, expect.any(Object));
  });

  test('Machines CRUD modals and lifecycle actions', () => {
    render(
      <Machines
        machines={[
          {
            id: 5,
            name: 'Laser Cutter #1',
            code: 'LC-01',
            house_id: 1,
            house_name: 'Main House',
            department_id: 1,
            department_name: 'Bottom Floor',
            pending_tasks_count: 2,
            is_active: true,
            is_deleted: false,
          },
        ]}
        houses={[{ id: 1, name: 'Main House' }]}
        departments={[{ id: 1, name: 'Bottom Floor' }]}
        canManage
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /\+ ADD MACHINE/i }));
    const modal = screen.getByRole('heading', { name: 'Add Machine' }).closest('.sd-card');
    fireEvent.change(within(modal).getByLabelText(/Machine Name/i), { target: { value: 'Press #2' } });
    fireEvent.change(within(modal).getByLabelText(/Machine Code/i), { target: { value: 'PR-02' } });
    fireEvent.click(within(modal).getByRole('button', { name: /CREATE MACHINE/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/masters/machines',
      expect.objectContaining({ name: 'Press #2', code: 'PR-02', house_id: 1 }),
      expect.any(Object)
    );
  });

  test('Receipts manual Check-In modal with PO reference and distinct-weigher verify_now toggle', () => {
    render(
      <Receipts
        receipts={{ data: [], links: [] }}
        stats={{ receipts_count: 0, slips_count: 0, total_weight: 0, approved_weight: 0 }}
        filterOptions={{ houses: [{ id: 1, name: 'Main House' }], parties: [] }}
        formOptions={{
          houses: [{ id: 1, name: 'Main House' }],
          departments: [{ id: 1, name: 'Bottom Floor' }],
          suppliers: [{ id: 4, name: 'Shree Traders' }],
          clients: [],
          deliveryPersons: [],
          weighers: [{ id: 1, name: 'Neha Joshi' }, { id: 3, name: 'Ramesh Meena' }],
          products: sampleProducts,
        }}
        canRecordCheckIn
        canVerifyNow
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /\+ RECORD CHECK-IN/i }));
    const dialog = screen.getByText(/Record Material Check-In/i).closest('.sd-card');
    fireEvent.change(within(dialog).getByLabelText(/Purchase Ref/i), { target: { value: 'PO-2026-09' } });
    fireEvent.change(within(dialog).getByPlaceholderText(/Gross kg \*/i), { target: { value: '105' } });
    const verifyCheckbox = within(dialog).getByRole('checkbox');
    fireEvent.click(verifyCheckbox);
    fireEvent.click(within(dialog).getByRole('button', { name: /^RECORD CHECK-IN$/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/stock/receipts',
      expect.objectContaining({
        house_id: 1,
        purchase_reference: 'PO-2026-09',
        weighed_by: 3,
        verify_now: true,
      }),
      expect.any(Object)
    );
  });

  test('Transfers manual Check-Out modal and Confirm Receipt action', () => {
    render(
      <Transfers
        transfers={{
          data: [
            {
              id: 44,
              memo_number: 'T-0044',
              transfer_type: 'house_transfer',
              title: 'Main House to House 2',
              product_label: 'Cut Disc 50 mm Natural',
              qty: 10,
              weight: 12.5,
              delivery_person_name: 'Sohan Lal',
              dispatched_at_label: '17 Dec, 10:00 AM',
              status: 'in_transit',
              status_label: 'Waiting 1 days',
              stock_bucket_label: 'House-Work Stock',
              can_confirm: true,
            },
          ],
          links: [],
        }}
        counts={{ waiting: 1, confirmed: 0, all: 1 }}
        canRecordCheckOut
        formOptions={{
          houses: [{ id: 1, name: 'Main House' }, { id: 2, name: 'House 2' }],
          departments: [{ id: 1, name: 'Bottom Floor' }, { id: 2, name: 'Top Floor' }],
          clients: [{ id: 9, name: 'Karan Exports' }],
          deliveryPersons: [],
          products: sampleProducts,
        }}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /CONFIRM RECEIPT/i }));
    expect(router.post).toHaveBeenCalledWith('/stock/transfers/44/confirm', {}, expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: /\+ RECORD CHECK-OUT/i }));
    const dialog = screen.getByText(/Record Material Check-Out/i).closest('.sd-card');
    fireEvent.change(within(dialog).getByLabelText(/Weight \(kg\) \*/i), { target: { value: '15' } });
    fireEvent.click(within(dialog).getByRole('button', { name: /^RECORD CHECK-OUT$/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/stock/transfers',
      expect.objectContaining({ from_house_id: 1, stock_bucket: 'house_work', weight: 15 }),
      expect.any(Object)
    );
  });

  test('EditProduct saves stage, identifier, cost rate, colour SKU and BOM component requirements', () => {
    render(
      <EditProduct
        availableProducts={sampleProducts}
      />
    );

    expect(screen.queryByPlaceholderText('P-101')).not.toBeInTheDocument();
    expect(screen.queryByPlaceholderText('AG-P101')).not.toBeInTheDocument();

    fireEvent.change(screen.getByPlaceholderText('Poly Sheet'), { target: { value: 'Finished Kit' } });
    fireEvent.change(screen.getByPlaceholderText('2 mm'), { target: { value: 'Standard' } });
    fireEvent.change(screen.getByPlaceholderText('Type a colour'), { target: { value: 'Gold' } });
    fireEvent.change(screen.getByPlaceholderText('Optional SKU'), { target: { value: 'SKU-FIN-GLD' } });
    fireEvent.click(screen.getByRole('button', { name: /^ADD$/i }));
    fireEvent.click(screen.getByRole('button', { name: /\+ ADD COMPONENT/i }));
    fireEvent.click(screen.getByRole('button', { name: /SAVE PRODUCT/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/masters/products',
      expect.objectContaining({
        name: 'Finished Kit',
        variants: [
          expect.objectContaining({
            name: 'Standard',
            colours: [expect.objectContaining({ name: 'Gold', sku_code: 'SKU-FIN-GLD' })],
          }),
        ],
        components: [expect.objectContaining({ component_product_id: 10 })],
      }),
      expect.any(Object)
    );
  });

  test('ImportExcel step 2 renders costing and opening stock column selectors', () => {
    render(
      <ImportExcel
        batch={{
          id: 9,
          filename: 'opening.xlsx',
          status: 'uploaded',
          headers: ['Code', 'Name', 'Variant', 'Colour', 'Cost', 'OpeningWt'],
          column_mapping: { code: 'Code', name: 'Name', variant: 'Variant', colour: 'Colour' },
        }}
        houses={[{ id: 1, name: 'Main House' }]}
      />
    );

    expect(screen.getByText('Costing Rate')).toBeInTheDocument();
    expect(screen.getByText('Opening Weight (kg)')).toBeInTheDocument();
    expect(screen.queryByText('Agreed Scan Identifier')).not.toBeInTheDocument();
  });

  test('Home scan lookup calls /scan/lookup and displays product stage, BOM and stock breakdown', async () => {
    global.fetch.mockResolvedValueOnce({
      ok: true,
      json: async () => ({
        type: 'sku',
        redirect_url: '/masters/products?search=CUT-200',
        product: {
          id: 20,
          code: 'CUT-200',
          agreed_identifier: 'AG-CUT-200',
          name: 'Cut Disc',
          product_stage_label: 'Semi-Finished / House-Work',
          cost_rate: '180.00',
        },
        matched_colour: { sku_code: 'SKU-CUT-NAT', cost_rate: '185.00' },
        components: [{ component_name: 'Poly Roll', required_qty: 1, required_weight: 0.5 }],
        stock_rows: [
          { house_name: 'Main House', department_name: 'Bottom Floor', location_name: 'House-Work Stock', stock_bucket_label: 'House-Work Stock', weight: 37.5 },
        ],
      }),
    });

    render(
      <Home
        metrics={{ waiting_for_approval: 0, oldest_days: 0, slips_today_count: 0, slips_today_weight: 0, raw_stock_weight: 100, in_transit: 0 }}
      />
    );

    fireEvent.change(screen.getByPlaceholderText(/Scan or type product code/i), {
      target: { value: 'SKU-CUT-NAT' },
    });
    fireEvent.click(screen.getByRole('button', { name: /^FIND$/i }));

    await waitFor(() => {
      expect(global.fetch).toHaveBeenCalledWith('/scan/lookup?q=SKU-CUT-NAT', expect.any(Object));
      expect(screen.getByText(/Cut Disc \(CUT-200\)/i)).toBeInTheDocument();
      expect(screen.getByText(/SKU: SKU-CUT-NAT/i)).toBeInTheDocument();
      expect(screen.getByText(/Poly Roll/i)).toBeInTheDocument();
      expect(screen.getByText(/37\.5 kg/i)).toBeInTheDocument();
    });
  });

  test('Products page opens 4-step Import Excel wizard inside a modal without navigating away', async () => {
    global.fetch
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          batch: {
            id: 21,
            filename: 'products.xlsx',
            status: 'uploaded',
            headers: ['Code', 'Name', 'Variant', 'Colour'],
            column_mapping: { code: 'Code', name: 'Name', variant: 'Variant', colour: 'Colour' },
          },
        }),
      })
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          batch: {
            id: 21,
            filename: 'products.xlsx',
            status: 'previewed',
            total_rows: 1,
            new_count: 1,
            update_count: 0,
            problem_count: 0,
            preview_rows: [
              { row: 2, code: 'P-301', name: 'Kraft Roll', variant: '1 mm', colour: 'Brown', status: 'new', message: null },
            ],
          },
        }),
      })
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({
          batch: {
            id: 21,
            filename: 'products.xlsx',
            status: 'completed',
            total_rows: 1,
            new_count: 1,
            update_count: 0,
            problem_count: 0,
          },
        }),
      });

    render(
      <Products
        products={{
          data: [{ id: 1, code: 'P-101', name: 'Poly Sheet', variants_count: 1, colours_count: 2, is_active: true }],
          links: [],
        }}
        importOptions={{ houses: [{ id: 1, name: 'Main House' }], departments: [] }}
        canManage
        canImport
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /IMPORT EXCEL/i }));
    expect(screen.getByText('1 Upload')).toBeInTheDocument();
    expect(screen.getByText('4 Done')).toBeInTheDocument();

    const fileInput = document.querySelector('input[type="file"]');
    const file = new File(['dummy'], 'products.xlsx', { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    fireEvent.change(fileInput, { target: { files: [file] } });
    fireEvent.click(screen.getByRole('button', { name: /UPLOAD & CONTINUE/i }));

    await waitFor(() => expect(screen.getByText(/Match Excel columns \(products\.xlsx\)/i)).toBeInTheDocument());
    fireEvent.click(screen.getByRole('button', { name: /CHECK ROWS/i }));

    await waitFor(() => expect(screen.getByRole('button', { name: /IMPORT 1 ROWS/i })).toBeInTheDocument());
    fireEvent.click(screen.getByRole('button', { name: /IMPORT 1 ROWS/i }));

    await waitFor(() => expect(screen.getByText(/Import complete/i)).toBeInTheDocument());
    expect(router.reload).toHaveBeenCalledWith({ only: ['products', 'lastImport'] });
  });
});
