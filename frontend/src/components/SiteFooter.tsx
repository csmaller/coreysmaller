import React from 'react';
import { Link, useLocation } from 'react-router-dom';
import { InstagramLink } from './InstagramLink';

function scrollToLogin() {
  const node = document.getElementById('login');
  if (!node || typeof node.scrollIntoView !== 'function') return;
  const reduce = typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  node.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
}

export const SiteFooter: React.FC = () => {
  const location = useLocation();

  return (
    <footer className="site-footer" id="contact">
      <div className="container footer-inner">
        <div className="footer-brand">
          <p className="display footer-name">Corey Smaller<sup>™</sup></p>
          <InstagramLink />
        </div>
        <div className="footer-actions">
          <Link
            className="footer-login mono-label"
            to="/login#login"
            onClick={(event) => {
              if (location.pathname !== '/login') return;
              event.preventDefault();
              scrollToLogin();
            }}
          >
            Login
          </Link>
        </div>
      </div>
    </footer>
  );
};
