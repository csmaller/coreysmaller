import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { Gigs } from '../Gigs';

jest.mock('../../contexts/AuthContext', () => ({
  useAuthContext: () => ({
    isAuthenticated: false,
    user: null,
    logout: jest.fn(),
    login: jest.fn(),
    isLoading: false,
    error: null,
    clearError: jest.fn(),
  }),
}));

const listGigs = jest.fn();

jest.mock('../../services/gigs', () => ({
  ...jest.requireActual('../../services/gigs'),
  gigsService: {
    list: (...args: unknown[]) => listGigs(...args),
  },
}));

function stamp(year: number, month: number, day: number) {
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

describe('Gig schedule', () => {
  beforeEach(() => {
    listGigs.mockReset();
  });

  it('frames the flyer modal in gold', () => {
    const poster = readFileSync(resolve(__dirname, '../../gig-poster.css'), 'utf8');
    expect(poster).toMatch(/\.gig-modal\s*\{[^}]*border:\s*3px solid #d4af37;/);
    expect(poster).toMatch(/\.gig-modal\s*\{[^}]*border-radius:\s*8px;/);
  });

  it('shows every gig on its date and opens the same flyer modal', async () => {
    const user = userEvent.setup();
    const now = new Date();
    const upcoming = new Date(now.getFullYear(), now.getMonth(), 20);
    const past = new Date(now.getFullYear(), now.getMonth() - 1, 4);

    listGigs.mockResolvedValue({
      upcoming: [{
        id: 4,
        date: stamp(upcoming.getFullYear(), upcoming.getMonth() + 1, upcoming.getDate()),
        startsAt: '19:00',
        endsAt: '22:30',
        venue: 'The Pearl',
        description: 'Late set',
        flyer: 'https://example.com/flyer.jpg',
      }],
      archive: [{
        id: 2,
        date: stamp(past.getFullYear(), past.getMonth() + 1, past.getDate()),
        startsAt: '20:00',
        endsAt: '23:00',
        venue: 'Old Room',
        description: null,
        flyer: null,
      }],
      success: true,
    });

    render(
      <MemoryRouter>
        <Gigs />
      </MemoryRouter>
    );

    expect(await screen.findByRole('heading', { name: 'Gig schedule' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Gigs' })).toHaveAttribute('href', '/gigs');
    expect(await screen.findByRole('button', { name: /the pearl/i })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /the pearl/i })).toHaveTextContent('7:00 PM');
    expect(screen.queryByRole('button', { name: /old room/i })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Previous month' }));
    expect(screen.getByRole('button', { name: /old room/i })).toHaveTextContent('8:00 PM');

    await user.click(screen.getByRole('button', { name: 'Next month' }));
    await user.click(screen.getByRole('button', { name: /the pearl/i }));
    const dialog = screen.getByRole('dialog', { name: 'The Pearl' });
    expect(dialog).toHaveClass('gig-modal');
    expect(dialog.querySelector('.gig-modal-flyer')).toHaveAttribute('src', 'https://example.com/flyer.jpg');
    expect(dialog).toHaveTextContent('Late set');
  });
});
