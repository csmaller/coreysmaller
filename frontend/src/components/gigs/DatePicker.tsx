import React, { useEffect, useRef, useState } from 'react';

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

function displayDate(value: string): string {
  const [year, month, day] = value.split('-');
  if (!year || !month || !day) return '';
  return `${month}/${day}/${year}`;
}

function monthOf(value: string): { year: number; month: number } {
  const [year, month] = value.split('-').map(Number);
  if (year && month) return { year, month: month - 1 };
  const now = new Date();
  return { year: now.getFullYear(), month: now.getMonth() };
}

function stamp(year: number, month: number, day: number): string {
  return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function monthCells(year: number, month: number): Array<{ key: string; day: number } | null> {
  const firstWeekday = new Date(year, month, 1).getDay();
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const cells: Array<{ key: string; day: number } | null> = [];
  for (let index = 0; index < firstWeekday; index += 1) cells.push(null);
  for (let day = 1; day <= daysInMonth; day += 1) {
    cells.push({ key: stamp(year, month, day), day });
  }
  return cells;
}

export const DatePicker: React.FC<{
  value: string;
  onChange: (value: string) => void;
  required?: boolean;
}> = ({ value, onChange, required = false }) => {
  const [open, setOpen] = useState(false);
  const [cursor, setCursor] = useState(() => monthOf(value));
  const rootRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onPointer = (event: MouseEvent) => {
      if (!rootRef.current?.contains(event.target as Node)) setOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onPointer);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onPointer);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  const toggle = () => {
    setCursor(monthOf(value));
    setOpen((current) => !current);
  };

  const title = new Date(cursor.year, cursor.month, 1).toLocaleDateString('en-US', {
    month: 'long',
    year: 'numeric',
  });
  const shift = (amount: number) => {
    const next = new Date(cursor.year, cursor.month + amount, 1);
    setCursor({ year: next.getFullYear(), month: next.getMonth() });
  };

  return (
    <div className="relative mt-1" ref={rootRef}>
      <button
        type="button"
        className="flex w-full items-center justify-between border border-gray-300 rounded-md px-3 py-2 text-left bg-white"
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={value ? `Choose a date, ${displayDate(value)}` : 'Choose a date, mm/dd/yyyy'}
        onClick={toggle}
      >
        <span className={value ? 'text-gray-900' : 'text-gray-400'}>{value ? displayDate(value) : 'mm/dd/yyyy'}</span>
        <svg aria-hidden="true" viewBox="0 0 24 24" className="h-5 w-5 text-gray-500" fill="none" stroke="currentColor" strokeWidth="1.8">
          <rect x="3" y="5" width="18" height="16" rx="2" />
          <path d="M3 10h18M8 3v4M16 3v4" />
        </svg>
      </button>
      <input
        required={required}
        value={value}
        onChange={() => undefined}
        tabIndex={-1}
        aria-hidden="true"
        style={{ position: 'absolute', width: 1, height: 1, padding: 0, margin: -1, overflow: 'hidden', clip: 'rect(0, 0, 0, 0)', border: 0 }}
      />
      {open ? (
        <div
          role="dialog"
          aria-label="Choose a date"
          className="absolute left-0 top-full z-20 mt-1 w-72 rounded-md border border-gray-200 bg-white p-3 shadow-lg"
        >
          <div className="mb-2 flex items-center justify-between gap-2">
            <button type="button" className="px-2 py-1 text-gray-700" aria-label="Previous month" onClick={() => shift(-1)}>
              ←
            </button>
            <p className="text-sm font-medium text-gray-900">{title}</p>
            <button type="button" className="px-2 py-1 text-gray-700" aria-label="Next month" onClick={() => shift(1)}>
              →
            </button>
          </div>
          <div className="grid grid-cols-7 gap-1 text-center text-xs text-gray-500" style={{ display: 'grid', gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}>
            {WEEKDAYS.map((day) => <div key={day}>{day}</div>)}
          </div>
          <div className="mt-1 grid grid-cols-7 gap-1" style={{ display: 'grid', gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}>
            {monthCells(cursor.year, cursor.month).map((cell, index) => (
              cell ? (
                <button
                  key={cell.key}
                  type="button"
                  aria-pressed={cell.key === value}
                  aria-label={new Date(cursor.year, cursor.month, cell.day).toLocaleDateString('en-US', {
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                  })}
                  className={`h-8 rounded-md text-sm ${cell.key === value ? 'bg-blue-600 text-white' : 'text-gray-900 hover:bg-gray-100'}`}
                  onClick={() => {
                    onChange(cell.key);
                    setOpen(false);
                  }}
                >
                  {cell.day}
                </button>
              ) : <span key={`pad-${index}`} />
            ))}
          </div>
        </div>
      ) : null}
    </div>
  );
};
