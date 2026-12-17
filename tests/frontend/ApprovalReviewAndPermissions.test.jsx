import React from 'react';
import { render, screen, fireEvent, within } from '@testing-library/react';
import ReviewSlip from '@/Pages/Approvals/ReviewSlip';
import RolesPermissions from '@/Pages/Admin/RolesPermissions';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), get: jest.fn() },
  useForm: (initial) => ({
    data: initial,
    setData: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    processing: false,
    errors: {},
  }),
  usePage: () => ({
    props: {
      auth: {
        user: { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' },
      },
      navCounts: { pending_slips: 6, in_transit: 2 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
    },
    url: '/approvals/slips/1',
  }),
}));

describe('Approval Review & Permissions Matrix UI', () => {
  test('renders Slip #1043 weights and semi-approve quick buttons', () => {
    const slip = {
      id: 1,
      slip_number: '1043',
      status: 'pending',
      status_label: 'Pending',
      gross_weight: '125.000',
      tare_weight: '4.500',
      net_weight: '120.500',
      approved_weight: '0.000',
      held_weight: '0.000',
      rejected_weight: '0.000',
      remaining_undecided_weight: 120.5,
      product_label: 'Poly Sheet · 2 mm · White',
      house_name: 'Main House',
      creator_name: 'Ramesh Meena',
      supplier_name: 'Shree Plastics',
      vehicle_number: 'RJ14 AB 1234',
      created_at_label: '25 Nov 2026, 4:00 PM',
      can_decide: true,
    };

    render(<ReviewSlip slip={slip} />);
    expect(screen.getByText(/Slip #1043/i)).toBeInTheDocument();
    expect(screen.getByText(/125\.0 kg/i)).toBeInTheDocument();
    expect(screen.getByText(/4\.5 kg/i)).toBeInTheDocument();
    expect(screen.getAllByText(/120\.5 kg/i)).toHaveLength(4);

    fireEvent.click(screen.getByRole('button', { name: /APPROVE PART/i }));
    expect(screen.getByRole('button', { name: /Half/i })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Custom/i })).toBeInTheDocument();
  });

  test('ReviewSlip hides full approve and reject buttons when only approve_part is granted', () => {
    const slip = {
      id: 2,
      slip_number: '1044',
      status: 'pending',
      status_label: 'Pending',
      gross_weight: '100.000',
      tare_weight: '0.000',
      net_weight: '100.000',
      approved_weight: '0.000',
      held_weight: '0.000',
      rejected_weight: '0.000',
      remaining_undecided_weight: 100,
      product_label: 'Poly Sheet · 2 mm · White',
      house_name: 'Main House',
      creator_name: 'Ramesh Meena',
      supplier_name: 'Shree Plastics',
      created_at_label: '25 Nov 2026, 4:00 PM',
      can_decide: true,
      can_approve_full: false,
      can_approve_part: true,
      can_reject: false,
    };

    render(<ReviewSlip slip={slip} />);
    expect(screen.queryByRole('button', { name: /APPROVE \(ALL/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^REJECT$/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /APPROVE PART/i })).toBeInTheDocument();
  });

  test('renders RolesPermissions matrix with Locked cell for Admin Change permissions and section groups', () => {
    render(
      <RolesPermissions
        permissions={[
          { id: 1, key: 'approve_slips', label: 'Approve slips', section: 'APPROVALS', description: 'Approve or reject slips.', is_locked_for_non_super_admin: false },
          { id: 6, key: 'change_permissions', label: 'Change permissions', section: 'PEOPLE & PLACES', description: 'Modify permissions.', is_locked_for_non_super_admin: true },
        ]}
        roles={[
          { key: 'super_admin', label: 'SuperAdmin' },
          { key: 'admin', label: 'Admin' },
        ]}
        roleMatrix={{
          super_admin: { 1: true, 6: true },
          admin: { 1: true, 6: false },
        }}
        users={[]}
        houses={[]}
        userOverrides={{}}
        houseOverrides={{}}
      />
    );

    expect(screen.getByText('Locked')).toBeInTheDocument();
    expect(screen.getByText('Approve slips')).toBeInTheDocument();
    expect(screen.queryByText('Approve or reject slips.')).not.toBeInTheDocument();
    expect(screen.queryByText('Modify permissions.')).not.toBeInTheDocument();
    const matrixTable = screen.getByRole('table');
    expect(within(matrixTable).getByText('APPROVALS')).toBeInTheDocument();
    expect(within(matrixTable).getByText('PEOPLE & PLACES')).toBeInTheDocument();
  });
});
