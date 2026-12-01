import React, { useId } from 'react';

const INSTAGRAM_URL = 'https://www.instagram.com/coreshot_music/?utm_source=instagram';

export const InstagramLink: React.FC<{ className?: string }> = ({ className }) => {
  const gradientId = `instagram-${useId().replace(/:/g, '')}`;

  return (
    <a
      className={className ? `instagram-link ${className}` : 'instagram-link'}
      href={INSTAGRAM_URL}
      target="_blank"
      rel="noopener noreferrer"
      aria-label="Instagram"
    >
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <defs>
          <radialGradient id={gradientId} cx="30%" cy="110%" r="150%">
            <stop offset="0%" stopColor="#fdf497" />
            <stop offset="45%" stopColor="#fd5949" />
            <stop offset="60%" stopColor="#d6249f" />
            <stop offset="90%" stopColor="#285AEB" />
          </radialGradient>
        </defs>
        <rect x="1.5" y="1.5" width="21" height="21" rx="6" fill={`url(#${gradientId})`} />
        <circle cx="12" cy="12" r="4" fill="none" stroke="#fff" strokeWidth="1.7" />
        <circle cx="17.4" cy="6.6" r="1.15" fill="#fff" />
      </svg>
    </a>
  );
};
