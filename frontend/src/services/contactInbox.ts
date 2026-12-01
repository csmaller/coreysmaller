import { apiService } from './api';

export interface ContactMessage {
  id: number;
  name: string;
  email: string;
  message: string;
  createdAt: string;
  read: boolean;
}

export interface ContactInboxResult {
  messages: ContactMessage[];
  unread: number;
}

export const UNREAD_EVENT = 'contact-unread';

export function publishUnread(count: number) {
  window.dispatchEvent(new CustomEvent(UNREAD_EVENT, { detail: count }));
}

export const contactInbox = {
  async list(): Promise<ContactInboxResult> {
    const response = await apiService.get<{ data: ContactMessage[]; unread: number }>('/contact');
    return { messages: response.data, unread: response.unread };
  },

  async markRead(id: number): Promise<number> {
    const response = await apiService.post<{ unread: number }>(`/contact/${id}/read`);
    return response.unread;
  },

  async markReadMany(ids: number[]): Promise<number> {
    const response = await apiService.post<{ unread: number }>('/contact/read', { ids });
    return response.unread;
  },

  async remove(ids: number[]): Promise<number> {
    const response = await apiService.request<{ unread: number }>('/contact', {
      method: 'DELETE',
      body: JSON.stringify({ ids }),
    });
    return response.unread;
  },
};
