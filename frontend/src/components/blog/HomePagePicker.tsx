import React, { useEffect, useState } from 'react';
import { blogService, type HomeFeature } from '../../services/blog';

interface HomePagePickerProps {
  kind: 'post' | 'volume';
  subject: string;
  label: string;
  order?: number;
  selection: HomeFeature[];
  onChange: (kind: 'post' | 'volume', subject: string, sortOrder: number | null) => void;
}

export const HomePagePicker: React.FC<HomePagePickerProps> = ({
  kind,
  subject,
  label,
  order = 0,
  selection,
  onChange,
}) => {
  const current = selection.find((item) => item.kind === kind && item.subject === subject);
  const [draft, setDraft] = useState(order > 0 ? String(order) : '');

  useEffect(() => {
    setDraft(order > 0 ? String(order) : '');
  }, [order]);

  const saveOrder = () => {
    const next = draft.trim() === '' ? 0 : Math.max(0, Math.min(999, Number(draft)));
    if (!Number.isFinite(next) || next === order) {
      setDraft(order > 0 ? String(order) : '');
      return;
    }
    blogService.setWordsOrder(kind, subject, next).catch(() => {
      setDraft(order > 0 ? String(order) : '');
    });
  };

  return (
    <div className="flex items-center gap-3">
      <label className="flex items-center gap-2 text-sm text-gray-700">
        Order
        <input
          type="number"
          min={1}
          max={999}
          inputMode="numeric"
          aria-label={`Words order for ${label}`}
          value={draft}
          onChange={(event) => setDraft(event.target.value)}
          onBlur={saveOrder}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              event.currentTarget.blur();
            }
          }}
          className="w-16 border border-gray-300 rounded px-2 py-1 text-sm"
        />
      </label>
      <label className="flex items-center gap-2 text-sm text-gray-700">
        <input
          type="checkbox"
          checked={Boolean(current)}
          aria-label={`Show ${label} on the home page`}
          onChange={(event) => {
            if (!event.target.checked) {
              onChange(kind, subject, null);
              return;
            }
            const used = new Set(selection.map((item) => item.sortOrder));
            const next = [1, 2, 3].find((slot) => !used.has(slot)) ?? 1;
            onChange(kind, subject, next);
          }}
        />
        Home
      </label>
    </div>
  );
};
