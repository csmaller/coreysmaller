import { apiService } from './api';

export type AnalyticsRange = 1 | 7 | 30;

export interface AnalyticsSummary {
  days?: AnalyticsRange;
  totalViews: number;
  totalVisitors?: number;
  lastSevenDays: { date: string; views: number; visitors?: number }[];
  topPages: { path: string; views: number }[];
  landingPages?: { path: string; views: number }[];
  sources?: { source: string; visits: number; lastSevenDays: number }[];
  content: {
    blogPosts: number;
    publishedPosts: number;
    draftPosts: number;
    videoViews: number;
    audioPlays: number;
    musicPlays: number;
  };
  recordedSince: string | null;
  events?: {
    epk: number;
    songList: number;
    epkLastSevenDays: number;
    songListLastSevenDays: number;
  };
}

export const analyticsService = {
  async recordPageView(path: string, source?: { referrer: string; utmSource: string }): Promise<void> {
    await apiService.post('/analytics/views', {
      path,
      ...(source ? { referrer: source.referrer, utmSource: source.utmSource } : {}),
    });
  },

  async recordEvent(name: 'epk' | 'song-list'): Promise<void> {
    await apiService.post('/analytics/events', { name });
  },

  async getSummary(days: AnalyticsRange = 7): Promise<AnalyticsSummary> {
    const response = await apiService.get<{ data: AnalyticsSummary }>(`/analytics?days=${days}`);
    return response.data;
  },
};
