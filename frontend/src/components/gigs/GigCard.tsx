import React from 'react';
import { flyerIsImage, gigDateLabel, gigTimeLabel, type Gig } from '../../services/gigs';

export const GigCard: React.FC<{ gig: Gig; onSelect: (gig: Gig) => void }> = ({ gig, onSelect }) => (
  <button type="button" className="gig" onClick={() => onSelect(gig)}>
    {gig.flyer && flyerIsImage(gig.flyer) ? (
      <img className="gig-flyer" src={gig.flyer} alt="" />
    ) : gig.flyer ? (
      <span className="gig-flyer gig-flyer-file mono-label">Flyer</span>
    ) : (
      <span className="gig-flyer gig-flyer-empty" aria-hidden="true" />
    )}
    <span className="gig-copy">
      <span className="gig-date mono-label">{gigDateLabel(gig.date)}</span>
      <span className="gig-venue">{gig.venue}</span>
      {gig.location ? <span className="gig-location">{gig.location}</span> : null}
      <span className="gig-time mono-label">{gigTimeLabel(gig.startsAt, gig.endsAt)}</span>
      {gig.description ? <span className="gig-description">{gig.description}</span> : null}
    </span>
  </button>
);
