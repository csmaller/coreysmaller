import { render, screen, fireEvent } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { AdminEpk } from '../AdminEpk';

jest.mock('../../contexts/AuthContext', () => ({
  useAuthContext: () => ({
    isAuthenticated: true,
    user: { id: 1, email: 'corey@example.com', role: 'admin' },
    logout: jest.fn(),
    login: jest.fn(),
    isLoading: false,
    error: null,
    clearError: jest.fn(),
  }),
}));

const getEpk = jest.fn();
const saveSongs = jest.fn();
const reorderImages = jest.fn();

jest.mock('../../services/epk', () => ({
  epkService: {
    get: (...args: unknown[]) => getEpk(...args),
    saveProfile: jest.fn(),
    saveSongs: (...args: unknown[]) => saveSongs(...args),
    uploadImages: jest.fn(),
    reorderImages: (...args: unknown[]) => reorderImages(...args),
    makeMain: jest.fn(),
    deleteImage: jest.fn(),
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

describe('AdminEpk', () => {
  beforeEach(() => {
    getEpk.mockReset();
    saveSongs.mockReset();
    reorderImages.mockReset();
    getEpk.mockResolvedValue({
      bio: 'Press bio',
      contact: { email: 'press@example.com', phone: '555-0100', location: 'Edwards', note: 'Bookings' },
      images: [{ id: 'img-1', url: 'https://example.com/me.jpg', alt: 'Corey Smaller', isMain: true }],
      songs: [
        { id: 'song-1', title: 'Lovers Eye', artist: 'Corey Smaller' },
        { id: 'song-2', title: 'Wagon Wheel', artist: 'Old Crow Medicine Show' },
      ],
      videos: [],
      audio: [],
    });
  });

  it('loads the editable bio, photos, song list, and contact fields', async () => {
    render(
      <MemoryRouter>
        <AdminEpk />
      </MemoryRouter>
    );

    expect(await screen.findByDisplayValue('Press bio')).toBeInTheDocument();
    expect(screen.getByLabelText('Email')).toHaveValue('press@example.com');
    expect(screen.getByLabelText('Phone')).toHaveValue('555-0100');
    expect(screen.getByLabelText('Location')).toHaveValue('Edwards');
    expect(screen.getByLabelText('Upload photos')).toBeInTheDocument();
    expect(screen.getByText('Add another photo')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Corey Smaller' })).toHaveAttribute('src', 'https://example.com/me.jpg');
    expect(screen.getByDisplayValue('Lovers Eye')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save song list' })).toBeInTheDocument();
    expect(screen.getByRole('checkbox', { name: 'Select Lovers Eye' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Delete selected' })).toBeDisabled();
  });

  it('deletes the checked songs', async () => {
    const user = userEvent.setup();
    saveSongs.mockResolvedValue({
      bio: 'Press bio',
      contact: { email: 'press@example.com', phone: '555-0100', location: 'Edwards', note: 'Bookings' },
      images: [],
      songs: [{ id: 'song-2', title: 'Wagon Wheel', artist: 'Old Crow Medicine Show' }],
      videos: [],
      audio: [],
    });

    render(
      <MemoryRouter>
        <AdminEpk />
      </MemoryRouter>
    );

    await user.click(await screen.findByRole('checkbox', { name: 'Select Lovers Eye' }));
    await user.click(screen.getByRole('button', { name: 'Delete selected' }));

    expect(saveSongs).toHaveBeenCalledWith([
      { title: 'Wagon Wheel', artist: 'Old Crow Medicine Show' },
    ]);
    expect(await screen.findByRole('status')).toHaveTextContent('Selected songs deleted.');
    expect(screen.queryByDisplayValue('Lovers Eye')).not.toBeInTheDocument();
  });

  it('makes the photo dropped in the top left the main image', async () => {
    getEpk.mockResolvedValue({
      bio: 'Press bio',
      contact: { email: '', phone: '', location: '', note: '' },
      images: [
        { id: 'img-1', url: 'https://example.com/a.jpg', alt: 'First', isMain: true },
        { id: 'img-2', url: 'https://example.com/b.jpg', alt: 'Second', isMain: false },
        { id: 'img-3', url: 'https://example.com/c.jpg', alt: 'Third', isMain: false },
      ],
      songs: [],
      videos: [],
      audio: [],
    });
    reorderImages.mockImplementation(async (ids: string[]) => ({
      bio: 'Press bio',
      contact: { email: '', phone: '', location: '', note: '' },
      images: [
        { id: 'img-3', url: 'https://example.com/c.jpg', alt: 'Third', isMain: true },
        { id: 'img-1', url: 'https://example.com/a.jpg', alt: 'First', isMain: false },
        { id: 'img-2', url: 'https://example.com/b.jpg', alt: 'Second', isMain: false },
      ].sort((left, right) => ids.indexOf(left.id) - ids.indexOf(right.id)).map((image, index) => ({ ...image, isMain: index === 0 })),
      songs: [],
      videos: [],
      audio: [],
    }));

    render(
      <MemoryRouter>
        <AdminEpk />
      </MemoryRouter>
    );

    const third = await screen.findByRole('img', { name: 'Third' });
    const firstFigure = screen.getByRole('img', { name: 'First' }).closest('figure');
    expect(firstFigure).not.toBeNull();
    fireEvent.dragStart(third);
    fireEvent.dragOver(firstFigure as HTMLElement);
    fireEvent.drop(firstFigure as HTMLElement);

    expect(reorderImages).toHaveBeenCalledWith(['img-3', 'img-1', 'img-2']);
    expect(await screen.findByText('Main photo')).toBeInTheDocument();
    const photos = screen.getAllByRole('img');
    expect(photos[0]).toHaveAttribute('alt', 'Third');
  });
});
