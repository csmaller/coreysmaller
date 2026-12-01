import React, { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { Navigation } from './Navigation';
import { SiteFooter } from './SiteFooter';
import { analyticsService } from '../services/analytics';

interface LayoutProps {
  children: React.ReactNode;
}

const TrackPageView: React.FC = () => {
  const location = useLocation();

  useEffect(() => {
    const path = location.pathname;
    if (path.startsWith('/admin') || path === '/login') {
      return;
    }
    const key = `viewed:${path}`;
    if (sessionStorage.getItem(key)) {
      return;
    }
    sessionStorage.setItem(key, '1');
    const sourceKey = 'source-recorded';
    const firstVisit = !sessionStorage.getItem(sourceKey);
    if (firstVisit) {
      sessionStorage.setItem(sourceKey, '1');
    }
    const utmSource = new URLSearchParams(location.search).get('utm_source') ?? '';
    analyticsService.recordPageView(path, firstVisit ? {
      referrer: document.referrer,
      utmSource,
    } : undefined).catch(() => {});
  }, [location.pathname, location.search]);

  useEffect(() => {
    if (location.pathname !== '/' || location.hash !== '#epk') {
      return;
    }
    analyticsService.recordEvent('epk').catch(() => {});
  }, [location.pathname, location.hash]);

  return null;
};

export const Layout: React.FC<LayoutProps> = ({ children }) => {
  return (
    <>
      <TrackPageView />
    <div>
      <Navigation />
      <main>{children}</main>
      <SiteFooter />
    </div>
    </>
  );
};
