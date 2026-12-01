import { apiService } from './api';

export interface Gig {
  id: number;
  date: string;
  startsAt: string;
  endsAt: string;
  venue: string;
  location?: string | null;
  description: string | null;
  flyer: string | null;
  instagramPostedAt?: string | null;
  instagramError?: string | null;
  facebookPostedAt?: string | null;
  facebookError?: string | null;
}

export interface GigList {
  upcoming: Gig[];
  archive: Gig[];
  success: boolean;
}

export interface InstagramResult {
  posted: boolean;
  facebookPosted?: boolean;
  message: string;
}

export interface GigFields {
  date: string;
  startsAt: string;
  endsAt: string;
  venue: string;
  location: string;
  description: string;
  flyer?: File | null;
}

function formData(fields: GigFields): FormData {
  const body = new FormData();
  body.append('date', fields.date);
  body.append('startsAt', fields.startsAt);
  body.append('endsAt', fields.endsAt);
  body.append('venue', fields.venue);
  body.append('location', fields.location);
  body.append('description', fields.description);
  if (fields.flyer) body.append('flyer', fields.flyer);
  return body;
}

export const gigsService = {
  async list(): Promise<GigList> {
    return apiService.get<GigList>('/gigs');
  },

  async create(fields: GigFields): Promise<{ data: Gig; instagram?: InstagramResult | null }> {
    return apiService.upload<{ data: Gig; instagram?: InstagramResult | null }>('/gigs', formData(fields));
  },

  async update(id: number, fields: GigFields): Promise<{ data: Gig }> {
    return apiService.upload<{ data: Gig }>(`/gigs/${id}`, formData(fields));
  },

  async remove(id: number): Promise<void> {
    await apiService.delete(`/gigs/${id}`);
  },
};

export function gigDateLabel(value: string): string {
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return value;
  return new Date(year, month - 1, day).toLocaleDateString('en-US', {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  });
}

export function gigTimeLabel(startsAt: string, endsAt: string): string {
  const clock = (value: string) => {
    const [hour, minute] = value.split(':').map(Number);
    if (Number.isNaN(hour) || Number.isNaN(minute)) return value;
    const date = new Date();
    date.setHours(hour, minute, 0, 0);
    return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  };
  return `${clock(startsAt)} – ${clock(endsAt)}`;
}

export function flyerIsImage(url: string): boolean {
  return !url.toLowerCase().split('?')[0].endsWith('.pdf');
}
