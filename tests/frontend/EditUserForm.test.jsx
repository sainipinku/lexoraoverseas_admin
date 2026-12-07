import React from 'react';
import { render, screen, fireEvent, within } from '@testing-library/react';
import { router } from '@inertiajs/react';
import EditUser from '@/Pages/Admin/EditUser';
import { SdToggle } from '@/components/ui/SdComponents';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), get: jest.fn() },
  usePage: () => ({
    props: {
      auth: { user: { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' } },
      navCounts: { pending_slips: 0, in_transit: 0 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
      errors: {},
    },
    url: '/people/users/create',
  }),
}));

describe('EditUser form options and houses section', () => {
  const departments = [
    { id: 1, name: 'Bottom Floor' },
    { id: 2, name: 'Top Floor' },
  ];
  const houses = [
    { id: 1, name: 'Main House', code: 'MH' },
    { id: 2, name: 'House 2', code: 'H2' },
  ];

  beforeEach(() => {
    jest.clearAllMocks();
  });

  test('Team Leader Role dropdown lists clean TL titles without "(Mobile app)" text', () => {
    render(<EditUser departments={departments} houses={houses} />);

    fireEvent.click(screen.getByRole('button', { name: /TEAM LEADER/i }));

    const tlRoleSelect = screen.getByLabelText(/Team Leader Role/i);
    const optionTexts = Array.from(tlRoleSelect.querySelectorAll('option')).map((o) => o.textContent);

    expect(optionTexts).toEqual(['Bottom TL', 'Top TL', 'Mid TL']);
    expect(screen.queryByText(/\(Mobile app\)/i)).not.toBeInTheDocument();
  });

  test('does not render "Where they work: houses they can see" section while keeping Account Status', () => {
    const { container } = render(<EditUser departments={departments} houses={houses} />);
    const formEl = container.querySelector('form');

    expect(screen.queryByText(/Where they work: houses they can see/i)).not.toBeInTheDocument();
    expect(within(formEl).queryByText('All houses')).not.toBeInTheDocument();
    expect(screen.getByLabelText(/Account Status/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /TEAM LEADER/i }));

    expect(screen.queryByText(/Where they work: houses they can see/i)).not.toBeInTheDocument();
    expect(within(formEl).queryByRole('button', { name: 'Main House' })).not.toBeInTheDocument();
    expect(within(formEl).queryByRole('button', { name: 'House 2' })).not.toBeInTheDocument();
    expect(screen.getByLabelText(/Account Status/i)).toBeInTheDocument();
  });

  test('preserves existing TL house_ids when submitting edited user', () => {
    render(
      <EditUser
        departments={departments}
        houses={houses}
        editUser={{
          id: 5,
          name: 'Existing TL',
          phone: '9876543210',
          email: 'tl@example.com',
          login_id: 'existing.tl',
          role: 'top_tl',
          department_id: 2,
          house_ids: [2],
          is_active: true,
        }}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /SAVE USER/i }));

    expect(router.put).toHaveBeenCalledWith(
      '/people/users/5',
      expect.objectContaining({
        role: 'top_tl',
        house_ids: [2],
      }),
      expect.any(Object)
    );
  });

  test('renders Account Status as an ON/OFF toggle inside the upper form card and hides empty bottom card for non-TL roles', () => {
    const { container } = render(<EditUser departments={departments} houses={houses} />);
    const formEl = container.querySelector('form');
    const cards = formEl.querySelectorAll('.sd-card');

    // Only the upper details card should render when non-TL role (default admin) is active;
    // role selector buttons also use `.sd-card`, so expect 1 upper card + 3 role cards = 4 total (not 5).
    expect(cards).toHaveLength(4);

    const upperCard = cards[0];
    const toggle = within(upperCard).getByRole('switch', { name: /Account Status/i });

    expect(toggle).toHaveAttribute('aria-checked', 'true');
    expect(within(toggle).getByText('Active')).toBeInTheDocument();

    fireEvent.click(toggle);
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    expect(within(toggle).getByText('Inactive')).toBeInTheDocument();

    // Selecting TEAM LEADER reveals the TL Role & Department card (4 + 1 = 5 `.sd-card` elements)
    fireEvent.click(screen.getByRole('button', { name: /TEAM LEADER/i }));
    expect(formEl.querySelectorAll('.sd-card')).toHaveLength(5);
  });

  test('submits is_active=false when Account Status toggle is turned off', () => {
    render(<EditUser departments={departments} houses={houses} />);

    const textInputs = document.querySelectorAll('form input');
    fireEvent.change(textInputs[0], { target: { value: 'Neha Admin' } });
    fireEvent.change(textInputs[3], { target: { value: 'neha.admin' } });
    fireEvent.change(textInputs[4], { target: { value: 'secret123' } });

    const toggle = screen.getByRole('switch', { name: /Account Status/i });
    fireEvent.click(toggle);
    expect(toggle).toHaveAttribute('aria-checked', 'false');

    fireEvent.click(screen.getByRole('button', { name: /SAVE USER/i }));

    expect(router.post).toHaveBeenCalledWith(
      '/people/users',
      expect.objectContaining({
        name: 'Neha Admin',
        login_id: 'neha.admin',
        is_active: false,
      }),
      expect.any(Object)
    );
  });

  test('role cards are clickable and toggle panel-matched animated border selection state', () => {
    render(<EditUser departments={departments} houses={houses} />);

    const superAdminBtn = screen.getByRole('button', { name: /^SUPERADMIN\b/i });
    const adminBtn = screen.getByRole('button', { name: /^ADMIN\b/i });
    const tlBtn = screen.getByRole('button', { name: /^TEAM LEADER\b/i });

    // Default role is admin: should appear clickable and carry active animated panel class
    [superAdminBtn, adminBtn, tlBtn].forEach((btn) => {
      expect(btn).toHaveClass('cursor-pointer', 'sd-card-lift', 'sd-role-card');
    });

    expect(adminBtn).toHaveAttribute('aria-pressed', 'true');
    expect(adminBtn).toHaveClass('sd-role-card-active');
    expect(within(adminBtn).getByText('Selected')).toBeInTheDocument();
    expect(superAdminBtn).toHaveAttribute('aria-pressed', 'false');
    expect(superAdminBtn).not.toHaveClass('sd-role-card-active');
    expect(tlBtn).toHaveAttribute('aria-pressed', 'false');

    // Clicking TEAM LEADER moves selection, aria-pressed, and border-blink class
    fireEvent.click(tlBtn);
    expect(tlBtn).toHaveAttribute('aria-pressed', 'true');
    expect(tlBtn).toHaveClass('sd-role-card-active');
    expect(within(tlBtn).getByText('Selected')).toBeInTheDocument();
    expect(adminBtn).toHaveAttribute('aria-pressed', 'false');
    expect(adminBtn).not.toHaveClass('sd-role-card-active');
    expect(within(adminBtn).queryByText('Selected')).not.toBeInTheDocument();

    // Clicking SUPERADMIN switches active animated highlight again
    fireEvent.click(superAdminBtn);
    expect(superAdminBtn).toHaveAttribute('aria-pressed', 'true');
    expect(superAdminBtn).toHaveClass('sd-role-card-active');
    expect(tlBtn).toHaveAttribute('aria-pressed', 'false');
    expect(tlBtn).not.toHaveClass('sd-role-card-active');
  });
});

describe('SdToggle unit tests', () => {
  test('toggles boolean state and renders accessible switch attributes', () => {
    const handleChange = jest.fn();
    const { rerender } = render(
      <SdToggle id="test-toggle" checked={true} onChange={handleChange} onLabel="Active" offLabel="Inactive" />
    );

    const toggle = screen.getByRole('switch');
    expect(toggle).toHaveAttribute('aria-checked', 'true');
    expect(toggle).toHaveTextContent('Active');

    fireEvent.click(toggle);
    expect(handleChange).toHaveBeenCalledWith(false);

    rerender(
      <SdToggle id="test-toggle" checked={false} onChange={handleChange} onLabel="Active" offLabel="Inactive" />
    );
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    expect(toggle).toHaveTextContent('Inactive');

    fireEvent.click(toggle);
    expect(handleChange).toHaveBeenCalledWith(true);
  });
});
