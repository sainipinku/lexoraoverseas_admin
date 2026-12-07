import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import ImportExcel from '@/Pages/Masters/ImportExcel';
import WhoDidWhat from '@/Pages/History/WhoDidWhat';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), get: jest.fn() },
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
});
