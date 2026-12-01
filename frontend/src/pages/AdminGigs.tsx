import React, { useEffect, useState } from 'react';
import { AdminNavigation } from '../components/admin';
import { DatePicker } from '../components/gigs/DatePicker';
import { flyerIsImage, gigDateLabel, gigTimeLabel, gigsService, type Gig, type GigFields } from '../services/gigs';

const emptyFields = {
  date: '',
  startsAt: '',
  endsAt: '',
  venue: '',
  location: '',
  description: '',
};

export const AdminGigs: React.FC = () => {
  const [upcoming, setUpcoming] = useState<Gig[]>([]);
  const [archive, setArchive] = useState<Gig[]>([]);
  const [editing, setEditing] = useState<Gig | null>(null);
  const [fields, setFields] = useState(emptyFields);
  const [flyer, setFlyer] = useState<File | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const load = () => {
    gigsService.list()
      .then((list) => {
        setUpcoming(list.upcoming || []);
        setArchive(list.archive || []);
      })
      .catch(() => setError('Could not load gigs'));
  };

  useEffect(() => {
    load();
  }, []);

  const startEdit = (gig: Gig) => {
    setEditing(gig);
    setFields({
      date: gig.date,
      startsAt: gig.startsAt,
      endsAt: gig.endsAt,
      venue: gig.venue,
      location: gig.location || '',
      description: gig.description || '',
    });
    setFlyer(null);
    setError(null);
  };

  const reset = () => {
    setEditing(null);
    setFields(emptyFields);
    setFlyer(null);
  };

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    const payload: GigFields = { ...fields, flyer };
    try {
      setSaving(true);
      setError(null);
      setNotice(null);
      if (editing) {
        await gigsService.update(editing.id, payload);
      } else {
        const created = await gigsService.create(payload);
        if (created.instagram?.posted && created.instagram.facebookPosted) setNotice(created.instagram.message);
        else if (created.instagram) setError(`Gig saved. ${created.instagram.message}`);
      }
      reset();
      load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not save the gig');
    } finally {
      setSaving(false);
    }
  };

  const remove = async (gig: Gig) => {
    if (!window.confirm(`Delete the gig at ${gig.venue}?`)) return;
    try {
      await gigsService.remove(gig.id);
      if (editing?.id === gig.id) reset();
      load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not delete the gig');
    }
  };

  return (
    <div className="min-h-screen bg-gray-50">
      <AdminNavigation />
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2">Gigs</h1>
        <p className="text-gray-600 mb-8">
          Each gig can have one flyer. A new upload replaces that flyer. Gigs stay on the home page through their date, then move to the archive. A new gig with a flyer is also posted to Instagram and Facebook.
        </p>
        {error ? <p className="text-red-600 mb-4">{error}</p> : null}
        {notice ? <p className="text-green-700 mb-4">{notice}</p> : null}
        <form onSubmit={save} className="bg-white border rounded-lg p-6 mb-8 space-y-4">
          <h2 className="text-lg font-semibold text-gray-900">{editing ? 'Edit gig' : 'New gig'}</h2>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="block text-sm text-gray-700">
              Date
              <DatePicker required value={fields.date} onChange={(date) => setFields({ ...fields, date })} />
            </div>
            <label className="block text-sm text-gray-700">
              Start
              <input required type="time" value={fields.startsAt} onChange={(event) => setFields({ ...fields, startsAt: event.target.value })} className="mt-1 w-full border border-gray-300 rounded-md px-3 py-2" />
            </label>
            <label className="block text-sm text-gray-700">
              End
              <input required type="time" value={fields.endsAt} onChange={(event) => setFields({ ...fields, endsAt: event.target.value })} className="mt-1 w-full border border-gray-300 rounded-md px-3 py-2" />
            </label>
          </div>
          <label className="block text-sm text-gray-700">
            Venue
            <input required value={fields.venue} onChange={(event) => setFields({ ...fields, venue: event.target.value })} className="mt-1 w-full border border-gray-300 rounded-md px-3 py-2" />
          </label>
          <label className="block text-sm text-gray-700">
            Location
            <input value={fields.location} onChange={(event) => setFields({ ...fields, location: event.target.value })} placeholder="Eagle, CO" className="mt-1 w-full border border-gray-300 rounded-md px-3 py-2" />
          </label>
          <label className="block text-sm text-gray-700">
            Description
            <textarea value={fields.description} onChange={(event) => setFields({ ...fields, description: event.target.value })} rows={3} className="mt-1 w-full border border-gray-300 rounded-md px-3 py-2" />
          </label>
          <label className="block text-sm text-gray-700">
            Flyer
            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" onChange={(event) => setFlyer(event.target.files?.[0] || null)} className="mt-1 block text-sm" />
          </label>
          {editing?.flyer && flyerIsImage(editing.flyer) ? (
            <img src={editing.flyer} alt="" className="h-32 w-auto border border-gray-200" />
          ) : null}
          <div className="flex gap-3">
            <button type="submit" disabled={saving} className="bg-blue-600 text-white px-4 py-2 rounded-md disabled:opacity-50">
              {saving ? 'Saving...' : editing ? 'Save gig' : 'Add gig'}
            </button>
            {editing ? (
              <button type="button" onClick={reset} className="px-4 py-2 border border-gray-300 rounded-md">
                Cancel
              </button>
            ) : null}
          </div>
        </form>
        <GigGroup title="Upcoming" gigs={upcoming} onEdit={startEdit} onDelete={remove} />
        <GigGroup title="Archive" gigs={archive} onEdit={startEdit} onDelete={remove} />
      </div>
    </div>
  );
};

const GigGroup: React.FC<{
  title: string;
  gigs: Gig[];
  onEdit: (gig: Gig) => void;
  onDelete: (gig: Gig) => void;
}> = ({ title, gigs, onEdit, onDelete }) => (
  <section className="mb-8">
    <h2 className="text-lg font-semibold text-gray-900 mb-3">{title}</h2>
    {gigs.length === 0 ? <p className="text-gray-600">None yet.</p> : null}
    <ul className="space-y-3">
      {gigs.map((gig) => (
        <li key={gig.id} className="bg-white border rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="font-medium text-gray-900">{gig.venue}</p>
            {gig.location ? <p className="text-sm text-gray-600">{gig.location}</p> : null}
            <p className="text-sm text-gray-600">{gigDateLabel(gig.date)} · {gigTimeLabel(gig.startsAt, gig.endsAt)}</p>
            {gig.flyer ? <p className="text-sm text-gray-500">Flyer attached</p> : null}
            {gig.instagramPostedAt ? <p className="text-sm text-green-700">Posted to Instagram</p> : null}
            {gig.facebookPostedAt ? <p className="text-sm text-green-700">Posted to Facebook</p> : null}
            {gig.instagramError ? <p className="text-sm text-red-600">{gig.instagramError}</p> : null}
            {gig.facebookError ? <p className="text-sm text-red-600">{gig.facebookError}</p> : null}
          </div>
          <div className="flex gap-3">
            <button type="button" onClick={() => onEdit(gig)} className="text-blue-600 text-sm font-medium">Edit</button>
            <button type="button" onClick={() => onDelete(gig)} className="text-red-600 text-sm font-medium">Delete</button>
          </div>
        </li>
      ))}
    </ul>
  </section>
);
