import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import EditUser from '@/Pages/Admin/EditUser';
import ClientsSuppliers from '@/Pages/Masters/ClientsSuppliers';
import DeliveryPersons from '@/Pages/Masters/DeliveryPersons';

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

describe('Phone input 10-digit numeric cap', () => {
  test('EditUser phone input strips non-digits and caps at 10 numbers', () => {
    render(<EditUser departments={[]} houses={[]} />);
    const phoneInput = screen.getByLabelText(/Phone/i);
    expect(phoneInput).toHaveAttribute('maxLength', '10');

    fireEvent.change(phoneInput, { target: { value: '7346234523745324582' } });
    expect(phoneInput).toHaveValue('7346234523');

    fireEvent.change(phoneInput, { target: { value: '98abc123456789' } });
    expect(phoneInput).toHaveValue('9812345678');
  });

  test('ClientsSuppliers modal phone input strips non-digits and caps at 10 numbers', () => {
    render(<ClientsSuppliers parties={{ data: [], links: [] }} counts={{ client: 0, supplier: 0 }} />);
    fireEvent.click(screen.getByRole('button', { name: /\+ ADD CLIENT/i }));

    const phoneInput = screen.getByLabelText(/Phone/i);
    expect(phoneInput).toHaveAttribute('maxLength', '10');

    fireEvent.change(phoneInput, { target: { value: '123456789012345' } });
    expect(phoneInput).toHaveValue('1234567890');
  });

  test('DeliveryPersons modal phone input strips non-digits and caps at 10 numbers', () => {
    render(<DeliveryPersons deliveryPersons={{ data: [], links: [] }} houses={[]} />);
    fireEvent.click(screen.getByRole('button', { name: /\+ ADD DELIVERY PERSON/i }));

    const phoneInput = screen.getByLabelText(/Phone/i);
    expect(phoneInput).toHaveAttribute('maxLength', '10');

    fireEvent.change(phoneInput, { target: { value: '+91-987654321099' } });
    expect(phoneInput).toHaveValue('9198765432');
  });
});
