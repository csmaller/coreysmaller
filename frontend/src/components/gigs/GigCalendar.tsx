import React, { useEffect, useMemo, useState } from 'react';
import { gigTimeLabel, type Gig } from '../../services/gigs';

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

function denverToday(): string {
  return new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Denver',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());
}

function monthCells(year: number, month: number): Array<{ key: string; day: number; inMonth: boolean }> {
  const firstWeekday = new Date(year, month, 1).getDay();
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const cells: Array<{ key: string; day: number; inMonth: boolean }> = [];
  for (let index = 0; index < firstWeekday; index += 1) {
    cells.push({ key: `pad-${index}`, day: 0, inMonth: false });
  }
  for (let day = 1; day <= daysInMonth; day += 1) {
    const key = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    cells.push({ key, day, inMonth: true });
  }
  return cells;
}

function focusMonth(gigs: Gig[]): { year: number; month: number } {
  const today = denverToday();
  const upcoming = gigs
    .map((gig) => gig.date)
    .filter((date) => date >= today)
    .sort();
  const focus = upcoming[0] ?? [...gigs].sort((a, b) => b.date.localeCompare(a.date))[0]?.date;
  if (!focus) {
    const now = new Date();
    return { year: now.getFullYear(), month: now.getMonth() };
  }
  const [year, month] = focus.split('-').map(Number);
  return { year, month: month - 1 };
}

export const GigCalendar: React.FC<{ gigs: Gig[]; onSelect: (gig: Gig) => void }> = ({ gigs, onSelect }) => {
  const [cursor, setCursor] = useState(() => focusMonth(gigs));
  const [placed, setPlaced] = useState(gigs.length > 0);

  useEffect(() => {
    if (placed || gigs.length === 0) return;
    setCursor(focusMonth(gigs));
    setPlaced(true);
  }, [gigs, placed]);

  const byDate = useMemo(() => {
    const grouped = new Map<string, Gig[]>();
    gigs.forEach((gig) => {
      const day = grouped.get(gig.date) ?? [];
      day.push(gig);
      grouped.set(gig.date, day);
    });
    grouped.forEach((day) => day.sort((a, b) => a.startsAt.localeCompare(b.startsAt)));
    return grouped;
  }, [gigs]);

  const cells = monthCells(cursor.year, cursor.month);
  const title = new Date(cursor.year, cursor.month, 1).toLocaleDateString('en-US', {
    month: 'long',
    year: 'numeric',
  });
  const today = denverToday();

  const shift = (amount: number) => {
    const next = new Date(cursor.year, cursor.month + amount, 1);
    setCursor({ year: next.getFullYear(), month: next.getMonth() });
    setPlaced(true);
  };

  return (
    <div className="gig-cal-wrap">
      <div className="gig-cal-nav">
        <button type="button" className="gig-cal-shift" onClick={() => shift(-1)} aria-label="Previous month">
          &larr;
        </button>
        <h2 className="gig-cal-title">{title}</h2>
        <button type="button" className="gig-cal-shift" onClick={() => shift(1)} aria-label="Next month">
          &rarr;
        </button>
      </div>
      <div className="gig-cal" role="grid" aria-label={title}>
        {WEEKDAYS.map((day) => (
          <div key={day} className="gig-cal-weekday mono-label" role="columnheader">{day}</div>
        ))}
        {cells.map((cell) => {
          const events = cell.inMonth ? byDate.get(cell.key) ?? [] : [];
          return (
            <div
              key={cell.key}
              className={`gig-cal-day${cell.inMonth ? '' : ' is-outside'}${cell.key === today ? ' is-today' : ''}`}
              role="gridcell"
            >
              {cell.inMonth ? <span className="gig-cal-number">{cell.day}</span> : null}
              {events.map((gig) => (
                <button
                  key={gig.id}
                  type="button"
                  className={`gig-cal-event${gig.date < today ? ' is-past' : ''}`}
                  onClick={() => onSelect(gig)}
                >
                  <span className="gig-cal-venue">{gig.venue}</span>
                  <span className="gig-cal-time">{gigTimeLabel(gig.startsAt, gig.endsAt)}</span>
                </button>
              ))}
            </div>
          );
        })}
      </div>
    </div>
  );
};
