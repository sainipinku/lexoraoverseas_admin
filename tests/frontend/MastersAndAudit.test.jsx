import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import { router } from '@inertiajs/react';
import ImportExcel from '@/Pages/Masters/ImportExcel';
import Products from '@/Pages/Masters/Products';
import ClientsSuppliers from '@/Pages/Masters/ClientsSuppliers';
import DeliveryPersons from '@/Pages/Masters/DeliveryPersons';
import WhoDidWhat from '@/Pages/History/WhoDidWhat';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), patch: jest.fn(), delete: jest.fn(), get: jest.fn() },
  usePage: () => ({
    props: {
      auth: { user: { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' } },
      navCounts: { pending_slips: 2, in_transit: 1 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
      errors: {},
    },
    url: '/masters/products/import',
  }),
}));

describe('ImportExcel & WhoDidWhat UI', () => {
  test('renders ImportExcel step 3 check rows with error download and valid import button', () => {
    render(
      <ImportExcel
        batch={{
          id: 7,
          filename: 'products.xlsx',
          status: 'previewed',
          total_rows: 120,
          new_count: 80,
          update_count: 32,
          problem_count: 8,
          preview_rows: [
            { row: 2, code: 'P-101', name: 'Poly Sheet', variant: '2 mm', colour: 'White', status: 'new', message: null },
            { row: 14, code: 'P-105', name: 'Foam', variant: '3 mm', colour: '', status: 'problem', message: 'Colour is missing' },
          ],
        }}
      />
    );

    expect(screen.getByText('ALL ROWS')).toBeInTheDocument();
    expect(screen.getByText('Colour is missing')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /DOWNLOAD ERROR SHEET/i })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /IMPORT 112 ROWS/i })).toBeInTheDocument();
  });

  test('renders WhoDidWhat audit trail and expands Before/After comparison on See changes', () => {
    render(
      <WhoDidWhat
        logs={{
          data: [
            {
              id: 1,
              time_label: '25 Nov, 4:30 PM',
              actor_name: 'Neha Joshi',
              actor_role: 'Admin',
              record_label: 'Slip #1043',
              summary: 'Neha Joshi approved Slip #1043 (120.5 kg)',
              before_values: { status: 'Waiting', approved_weight: '0 kg' },
              after_values: { status: 'Approved', approved_weight: '120.5 kg' },
            },
          ],
          links: [],
        }}
      />
    );

    expect(screen.getByText(/Neha Joshi approved Slip #1043/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /See changes/i }));
    expect(screen.getByText('120.5 kg')).toBeInTheDocument();
  });

  test('Masters pages hide create, import, and edit buttons when view-only permissions apply', () => {
    render(
      <Products
        products={{
          data: [{ id: 1, code: 'P-101', name: 'Poly Sheet', variants_count: 1, colours_count: 2, is_active: true }],
          links: [],
        }}
        canManage={false}
        canImport={false}
      />
    );
    expect(screen.queryByRole('button', { name: /IMPORT EXCEL/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /\+ ADD PRODUCT/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^EDIT$/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^DEACTIVATE$/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^DELETE$/i })).not.toBeInTheDocument();

    render(
      <ClientsSuppliers
        parties={{
          data: [{ id: 1, name: 'Shree Plastics', contact_person: 'Raj', phone: '9811112222', city: 'Jaipur', is_active: true }],
          links: [],
        }}
        counts={{ client: 1, supplier: 0 }}
        filters={{ tab: 'client' }}
        canManage={false}
      />
    );
    expect(screen.queryByRole('button', { name: /\+ ADD CLIENT/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^EDIT$/i })).not.toBeInTheDocument();

    render(
      <DeliveryPersons
        deliveryPersons={{
          data: [{ id: 1, name: 'Mohan', phone: '9811112222', vehicle_number: 'RJ14', houses_label: 'Main House', is_active: true, recent_deliveries: [] }],
          links: [],
        }}
        canManage={false}
      />
    );
    expect(screen.queryByRole('button', { name: /\+ ADD DELIVERY PERSON/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /VIEW PROFILE/i })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^DEACTIVATE$/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^DELETE$/i })).not.toBeInTheDocument();
  });

  test('ClientsSuppliers and DeliveryPersons support deactivate, activate, delete, and restore actions', () => {
    jest.clearAllMocks();

    const { rerender, unmount } = render(
      <ClientsSuppliers
        parties={{
          data: [
            { id: 10, name: 'Om Traders', contact_person: 'Anil', phone: '9812345670', city: 'Jaipur', is_active: true, is_deleted: false },
          ],
          links: [],
        }}
        counts={{ client: 1, supplier: 0 }}
        deletedCount={1}
        filters={{ tab: 'client' }}
        canManage
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /^DEACTIVATE$/i }));
    expect(router.patch).toHaveBeenCalledWith('/masters/parties/10/status', { is_active: false }, expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: /^DELETE$/i }));
    fireEvent.click(screen.getByRole('button', { name: /CONFIRM DELETE/i }));
    expect(router.delete).toHaveBeenCalledWith('/masters/parties/10', expect.any(Object));

    rerender(
      <ClientsSuppliers
        parties={{
          data: [{ id: 10, name: 'Om Traders', contact_person: 'Anil', phone: '9812345670', city: 'Jaipur', is_active: true, is_deleted: true }],
          links: [],
        }}
        counts={{ client: 0, supplier: 0 }}
        deletedCount={1}
        filters={{ tab: 'client', status: 'deleted' }}
        canManage
      />
    );
    fireEvent.click(screen.getByRole('button', { name: /^RESTORE$/i }));
    expect(router.post).toHaveBeenCalledWith('/masters/parties/10/restore', {}, expect.any(Object));
    unmount();

    render(
      <DeliveryPersons
        deliveryPersons={{
          data: [
            { id: 22, name: 'Mohan Lal', phone: '9811122233', vehicle_number: 'RJ14', houses_label: 'Main House', is_active: false, is_deleted: false, recent_deliveries: [] },
            { id: 23, name: 'Old Rider', phone: '9811100000', vehicle_number: 'RJ14', houses_label: 'Main House', is_active: true, is_deleted: true, recent_deliveries: [] },
          ],
          links: [],
        }}
        deletedCount={1}
        canManage
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /^ACTIVATE$/i }));
    expect(router.patch).toHaveBeenCalledWith('/masters/delivery-persons/22/status', { is_active: true }, expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: /^DELETE$/i }));
    fireEvent.click(screen.getByRole('button', { name: /CONFIRM DELETE/i }));
    expect(router.delete).toHaveBeenCalledWith('/masters/delivery-persons/22', expect.any(Object));

    fireEvent.click(screen.getAllByRole('button', { name: /^RESTORE$/i }).slice(-1)[0]);
    expect(router.post).toHaveBeenCalledWith('/masters/delivery-persons/23/restore', {}, expect.any(Object));
  });

  test('Products page supports deactivate, activate, delete, and restore actions', () => {
    jest.clearAllMocks();

    render(
      <Products
        products={{
          data: [
            { id: 1, code: 'P-101', name: 'Poly Sheet', variants_count: 2, colours_count: 2, is_active: true, is_deleted: false },
            { id: 2, code: 'P-102', name: 'PVC Roll', variants_count: 1, colours_count: 1, is_active: false, is_deleted: false },
            { id: 3, code: 'P-103', name: 'Foam Sheet', variants_count: 1, colours_count: 1, is_active: true, is_deleted: true },
          ],
          links: [],
        }}
        deletedCount={1}
        canManage
        canImport={false}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /^DEACTIVATE$/i }));
    expect(router.patch).toHaveBeenCalledWith('/masters/products/1/status', { is_active: false }, expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: /^ACTIVATE$/i }));
    expect(router.patch).toHaveBeenCalledWith('/masters/products/2/status', { is_active: true }, expect.any(Object));

    fireEvent.click(screen.getAllByRole('button', { name: /^DELETE$/i })[0]);
    fireEvent.click(screen.getByRole('button', { name: /CONFIRM DELETE/i }));
    expect(router.delete).toHaveBeenCalledWith('/masters/products/1', expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: /^RESTORE$/i }));
    expect(router.post).toHaveBeenCalledWith('/masters/products/3/restore', {}, expect.any(Object));
  });
});
