import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import { router } from '@inertiajs/react';
import { SdSearchInput, SdSelect } from '@/components/ui/SdComponents';
import Users from '@/Pages/Admin/Users';
import AppShell from '@/Layouts/AppShell';

jest.mock('@inertiajs/react', () => ({
  Head: ({ title }) => <title>{title}</title>,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), get: jest.fn() },
  usePage: () => ({
    props: {
      auth: { user: { id: 1, name: 'Neha Joshi', role: 'super_admin', role_label: 'SuperAdmin' } },
      navCounts: { pending_slips: 3, in_transit: 1 },
      houses: [{ id: 1, name: 'Main House', code: 'MH' }],
      selectedHouseId: null,
      flash: {},
      errors: {},
    },
    url: '/people/users',
  }),
}));

describe('SdSelect and SdSearchInput uniform sizing and custom arrow UI', () => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  test('SdSelect renders uniform h-10 appearance-none select with inner right chevron icon', () => {
    const handleChange = jest.fn();
    const { container } = render(
      <SdSelect aria-label="Role filter" wrapperClassName="w-full" value="" onChange={handleChange}>
        <option value="">Role</option>
        <option value="admin">Admin</option>
      </SdSelect>
    );

    const wrapper = container.firstChild;
    const select = screen.getByRole('combobox', { name: /Role filter/i });
    const icon = wrapper.querySelector('svg');

    expect(wrapper).toHaveClass('relative', 'w-full');
    expect(select).toHaveClass('h-10', 'w-full', 'appearance-none', 'rounded-full', 'pr-10');
    expect(icon).not.toBeNull();
    expect(icon).toHaveAttribute('aria-hidden', 'true');
    expect(icon).toHaveClass('pointer-events-none', 'right-3.5');

    fireEvent.change(select, { target: { value: 'admin' } });
    expect(handleChange).toHaveBeenCalled();
  });

  test('SdSearchInput renders matching h-10 full-width rounded pill matching SdSelect height and border', () => {
    render(<SdSearchInput placeholder="Search name or login ID" />);
    const input = screen.getByPlaceholderText('Search name or login ID');

    expect(input).toHaveClass('h-10', 'w-full', 'rounded-full', 'border-[1.75px]', 'border-[#111916]');
  });

  test('Users page filter bar aligns Search, Role, Department and Status in equal-width and equal-height grid with inner select arrows', () => {
    const { container } = render(
      <Users
        users={{ data: [], links: [], total: 0 }}
        filters={{}}
        roles={[{ value: 'admin', label: 'Admin' }]}
        departments={[{ id: 1, name: 'Bottom Floor' }]}
      />
    );

    const searchInput = screen.getByPlaceholderText('Search name or login ID');
    const filterBar = container.querySelector('.grid.lg\\:grid-cols-4');

    expect(filterBar).not.toBeNull();
    expect(searchInput).toHaveClass('h-10', 'w-full');

    const filterSelects = filterBar.querySelectorAll('select');
    expect(filterSelects).toHaveLength(3);
    filterSelects.forEach((select) => {
      expect(select).toHaveClass('h-10', 'w-full', 'appearance-none', 'pr-10');
      expect(select.parentElement).toHaveClass('w-full', 'relative');
      expect(select.parentElement.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
    });

    fireEvent.change(filterSelects[0], { target: { value: 'admin' } });
    expect(router.get).toHaveBeenCalledWith(
      '/people/users',
      expect.objectContaining({ role: 'admin' }),
      expect.any(Object)
    );
  });

  test('AppShell House filter uses custom chevron spacing so text does not collide with arrow', () => {
    render(<AppShell breadcrumb="PEOPLE & PLACES / USERS">Body</AppShell>);
    const houseSelect = screen.getByRole('combobox', { name: /House filter/i });

    expect(houseSelect).toHaveClass('appearance-none', 'pr-9');
    expect(houseSelect.parentElement.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
  });
});
