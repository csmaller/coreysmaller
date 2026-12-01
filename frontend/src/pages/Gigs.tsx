import React, { useEffect, useState } from 'react';
import { Layout } from '../components/Layout';
import { GigCalendar } from '../components/gigs/GigCalendar';
import { GigModal } from '../components/gigs/GigModal';
import { gigsService, type Gig } from '../services/gigs';

export const Gigs: React.FC = () => {
  const [gigs, setGigs] = useState<Gig[]>([]);
  const [selected, setSelected] = useState<Gig | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    gigsService.list()
      .then((list) => {
        if (!active) return;
        setGigs([...(list.upcoming || []), ...(list.archive || [])]);
      })
      .catch(() => {
        if (active) setGigs([]);
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  return (
    <Layout>
      <section className="container section first">
        <h1 className="display section-title">Gig schedule</h1>
        {loading ? <p className="mono-label">Loading</p> : null}
        {!loading && gigs.length === 0 ? <p>No gigs yet.</p> : null}
        <GigCalendar gigs={gigs} onSelect={setSelected} />
        <GigModal gig={selected} onClose={() => setSelected(null)} />
      </section>
    </Layout>
  );
};
