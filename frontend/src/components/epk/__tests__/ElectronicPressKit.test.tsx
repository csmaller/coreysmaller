import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ElectronicPressKit } from '../ElectronicPressKit';

let role: string | null = null;

jest.mock('../../../contexts/AuthContext', () => ({
  useAuthContext: () => ({
    user: role ? { id: 1, email: 'corey@example.com', role } : null,
    isAuthenticated: Boolean(role),
    logout: jest.fn(),
    login: jest.fn(),
    isLoading: false,
    error: null,
    clearError: jest.fn(),
  }),
}));

const getEpk = jest.fn();
const saveSongs = jest.fn();
const recordEvent = jest.fn();

jest.mock('../../../services/analytics', () => ({
  analyticsService: {
    recordEvent: (...args: unknown[]) => recordEvent(...args),
  },
}));

jest.mock('../../../services/epk', () => ({
  epkService: {
    get: (...args: unknown[]) => getEpk(...args),
    songListUrl: () => 'http://localhost:3000/api/epk/song-list',
    saveSongs: (...args: unknown[]) => saveSongs(...args),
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

const kit = {
  bio: '',
  contact: { email: '', phone: '', location: '', note: '' },
  images: [],
  songs: [
    { id: 'song-1', title: '420 Blues', artist: 'Jeffrey Foucault' },
    { id: 'song-2', title: 'Wagon Wheel', artist: 'Old Crow Medicine Show' },
  ],
  videos: [],
  audio: [],
};

describe('ElectronicPressKit songs', () => {
  beforeEach(() => {
    role = null;
    getEpk.mockReset();
    saveSongs.mockReset();
    recordEvent.mockReset();
    recordEvent.mockResolvedValue(undefined);
    getEpk.mockResolvedValue(kit);
  });

  it('leaves the song list as text for visitors', async () => {
    render(<ElectronicPressKit />);

    expect(await screen.findByText('420 Blues — Jeffrey Foucault')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '420 Blues — Jeffrey Foucault' })).not.toBeInTheDocument();
  });

  it('lets an admin open a song and save the edit', async () => {
    role = 'admin';
    const user = userEvent.setup();
    saveSongs.mockResolvedValue({
      ...kit,
      songs: [
        { id: 'song-1', title: 'Althea', artist: 'Grateful Dead' },
        kit.songs[1],
      ],
    });

    render(<ElectronicPressKit />);

    await user.click(await screen.findByRole('button', { name: '420 Blues — Jeffrey Foucault' }));
    const title = screen.getByRole('textbox', { name: 'Song title' });
    await user.clear(title);
    await user.type(title, 'Althea');
    const artist = screen.getByRole('textbox', { name: 'Artist' });
    await user.clear(artist);
    await user.type(artist, 'Grateful Dead');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(saveSongs).toHaveBeenCalledWith([
      { title: 'Althea', artist: 'Grateful Dead' },
      { title: 'Wagon Wheel', artist: 'Old Crow Medicine Show' },
    ]);
    expect(await screen.findByRole('status')).toHaveTextContent('Song saved.');
    expect(screen.getByRole('button', { name: 'Althea — Grateful Dead' })).toBeInTheDocument();
  });

  it('records a song list download from either button', async () => {
    const user = userEvent.setup();
    render(<ElectronicPressKit />);

    expect(await screen.findByText('420 Blues — Jeffrey Foucault')).toBeInTheDocument();
    const downloads = screen.getAllByRole('link', { name: 'Download song list' });
    expect(downloads).toHaveLength(2);
    await user.click(downloads[0]);
    await user.click(downloads[1]);

    expect(recordEvent).toHaveBeenCalledTimes(2);
    expect(recordEvent).toHaveBeenCalledWith('song-list');
  });

  it('shows video above the song list', async () => {
    getEpk.mockResolvedValue({
      ...kit,
      videos: [{ id: 'video-1', title: 'Live at the barn', youtubeUrl: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' }],
    });
    render(<ElectronicPressKit />);

    const video = await screen.findByRole('heading', { name: 'Video' });
    const songs = screen.getByRole('heading', { name: 'Song list' });
    expect(video.compareDocumentPosition(songs) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('opens a full size photo when an image is clicked', async () => {
    const user = userEvent.setup();
    getEpk.mockResolvedValue({
      ...kit,
      images: [
        { id: 'img-1', url: 'https://example.com/main.jpg', alt: 'Main portrait', isMain: true },
        { id: 'img-2', url: 'https://example.com/extra.jpg', alt: 'Extra photo', isMain: false },
      ],
    });
    render(<ElectronicPressKit />);

    const extra = await screen.findByRole('button', { name: 'Extra photo' });
    expect(extra).toHaveClass('epk-zoom');
    await user.click(extra);

    const dialog = screen.getByRole('dialog', { name: 'Extra photo' });
    expect(dialog.querySelector('img')).toHaveAttribute('src', 'https://example.com/extra.jpg');
    expect(dialog.querySelector('.epk-lightbox-frame')).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Close' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('opens a video from a three-up grid', async () => {
    const user = userEvent.setup();
    getEpk.mockResolvedValue({
      ...kit,
      videos: [
        { id: 'video-1', title: 'Live at the barn', youtubeUrl: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' },
        { id: 'video-2', title: 'Second song', youtubeUrl: 'https://www.youtube.com/watch?v=abcdefghijk' },
        { id: 'video-3', title: 'Third song', youtubeUrl: 'https://youtu.be/zzzzzzzzzzz' },
      ],
    });
    render(<ElectronicPressKit />);

    const first = await screen.findByRole('button', { name: 'Live at the barn' });
    expect(first.parentElement).toHaveClass('epk-videos');
    expect(first.querySelector('img')).toHaveAttribute('src', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
    await user.click(first);

    const dialog = screen.getByRole('dialog', { name: 'Live at the barn' });
    expect(dialog.querySelector('iframe')).toHaveAttribute('src', expect.stringContaining('https://www.youtube.com/embed/dQw4w9WgXcQ'));
    expect(dialog.querySelector('iframe')).toHaveAttribute('src', expect.stringContaining('autoplay=1'));
    fireEvent.click(dialog);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });
});
