import React from 'react';

export const UnreadCount: React.FC<{ count: number }> = ({ count }) => {
  if (count < 1) return null;
  const label = count === 1 ? '1 unread message' : `${count} unread messages`;
  return (
    <span
      className="ml-2 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold leading-none text-white"
      aria-label={label}
    >
      {count > 99 ? '99+' : count}
    </span>
  );
};
