import React from 'react';
import { render, screen, fireEvent, act } from '@testing-library/react';
import gsap from 'gsap';
import { SdToastStack } from '@/components/ui/SdToastStack';
import { extractServerNotifications, notifyError, notifySuccess } from '@/lib/notifications';
import Houses from '@/Pages/Admin/Houses';

jest.mock('gsap', () => {
  const createTimelineMock = () => {
    const tl = {
      fromTo: jest.fn().mockReturnThis(),
      to: jest.fn().mockReturnThis(),
      pause: jest.fn().mockReturnThis(),
      resume: jest.fn().mockReturnThis(),
      kill: jest.fn(),
    };
    return tl;
  };

  return {
    __esModule: true,
    default: {
      context: jest.fn((fn) => {
        fn();
        return { revert: jest.fn() };
      }),
      timeline: jest.fn(() => createTimelineMock()),
      fromTo: jest.fn(() => ({ kill: jest.fn() })),
      to: jest.fn(() => ({ kill: jest.fn() })),
    },
  };
});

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
      notifications: global.__MOCK_NOTIFICATIONS__,
      flash: global.__MOCK_FLASH__ || {},
      errors: global.__MOCK_ERRORS__ || {},
    },
    url: '/people/houses',
  }),
}));

describe('Top-right GSAP Notification Panel & Centralized Queue', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    global.__MOCK_NOTIFICATIONS__ = undefined;
    global.__MOCK_FLASH__ = {};
    global.__MOCK_ERRORS__ = {};
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  test('extractServerNotifications deduplicates identical messages across notifications, flash, and errors', () => {
    const result = extractServerNotifications({
      notifications: [
        { id: 'n-1', type: 'success', message: 'Products imported successfully.' },
        { id: 'n-2', type: 'error', message: 'Main House still holds 10.0 kg.' },
      ],
      flash: {
        success: 'Products imported successfully.',
        error: 'Main House still holds 10.0 kg.',
      },
      errors: {
        house: 'Main House still holds 10.0 kg.',
        name: 'House name is required.',
      },
    });

    expect(result).toHaveLength(3);
    expect(result.map((r) => r.message)).toEqual([
      'Products imported successfully.',
      'Main House still holds 10.0 kg.',
      'House name is required.',
    ]);
  });

  test('renders dynamic top-right corner popups with GSAP side entrance, countdown bar, second-to-second fade, hover pause, and upward exit', () => {
    jest.useFakeTimers();

    render(
      <SdToastStack
        serverNotifications={[
          { id: 's-1', type: 'success', message: 'Products imported successfully.' },
          { id: 'e-1', type: 'error', message: 'Duplicate code on row 3.' },
        ]}
      />
    );

    const stack = screen.getByTestId('toast-stack');
    expect(stack).toHaveClass('fixed', 'top-4', 'right-4');

    const alerts = screen.getAllByRole('alert');
    expect(alerts).toHaveLength(2);
    expect(alerts[0]).toHaveTextContent('Products imported successfully.');
    expect(alerts[1]).toHaveTextContent('Duplicate code on row 3.');

    // Progress countdown line element present inside each popup
    expect(alerts[0].querySelector('[data-toast-progress]')).toBeInTheDocument();

    // GSAP entrance + countdown timeline invoked
    expect(gsap.fromTo).toHaveBeenCalled();
    expect(gsap.timeline).toHaveBeenCalled();
    const firstTimeline = gsap.timeline.mock.results[0].value;
    expect(firstTimeline.to).toHaveBeenCalledWith(
      expect.anything(),
      expect.objectContaining({
        keyframes: expect.arrayContaining([
          expect.objectContaining({ opacity: expect.any(Number) }),
        ]),
      }),
      0
    );

    // Hover pauses countdown and restores crisp opacity
    fireEvent.mouseEnter(alerts[0]);
    expect(firstTimeline.pause).toHaveBeenCalled();
    expect(gsap.to).toHaveBeenCalledWith(
      alerts[0],
      expect.objectContaining({ opacity: 1 })
    );

    fireEvent.mouseLeave(alerts[0]);
    expect(firstTimeline.resume).toHaveBeenCalled();

    // Manual CLOSE triggers upward GSAP exit and removes card
    fireEvent.click(alerts[1].querySelector('button[aria-label="Close notice"]'));
    expect(alerts[1]).toHaveAttribute('data-alert-phase', 'closing');
    expect(gsap.to).toHaveBeenCalledWith(
      alerts[1],
      expect.objectContaining({ y: expect.any(Number), opacity: 0 })
    );

    act(() => {
      jest.advanceTimersByTime(350);
    });
    expect(screen.getAllByRole('alert')).toHaveLength(1);

    // 350ms already elapsed on alerts[0] while waiting for alerts[1] exit, so ~5650ms remains
    act(() => {
      jest.advanceTimersByTime(5650);
    });
    expect(screen.getByRole('alert')).toHaveAttribute('data-alert-phase', 'closing');

    act(() => {
      jest.advanceTimersByTime(350);
    });
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  test('imperative notifySuccess and notifyError push live messages into the mounted top-right toast stack', () => {
    render(<SdToastStack />);

    act(() => {
      notifySuccess('Excel rows imported cleanly.');
      notifyError('Upload failed.');
    });

    const alerts = screen.getAllByRole('alert');
    expect(alerts).toHaveLength(2);
    expect(alerts[0]).toHaveTextContent('Excel rows imported cleanly.');
    expect(alerts[1]).toHaveTextContent('Upload failed.');
  });

  test('Houses page delegates notifications strictly to the top-right AppShell toast stack without inline page alert duplication', () => {
    global.__MOCK_NOTIFICATIONS__ = [
      { id: 'h-1', type: 'error', message: 'Main House still holds 1,340.5 kg. Move the stock before deleting.' },
    ];
    global.__MOCK_ERRORS__ = {
      house: 'Main House still holds 1,340.5 kg. Move the stock before deleting.',
    };

    render(<Houses houses={[]} filters={{}} />);

    const stack = screen.getByTestId('toast-stack');
    expect(stack).toHaveClass('fixed', 'top-4', 'right-4');
    const alerts = screen.getAllByRole('alert');
    expect(alerts).toHaveLength(1);
    expect(stack).toContainElement(alerts[0]);
  });
});
