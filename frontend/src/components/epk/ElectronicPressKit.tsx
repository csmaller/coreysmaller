import React, { useEffect, useRef, useState } from 'react';
import { useAuthContext } from '../../contexts/AuthContext';
import { Toast } from '../Toast';
import { emptyEpk, epkService, type EpkImage, type EpkKit, type EpkSong } from '../../services/epk';
import { videoEmbed } from '../../utils/videoEmbed';
import { analyticsService } from '../../services/analytics';
import type { VideoContent } from '../../types';

function soundCloudSrc(url: string) {
  const params = new URLSearchParams({
    url,
    color: '#ff4a1c',
    auto_play: 'false',
    hide_related: 'true',
    show_comments: 'false',
    show_user: 'true',
    show_reposts: 'false',
    show_teaser: 'false',
    show_artwork: 'false',
    visual: 'false',
  });
  return `https://w.soundcloud.com/player/?${params.toString()}`;
}

function songLabel(song: EpkSong) {
  return song.artist ? `${song.title} — ${song.artist}` : song.title;
}

function recordSongListDownload() {
  analyticsService.recordEvent('song-list').catch(() => {});
}

type OpenMedia =
  | { kind: 'image'; image: EpkImage }
  | { kind: 'video'; video: VideoContent };

function videoPoster(video: VideoContent) {
  if (video.thumbnail) return video.thumbnail;
  const embed = videoEmbed(video.youtubeUrl);
  if (embed?.provider === 'youtube') return `https://i.ytimg.com/vi/${embed.id}/hqdefault.jpg`;
  return null;
}

function withAutoplay(src: string) {
  const url = new URL(src);
  url.searchParams.set('autoplay', '1');
  return url.toString();
}

export const ElectronicPressKit: React.FC = () => {
  const { user } = useAuthContext();
  const canEdit = user?.role === 'admin';
  const [kit, setKit] = useState<EpkKit>(emptyEpk());
  const [editingId, setEditingId] = useState<string | null>(null);
  const [draftTitle, setDraftTitle] = useState('');
  const [draftArtist, setDraftArtist] = useState('');
  const [saving, setSaving] = useState(false);
  const [toast, setToast] = useState<{ kind: 'success' | 'error'; message: string } | null>(null);
  const [openMedia, setOpenMedia] = useState<OpenMedia | null>(null);
  const dialogRef = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    let active = true;
    epkService.get()
      .then((next) => {
        if (active) setKit(next);
      })
      .catch(() => {
        if (active) setKit(emptyEpk());
      });
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog || !openMedia) return;
    try {
      if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    } catch {
      // Some browsers leave the dialog closed when showModal is unavailable.
    }
    if (!dialog.open) dialog.setAttribute('open', '');
  }, [openMedia]);

  const closeMedia = () => {
    const dialog = dialogRef.current;
    try {
      if (dialog?.open && typeof dialog.close === 'function') dialog.close();
    } catch {
      dialog?.removeAttribute('open');
    }
    setOpenMedia(null);
  };

  const startEdit = (song: EpkSong) => {
    setEditingId(song.id);
    setDraftTitle(song.title);
    setDraftArtist(song.artist ?? '');
    setToast(null);
  };

  const saveEdit = async () => {
    const title = draftTitle.trim();
    if (!editingId || !title) {
      setToast({ kind: 'error', message: 'A song needs a title.' });
      return;
    }
    try {
      setSaving(true);
      setToast(null);
      const next = await epkService.saveSongs(kit.songs.map((song) => (
        song.id === editingId
          ? { title, artist: draftArtist.trim() }
          : { title: song.title, artist: song.artist ?? '' }
      )));
      setKit(next);
      setEditingId(null);
      setToast({ kind: 'success', message: 'Song saved.' });
    } catch (err) {
      setToast({ kind: 'error', message: err instanceof Error ? err.message : 'Could not save the song.' });
    } finally {
      setSaving(false);
    }
  };

  const main = kit.images.find((image) => image.isMain) ?? kit.images[0];
  const others = kit.images.filter((image) => image !== main);
  const contact = kit.contact;
  const openEmbed = openMedia?.kind === 'video' ? videoEmbed(openMedia.video.youtubeUrl) : null;
  const hasContact = Boolean(contact.email || contact.phone || contact.location || contact.note);

  return (
    <section id="epk" className="container section" aria-labelledby="epk-title">
      <div className="epk-heading">
        <div className="section-head">
          <h2 id="epk-title" className="display section-title">Electronic Press Kit</h2>
        </div>
        <a className="btn" href={epkService.songListUrl()} onClick={recordSongListDownload}>Download song list</a>
      </div>

      <div className="epk-grid">
        <div>
          {main ? (
            <button type="button" className="epk-zoom" onClick={() => setOpenMedia({ kind: 'image', image: main })}>
              <img className="epk-photo" src={main.url} alt={main.alt || 'Corey Smaller'} />
            </button>
          ) : (
            <div className="epk-photo epk-photo-empty">Photo coming soon.</div>
          )}
        </div>
        <div className="about-copy">
          <h3 className="display epk-subhead">Bio</h3>
          {kit.bio ? <p className="epk-bio">{kit.bio}</p> : <p>Bio coming soon.</p>}
        </div>
        {others.length > 0 ? (
          <div className="epk-extras">
            {others.map((image) => (
              <button key={image.id} type="button" className="epk-zoom" onClick={() => setOpenMedia({ kind: 'image', image })}>
                <img src={image.url} alt={image.alt || 'Corey Smaller'} />
              </button>
            ))}
          </div>
        ) : null}
      </div>

      {kit.videos.length > 0 ? (
        <div className="epk-block">
          <h3 className="display epk-subhead">Video</h3>
          <div className="epk-videos">
            {kit.videos.map((video) => {
              const poster = videoPoster(video);
              return (
                <button key={video.id} type="button" className="epk-video" onClick={() => setOpenMedia({ kind: 'video', video })}>
                  <span className="epk-video-still">
                    {poster ? <img src={poster} alt="" /> : null}
                  </span>
                  <span className="epk-video-title">{video.title}</span>
                </button>
              );
            })}
          </div>
        </div>
      ) : null}

      <div className="epk-block">
        <h3 className="display epk-subhead">Song list</h3>
        {kit.songs.length > 0 ? (
          <>
            <ol className="epk-songs">
              {kit.songs.map((song) => (
                <li key={song.id} className={editingId === song.id ? 'is-editing' : undefined}>
                  {canEdit && editingId === song.id ? (
                    <form
                      className="epk-song-form"
                      onSubmit={(event) => {
                        event.preventDefault();
                        saveEdit();
                      }}
                    >
                      <label className="sr-only" htmlFor={`edit-title-${song.id}`}>Title</label>
                      <input
                        id={`edit-title-${song.id}`}
                        className="field"
                        value={draftTitle}
                        aria-label="Song title"
                        onChange={(event) => setDraftTitle(event.target.value)}
                      />
                      <label className="sr-only" htmlFor={`edit-artist-${song.id}`}>Artist</label>
                      <input
                        id={`edit-artist-${song.id}`}
                        className="field"
                        value={draftArtist}
                        aria-label="Artist"
                        onChange={(event) => setDraftArtist(event.target.value)}
                      />
                      <button type="submit" className="epk-song-save" disabled={saving}>
                        {saving ? 'Saving...' : 'Save'}
                      </button>
                      <button type="button" className="epk-song-cancel" onClick={() => setEditingId(null)}>
                        Cancel
                      </button>
                    </form>
                  ) : canEdit ? (
                    <button type="button" className="epk-song-edit" onClick={() => startEdit(song)}>
                      {songLabel(song)}
                    </button>
                  ) : (
                    songLabel(song)
                  )}
                </li>
              ))}
            </ol>
            <a className="btn" href={epkService.songListUrl()} onClick={recordSongListDownload}>Download song list</a>
          </>
        ) : (
          <p>Song list coming soon.</p>
        )}
      </div>

      {kit.audio.length > 0 ? (
        <div className="epk-block">
          <h3 className="display epk-subhead">Audio</h3>
          <div className="epk-media">
            {kit.audio.map((track) => (
              <figure key={track.id}>
                <figcaption>
                  <a href={track.soundcloudUrl} target="_blank" rel="noreferrer">{track.title}</a>
                </figcaption>
                <iframe
                  className="epk-audio"
                  title={track.title}
                  src={soundCloudSrc(track.soundcloudUrl)}
                  allow="autoplay"
                />
              </figure>
            ))}
          </div>
        </div>
      ) : null}

      {hasContact ? (
        <div className="epk-block">
          <h3 className="display epk-subhead">Contact</h3>
          <div className="about-copy">
            {contact.location ? <p>{contact.location}</p> : null}
            {contact.email ? <p><a href={`mailto:${contact.email}`}>{contact.email}</a></p> : null}
            {contact.phone ? <p><a href={`tel:${contact.phone}`}>{contact.phone}</a></p> : null}
            {contact.note ? <p className="epk-bio">{contact.note}</p> : null}
          </div>
        </div>
      ) : null}
      {toast ? <Toast kind={toast.kind} message={toast.message} onDismiss={() => setToast(null)} /> : null}
      {openMedia ? (
        <dialog
          ref={dialogRef}
          className="epk-lightbox"
          aria-label={openMedia.kind === 'image' ? (openMedia.image.alt || 'Corey Smaller') : openMedia.video.title}
          onClose={() => setOpenMedia(null)}
          onClick={(event) => {
            if (event.target === event.currentTarget) closeMedia();
          }}
        >
          <div className="epk-lightbox-wrap">
            <button type="button" className="epk-lightbox-close" aria-label="Close" onClick={closeMedia}>
              <span aria-hidden="true">&times;</span>
            </button>
            <div className="epk-lightbox-frame">
              {openMedia.kind === 'image' ? (
                <img src={openMedia.image.url} alt={openMedia.image.alt || 'Corey Smaller'} />
              ) : openEmbed ? (
                <iframe
                  className="epk-lightbox-player"
                  src={withAutoplay(openEmbed.src)}
                  title={openMedia.video.title}
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                  allowFullScreen
                />
              ) : null}
            </div>
          </div>
        </dialog>
      ) : null}
    </section>
  );
};
