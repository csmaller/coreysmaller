import React, { useEffect, useState } from 'react';
import { AdminNavigation } from '../components/admin';
import { analyticsService, type AnalyticsRange, type AnalyticsSummary } from '../services/analytics';

const RANGES: AnalyticsRange[] = [1, 7, 30];
type Metric = 'visitors' | 'views';

export const AdminAnalytics: React.FC = () => {
  const [days, setDays] = useState<AnalyticsRange>(7);
  const [metric, setMetric] = useState<Metric>('views');
  const [summary, setSummary] = useState<AnalyticsSummary | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    setError(null);
    analyticsService.getSummary(days)
      .then((next) => {
        if (active) setSummary(next);
      })
      .catch(() => {
        if (active) setError('Failed to load analytics');
      });
    return () => {
      active = false;
    };
  }, [days]);

  const series = summary?.lastSevenDays ?? [];
  const countFor = (day: { views: number; visitors?: number }) => metric === 'visitors' ? (day.visitors ?? 0) : day.views;
  const maxDay = Math.max(1, ...series.map(countFor));
  const rangeLabel = days === 1 ? 'Last day' : `Last ${days} days`;
  const metricLabel = metric === 'visitors' ? 'Visitors' : 'Page views';
  const pages = metric === 'visitors' ? (summary?.landingPages ?? []) : (summary?.topPages ?? []);

  return (
    <div className="min-h-screen bg-gray-50">
      <AdminNavigation />
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">Site Analytics</h1>
        <p className="text-gray-600 mb-4">
          Visitors are counted once per browser session. Page views count each page opened in that session. EPK visits and song list downloads are counted each time.
        </p>
        <div className="flex flex-wrap items-center gap-6 mb-8">
        <div className="flex gap-2" role="group" aria-label="Count">
          {(['visitors', 'views'] as Metric[]).map((choice) => (
            <button
              key={choice}
              type="button"
              aria-pressed={metric === choice}
              onClick={() => setMetric(choice)}
              className={`px-4 py-2 rounded-md text-sm font-medium border ${metric === choice ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'}`}
            >
              {choice === 'visitors' ? 'Visitors' : 'Page views'}
            </button>
          ))}
        </div>
        <div className="flex gap-2" role="group" aria-label="Date range">
          {RANGES.map((range) => (
            <button
              key={range}
              type="button"
              aria-pressed={days === range}
              onClick={() => setDays(range)}
              className={`px-4 py-2 rounded-md text-sm font-medium border ${days === range ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'}`}
            >
              {range} {range === 1 ? 'day' : 'days'}
            </button>
          ))}
        </div>
        </div>

        {error ? <p className="text-red-600">{error}</p> : null}
        {!summary && !error ? <p className="text-gray-600">Loading</p> : null}

        {summary ? (
          <div className="space-y-8">
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
              <Stat label={metricLabel} value={metric === 'visitors' ? (summary.totalVisitors ?? 0) : summary.totalViews} />
              <Stat label="EPK visits" value={summary.events?.epk ?? 0} />
              <Stat label="Song list downloads" value={summary.events?.songList ?? 0} />
              <Stat label="Published posts" value={summary.content.publishedPosts} />
              <Stat label="Video views" value={summary.content.videoViews} />
              <Stat label="Audio plays" value={summary.content.audioPlays + summary.content.musicPlays} />
            </div>

            <section className="bg-white p-6 rounded-lg shadow-sm border">
              <h2 className="text-lg font-semibold mb-4">{rangeLabel}: {metricLabel}</h2>
              <div className={`flex items-end h-40 pt-8 box-content ${days > 7 ? 'gap-1' : 'gap-3'}`}>
                {series.map((day, index) => (
                  <div
                    key={day.date}
                    tabIndex={0}
                    aria-label={`${day.date}: ${countFor(day)} ${metricLabel.toLowerCase()}`}
                    className="group relative flex-1 flex flex-col items-center justify-end h-full min-w-0 outline-none"
                  >
                    <div className="relative w-full" style={{ height: `${Math.max(4, (countFor(day) / maxDay) * 100)}%` }}>
                      <span className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 flex-col items-center rounded bg-gray-900 px-2 py-1 text-white group-hover:flex group-focus-visible:flex">
                        <span className="text-sm font-semibold leading-none">{countFor(day)}</span>
                        <span className="mt-1 text-[10px] leading-none text-gray-300">{day.date.slice(5)}</span>
                      </span>
                      <div className="h-full w-full bg-purple-600" />
                    </div>
                    <span className="text-xs text-gray-500 mt-2">
                      {days <= 7 || index % 5 === 0 || index === series.length - 1 ? day.date.slice(5) : ''}
                    </span>
                  </div>
                ))}
              </div>
            </section>

            <section className="bg-white p-6 rounded-lg shadow-sm border">
              <h2 className="text-lg font-semibold mb-2">Where visits come from</h2>
              <p className="text-sm text-gray-500 mb-4">
                Google, Instagram, and other sites are named when the browser says where it came from. Add ?utm_source=instagram to a link when that app hides the source.
              </p>
              {(summary.sources ?? []).length === 0 ? (
                <p className="text-gray-600">No sources yet. They show up after someone opens the site.</p>
              ) : (
                <ul className="divide-y">
                  {(summary.sources ?? []).map((source) => (
                    <li key={source.source} className="flex justify-between gap-4 py-3">
                      <span>{source.source}</span>
                      <span className="text-gray-600 text-right">{source.visits}</span>
                    </li>
                  ))}
                </ul>
              )}
            </section>

            <section className="bg-white p-6 rounded-lg shadow-sm border">
              <h2 className="text-lg font-semibold mb-4">{metric === 'visitors' ? 'Landing pages' : 'Top pages'}</h2>
              {pages.length === 0 ? (
                <p className="text-gray-600">No visits yet. They show up after someone opens a public page.</p>
              ) : (
                <ul className="divide-y">
                  {pages.map((page) => (
                    <li key={page.path} className="flex justify-between py-3">
                      <span>{page.path}</span>
                      <span className="text-gray-600">{page.views}</span>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </div>
        ) : null}
      </div>
    </div>
  );
};

const Stat: React.FC<{ label: string; value: number; note?: string }> = ({ label, value, note }) => (
  <div className="bg-white p-6 rounded-lg shadow-sm border">
    <p className="text-sm text-gray-600">{label}</p>
    <p className="text-3xl font-semibold text-gray-900">{value}</p>
    {note ? <p className="text-sm text-gray-500 mt-1">{note}</p> : null}
  </div>
);
