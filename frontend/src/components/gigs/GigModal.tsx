import React, { useEffect, useRef } from 'react';
import { flyerIsImage, gigDateLabel, gigTimeLabel, type Gig } from '../../services/gigs';

export const GigModal: React.FC<{ gig: Gig | null; onClose: () => void }> = ({ gig, onClose }) => {
  const dialogRef = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog || !gig) return;
    try {
      if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    } catch {
      // Some browsers leave the dialog closed when showModal is unavailable.
    }
    if (!dialog.open) dialog.setAttribute('open', '');
  }, [gig]);

  if (!gig) return null;

  const image = gig.flyer && flyerIsImage(gig.flyer) ? gig.flyer : null;

  return (
    <dialog
      ref={dialogRef}
      className={image ? 'gig-modal has-flyer' : 'gig-modal'}
      aria-labelledby="gig-modal-title"
      onClose={onClose}
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <button type="button" className="gig-modal-close" aria-label="Close" onClick={onClose}>
        <span aria-hidden="true">&times;</span>
      </button>
      {image ? (
        <img className="gig-modal-flyer" src={image} alt={`${gig.venue} flyer`} />
      ) : gig.flyer ? (
        <a className="gig-modal-file" href={gig.flyer} target="_blank" rel="noreferrer">Flyer</a>
      ) : null}
      <div className="gig-modal-copy">
        <p className="gig-date mono-label">{gigDateLabel(gig.date)}</p>
        <h2 id="gig-modal-title" className="gig-venue">{gig.venue}</h2>
        {gig.location ? <p className="gig-location">{gig.location}</p> : null}
        <p className="gig-time mono-label">{gigTimeLabel(gig.startsAt, gig.endsAt)}</p>
        {gig.description ? <p className="gig-description">{gig.description}</p> : null}
      </div>
    </dialog>
  );
};
