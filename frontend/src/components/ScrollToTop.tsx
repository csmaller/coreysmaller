import { useEffect, useLayoutEffect } from 'react';
import { useLocation } from 'react-router-dom';

function scrollToTop() {
  const root = document.documentElement;
  const previous = root.style.scrollBehavior;
  root.style.scrollBehavior = 'auto';
  window.scrollTo(0, 0);
  root.style.scrollBehavior = previous;
}

export function ScrollToTop() {
  const { pathname, hash } = useLocation();
  const keepHash = pathname === '/' && hash === '#epk';

  useLayoutEffect(() => {
    if ('scrollRestoration' in window.history) {
      window.history.scrollRestoration = 'manual';
    }
    if (keepHash) return;
    scrollToTop();
  }, [pathname, keepHash]);

  useEffect(() => {
    if (keepHash) return;
    scrollToTop();
  }, [pathname, keepHash]);

  return null;
}
