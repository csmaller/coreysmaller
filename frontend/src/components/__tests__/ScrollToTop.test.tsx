import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes, Link } from 'react-router-dom';
import { ScrollToTop } from '../ScrollToTop';

describe('ScrollToTop', () => {
  it('scrolls to the top when a home page story opens', async () => {
    const user = userEvent.setup();
    const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});

    render(
      <MemoryRouter initialEntries={['/']}>
        <ScrollToTop />
        <Routes>
          <Route path="/" element={<Link to="/blog/7">Canines And Swines</Link>} />
          <Route path="/blog/:id" element={<h1>Canines And Swines</h1>} />
        </Routes>
      </MemoryRouter>
    );

    scrollTo.mockClear();
    await user.click(screen.getByRole('link', { name: 'Canines And Swines' }));

    expect(scrollTo).toHaveBeenCalledWith(0, 0);
    expect(screen.getByRole('heading', { name: 'Canines And Swines' })).toBeInTheDocument();
    scrollTo.mockRestore();
  });

  it.each([
    ['/video', 'Sights'],
    ['/audio', 'Sounds'],
  ])('scrolls to the top when %s opens', async (path, title) => {
    const user = userEvent.setup();
    const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});

    render(
      <MemoryRouter initialEntries={['/']}>
        <ScrollToTop />
        <Routes>
          <Route path="/" element={<Link to={path}>{title}</Link>} />
          <Route path={path} element={<h1>{title}</h1>} />
        </Routes>
      </MemoryRouter>
    );

    scrollTo.mockClear();
    await user.click(screen.getByRole('link', { name: title }));

    expect(scrollTo).toHaveBeenCalledWith(0, 0);
    expect(screen.getByRole('heading', { name: title })).toBeInTheDocument();
    scrollTo.mockRestore();
  });

  it('does not jump to the top when the press kit hash opens', async () => {
    const user = userEvent.setup();
    const scrollTo = jest.spyOn(window, 'scrollTo').mockImplementation(() => {});

    render(
      <MemoryRouter initialEntries={['/blog']}>
        <ScrollToTop />
        <Routes>
          <Route path="/blog" element={<Link to="/#epk">EPK</Link>} />
          <Route path="/" element={<h1>Home</h1>} />
        </Routes>
      </MemoryRouter>
    );

    scrollTo.mockClear();
    await user.click(screen.getByRole('link', { name: 'EPK' }));

    expect(screen.getByRole('heading', { name: 'Home' })).toBeInTheDocument();
    expect(scrollTo).not.toHaveBeenCalled();
    scrollTo.mockRestore();
  });
});
