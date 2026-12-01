import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { Layout } from '../Layout';

const recordEvent = jest.fn();
const recordPageView = jest.fn();

jest.mock('../../services/analytics', () => ({
  analyticsService: {
    recordEvent: (...args: unknown[]) => recordEvent(...args),
    recordPageView: (...args: unknown[]) => recordPageView(...args),
  },
}));

jest.mock('../../contexts/AuthContext', () => ({
  useAuthContext: () => ({
    isAuthenticated: false,
    user: null,
    logout: jest.fn(),
  }),
}));

function renderLayout(path: string) {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Layout>
        <section id="epk">Press kit</section>
      </Layout>
    </MemoryRouter>
  );
}

describe('Layout analytics', () => {
  beforeEach(() => {
    recordEvent.mockReset();
    recordPageView.mockReset();
    recordEvent.mockResolvedValue(undefined);
    recordPageView.mockResolvedValue(undefined);
    sessionStorage.clear();
    Object.defineProperty(document, 'referrer', {
      configurable: true,
      get: () => '',
    });
  });

  it('records an EPK visit when the page opens on the press kit', async () => {
    renderLayout('/#epk');

    expect(await screen.findByText('Press kit')).toBeInTheDocument();
    expect(recordEvent).toHaveBeenCalledWith('epk');
  });

  it('records an EPK visit when the EPK link is chosen', async () => {
    const user = userEvent.setup();
    renderLayout('/');

    await user.click(screen.getByRole('link', { name: 'EPK' }));

    expect(recordEvent).toHaveBeenCalledWith('epk');
  });

  it('does not record an EPK visit on other pages', () => {
    renderLayout('/blog');

    expect(recordEvent).not.toHaveBeenCalled();
  });

  it('records the referring site on the first page of a session', () => {
    Object.defineProperty(document, 'referrer', {
      configurable: true,
      get: () => 'https://www.google.com/search?q=corey',
    });
    renderLayout('/blog?utm_source=instagram');

    expect(recordPageView).toHaveBeenCalledWith('/blog', {
      referrer: 'https://www.google.com/search?q=corey',
      utmSource: 'instagram',
    });
  });
});
