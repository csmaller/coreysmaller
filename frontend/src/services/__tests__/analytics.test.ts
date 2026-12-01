import { analyticsService } from '../analytics';
import { apiService } from '../__mocks__/api';

describe('analyticsService', () => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  it('records a page view and reads the summary envelope', async () => {
    (apiService.get as jest.Mock).mockResolvedValue({
      data: { totalViews: 4, lastSevenDays: [], topPages: [], content: {}, recordedSince: null },
    });

    await analyticsService.recordPageView('/blog');
    await analyticsService.recordPageView('/', { referrer: 'https://www.google.com/', utmSource: '' });
    await analyticsService.recordEvent('epk');
    await analyticsService.recordEvent('song-list');
    const summary = await analyticsService.getSummary();

    expect(apiService.post).toHaveBeenCalledWith('/analytics/views', { path: '/blog' });
    expect(apiService.post).toHaveBeenCalledWith('/analytics/views', {
      path: '/',
      referrer: 'https://www.google.com/',
      utmSource: '',
    });
    expect(apiService.post).toHaveBeenCalledWith('/analytics/events', { name: 'epk' });
    expect(apiService.post).toHaveBeenCalledWith('/analytics/events', { name: 'song-list' });
    expect(apiService.get).toHaveBeenCalledWith('/analytics?days=7');
    expect(summary.totalViews).toBe(4);
  });
});
