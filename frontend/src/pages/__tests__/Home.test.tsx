import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { Home } from '../Home';

jest.mock('../../utils/seo', () => ({
  generateTitle: (title?: string) => title || 'Corey Smaller',
  generateCanonicalUrl: () => 'https://coreysmaller.com',
  generateOpenGraphTags: () => [],
  generateTwitterTags: () => [],
  generateRobotsTag: () => 'index,follow',
}));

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

const getRecentContent = jest.fn();
const getEpk = jest.fn();
const getHome = jest.fn();

jest.mock('../../services/home', () => ({
  homeService: {
    get: (...args: unknown[]) => getHome(...args),
  },
  defaultHomeCopy: {
    about: 'Corey Smaller plays music, skis, and writes about both. He grew up in Massachusetts, lived in Utah from 2006, and moved to Edwards, Colorado in 2026.',
    writing: 'The essays on this site are the outlet. He writes them the same way he writes lyrics: to find out what he actually thinks. The subjects are the music, the mountains, and a life spent between the two.',
  },
  homeParagraphs: (value: string) => value.split(/\n\s*\n/).map((part) => part.trim()).filter(Boolean),
}));

jest.mock('../../services/epk', () => ({
  epkService: {
    get: (...args: unknown[]) => getEpk(...args),
    songListUrl: () => 'http://localhost:3000/api/epk/song-list',
  },
  emptyEpk: () => ({
    bio: '',
    contact: { email: '', phone: '', location: '', note: '' },
    images: [],
    songs: [],
    videos: [],
    audio: [],
  }),
}));

const listGigs = jest.fn();

jest.mock('../../services/gigs', () => ({
  ...jest.requireActual('../../services/gigs'),
  gigsService: {
    list: (...args: unknown[]) => listGigs(...args),
  },
}));

jest.mock('../../services/contentAggregation', () => ({
  contentAggregationService: {
    getRecentContent: (...args: unknown[]) => getRecentContent(...args),
  },
}));

const sample = {
  recentPosts: [
    {
      id: 7,
      title: 'Reflections at 50',
      content: 'A post',
      status: 'published',
      createdAt: new Date('2024-03-01'),
      updatedAt: new Date('2024-03-01'),
      publishedAt: new Date('2024-03-02'),
    },
  ],
  featuredMusic: [
    {
      id: 3,
      title: 'Lovers Eye',
      playCount: 0,
      createdAt: new Date('2023-01-01'),
      updatedAt: new Date('2023-01-01'),
      releaseDate: new Date('2023-06-01'),
      coverArt: 'https://example.com/cover.jpg',
    },
  ],
  latestVideos: [
    {
      id: 4,
      title: 'Icefall',
      description: 'A climb',
      youtubeUrl: 'https://youtube.com/watch?v=abc',
      viewCount: 1,
      createdAt: new Date('2022-11-05'),
      updatedAt: new Date('2022-11-05'),
    },
  ],
  latestAudio: [],
};

function renderHome(path = '/') {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <Home />
    </MemoryRouter>
  );
}

describe('Home', () => {
  beforeEach(() => {
    getRecentContent.mockReset();
    getEpk.mockReset();
    getHome.mockReset();
    listGigs.mockReset();
    listGigs.mockResolvedValue({ upcoming: [], archive: [], success: true });
    getHome.mockResolvedValue({
      about: 'Corey Smaller plays music, skis, and writes about both. He grew up in Massachusetts, lived in Utah from 2006, and moved to Edwards, Colorado in 2026.',
      writing: 'The essays on this site are the outlet. He writes them the same way he writes lyrics: to find out what he actually thinks. The subjects are the music, the mountains, and a life spent between the two.',
    });
    getEpk.mockResolvedValue({
      bio: 'A short bio.',
      contact: { email: 'press@example.com', phone: '', location: 'Edwards, Colorado', note: '' },
      images: [],
      songs: [{ id: 'song-1', title: 'Field Recording' }],
      videos: [],
      audio: [],
    });
  });

  it('renders the poster hero, marquee, about, and footer from the redesign', async () => {
    getRecentContent.mockResolvedValue({
      recentPosts: [],
      featuredMusic: [],
      latestVideos: [],
      latestAudio: [],
    });

    renderHome();

    expect(screen.getByRole('heading', { level: 1, name: /corey smaller/i })).toBeInTheDocument();
    expect(document.querySelector('.hero-eyebrow')).not.toHaveTextContent('Salt Lake City');
    expect(screen.getByRole('link', { name: /^listen$/i })).toHaveAttribute('href', '/audio');
    const heroEpk = document.querySelector('.btn-row a[href="#epk"]');
    expect(heroEpk).toHaveTextContent('EPK');
    expect(heroEpk).toHaveClass('btn-primary');
    expect(heroEpk?.nextElementSibling).toHaveTextContent('Listen');
    expect(screen.getByRole('link', { name: /^watch$/i })).toHaveAttribute('href', '/video');
    expect(screen.getByRole('link', { name: /^read$/i })).toHaveAttribute('href', '/blog');
    expect(document.querySelector('.strip')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.queryByRole('heading', { name: /about/i })).not.toBeInTheDocument();
    expect(screen.queryByText(/moved to Edwards, Colorado in 2026/)).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Music' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Skiing' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Writing' })).not.toBeInTheDocument();
    expect(screen.getByText('The essays on this site are the outlet. He writes them the same way he writes lyrics: to find out what he actually thinks. The subjects are the music, relationships, the mountains, training, and travel.')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'About' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /coreysmaller@gmail.com/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Music' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Contact' })).toHaveAttribute('href', '/contact');
    expect(screen.queryByRole('link', { name: 'Send a note' })).not.toBeInTheDocument();
    const footer = document.querySelector('footer');
    expect(footer).toHaveTextContent('Corey Smaller™');
    const loginLink = screen.getByRole('link', { name: 'Login' });
    expect(loginLink).toHaveAttribute('href', '/login#login');
    expect(loginLink.closest('footer')).not.toBeNull();
    const instagram = screen.getAllByRole('link', { name: 'Instagram' });
    expect(instagram).toHaveLength(2);
    instagram.forEach((link) => {
      expect(link).toHaveAttribute('href', 'https://www.instagram.com/coreshot_music/?utm_source=instagram');
      expect(link).toHaveAttribute('target', '_blank');
    });
    const footerInstagram = instagram.find((link) => link.closest('footer'));
    expect(footerInstagram).toBeTruthy();
    expect(instagram.filter((link) => link.closest('nav'))).toHaveLength(1);
    const name = footer?.querySelector('.footer-name');
    expect(name).not.toBeNull();
    expect(name!.compareDocumentPosition(footerInstagram as Node) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(name?.parentElement).toBe(footerInstagram?.parentElement);
    expect(footerInstagram!.compareDocumentPosition(loginLink) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(screen.queryByText(/\[/)).not.toBeInTheDocument();

    expect(await screen.findByText('No upcoming gigs.')).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Gigs' })).toBeInTheDocument();
    expect(screen.getByText('No audio yet.')).toBeInTheDocument();
    expect(screen.getByText('No video yet.')).toBeInTheDocument();
    expect(screen.getByText('No posts yet.')).toBeInTheDocument();
  });

  it('renders releases, videos, and posts from the api', async () => {
    getRecentContent.mockResolvedValue(sample);
    renderHome();

    expect(await screen.findByText('Lovers Eye')).toBeInTheDocument();
    expect(screen.getByText('2023')).toBeInTheDocument();
    expect(document.querySelector('.release-art img')).toHaveAttribute('src', 'https://example.com/cover.jpg');
    expect(screen.getByText('Icefall')).toBeInTheDocument();
    expect(screen.getByText('A climb')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /reflections at 50/i })).toHaveAttribute('href', '/blog/7');
    expect(screen.queryByText('No audio yet.')).not.toBeInTheDocument();
  });

  it('shows upcoming gigs and leaves past gigs off the home page', async () => {
    getRecentContent.mockResolvedValue({
      recentPosts: [],
      featuredMusic: [],
      latestVideos: [],
      latestAudio: [],
    });
    listGigs.mockResolvedValue({
      upcoming: [{
        id: 4,
        date: '2026-12-20',
        startsAt: '19:00',
        endsAt: '22:30',
        venue: 'The Pearl',
        description: 'Late set',
        flyer: 'https://example.com/flyer.jpg',
      }],
      archive: [{
        id: 2,
        date: '2026-11-01',
        startsAt: '20:00',
        endsAt: '23:00',
        venue: 'Old Room',
        description: null,
        flyer: null,
      }],
      success: true,
    });

    const user = userEvent.setup();
    renderHome();

    expect(await screen.findByRole('button', { name: /the pearl/i })).toBeInTheDocument();
    expect(screen.getByText('Late set')).toBeInTheDocument();
    expect(document.querySelector('.gig-flyer')).toHaveAttribute('src', 'https://example.com/flyer.jpg');
    expect(screen.queryByText('Old Room')).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: /gig schedule/i })).toHaveAttribute('href', '/gigs');

    await user.click(screen.getByRole('button', { name: /the pearl/i }));
    const dialog = screen.getByRole('dialog', { name: 'The Pearl' });
    expect(dialog).toHaveClass('gig-modal');
    expect(dialog.querySelector('.gig-modal-flyer')).toHaveAttribute('src', 'https://example.com/flyer.jpg');
    expect(dialog).toHaveTextContent('Late set');
    expect(dialog).toHaveTextContent('7:00 PM');
    await user.click(screen.getByRole('button', { name: 'Close' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('scrolls to the press kit when the page is opened at #epk', async () => {
    const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});
    jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
      top: 800,
      left: 0,
      right: 0,
      bottom: 900,
      width: 0,
      height: 100,
      x: 0,
      y: 800,
      toJSON() { return {}; },
    });
    getRecentContent.mockResolvedValue({
      recentPosts: [],
      featuredMusic: [],
      latestVideos: [],
      latestAudio: [],
    });

    renderHome('/#epk');

    expect(await screen.findByRole('heading', { name: 'Electronic Press Kit' })).toBeInTheDocument();
    expect(await screen.findByText('A short bio.')).toBeInTheDocument();
    const downloads = screen.getAllByRole('link', { name: 'Download song list' });
    expect(downloads).toHaveLength(2);
    downloads.forEach((link) => {
      expect(link).toHaveAttribute('href', 'http://localhost:3000/api/epk/song-list');
    });
    const heading = screen.getByRole('heading', { name: 'Electronic Press Kit' });
    expect(heading.compareDocumentPosition(downloads[0]) & Node.DOCUMENT_POSITION_FOLLOWING).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    expect(scrollTo).toHaveBeenCalledWith(0, 768);
    scrollTo.mockRestore();
    jest.restoreAllMocks();
  });

  it('shows the saved about and writing blurbs', async () => {
    getHome.mockResolvedValue({
      about: 'First about paragraph.\n\nSecond about paragraph.',
      writing: 'A new writing blurb.',
    });
    getRecentContent.mockResolvedValue({
      recentPosts: [],
      featuredMusic: [],
      latestVideos: [],
      latestAudio: [],
    });

    renderHome();

    expect(screen.queryByText('First about paragraph.')).not.toBeInTheDocument();
    expect(screen.queryByText('Second about paragraph.')).not.toBeInTheDocument();
    expect(screen.queryByText('A new writing blurb.')).not.toBeInTheDocument();
    expect(screen.getByText(/relationships, the mountains, training, and travel/)).toBeInTheDocument();
  });
});
