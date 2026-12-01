import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { Navigation } from '../Navigation';

const logout = jest.fn();
let authenticated = false;

jest.mock('../../contexts/AuthContext', () => ({
  useAuthContext: () => ({
    isAuthenticated: authenticated,
    user: authenticated ? { id: 1, email: 'corey@example.com', role: 'admin' } : null,
    logout,
    login: jest.fn(),
    isLoading: false,
    error: null,
    clearError: jest.fn(),
  }),
}));

function renderNav(path = '/') {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Navigation />
    </MemoryRouter>
  );
}

describe('Navigation', () => {
  beforeEach(() => {
    authenticated = false;
    logout.mockReset();
  });

  it('renders the poster logo and public sections', () => {
    renderNav();

    expect(screen.getByRole('link', { name: /c\. smaller/i })).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: 'Sounds' })).toHaveAttribute('href', '/audio');
    expect(screen.queryByRole('link', { name: 'Music' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sights' })).toHaveAttribute('href', '/video');
    expect(screen.getByRole('link', { name: 'Words' })).toHaveAttribute('href', '/blog');
    expect(screen.getByRole('link', { name: 'Gigs' })).toHaveAttribute('href', '/gigs');
    expect(screen.getByRole('link', { name: 'EPK' })).toHaveAttribute('href', '/#epk');
    expect(screen.queryByRole('link', { name: 'About' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Contact' })).toHaveAttribute('href', '/contact');
    expect(screen.getByRole('link', { name: 'Instagram' })).toHaveAttribute('href', 'https://www.instagram.com/coreshot_music/?utm_source=instagram');
    expect(screen.queryByRole('link', { name: 'coreysmaller@gmail.com' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Login' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /logout/i })).not.toBeInTheDocument();
  });

  it('scrolls to the press kit instead of another section', async () => {
    const user = userEvent.setup();
    const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});
    const epk = document.createElement('section');
    epk.id = 'epk';
    document.body.appendChild(epk);
    jest.spyOn(epk, 'getBoundingClientRect').mockReturnValue({
      top: 1400,
      left: 0,
      right: 0,
      bottom: 1800,
      width: 0,
      height: 400,
      x: 0,
      y: 1400,
      toJSON() { return {}; },
    });

    renderNav('/');
    await user.click(screen.getByRole('link', { name: 'EPK' }));

    expect(scrollTo).toHaveBeenCalledWith(0, 1368);
    epk.remove();
    scrollTo.mockRestore();
  });

  it('marks the current section', () => {
    renderNav('/blog');
    expect(screen.getByRole('link', { name: 'Words' })).toHaveClass('is-active');
  });

  it('shows the dashboard and logout for a signed-in admin', async () => {
    authenticated = true;
    const user = userEvent.setup();
    renderNav();

    expect(screen.getByTestId('dashboard-link')).toHaveAttribute('href', '/admin');
    expect(screen.queryByRole('link', { name: 'Login' })).not.toBeInTheDocument();
    const logoutButton = screen.getByRole('button', { name: /logout/i });
    const instagram = screen.getByRole('link', { name: 'Instagram' });
    expect(instagram).toHaveAttribute('href', 'https://www.instagram.com/coreshot_music/?utm_source=instagram');
    expect(logoutButton.compareDocumentPosition(instagram) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    await user.click(screen.getByRole('button', { name: /logout/i }));
    expect(logout).toHaveBeenCalled();
  });
});
