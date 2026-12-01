import React, { useEffect, useState } from 'react';
import { AdminNavigation } from '../components/admin';
import { ContactInbox } from '../components/admin/ContactInbox';
import { UnreadCount } from '../components/admin/UnreadCount';
import { contactInbox, publishUnread, type ContactMessage } from '../services/contactInbox';

export const AdminMessages: React.FC = () => {
  const [messages, setMessages] = useState<ContactMessage[]>([]);
  const [unread, setUnread] = useState(0);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    contactInbox.list()
      .then((inbox) => {
        setMessages(inbox.messages);
        setUnread(inbox.unread);
        publishUnread(inbox.unread);
      })
      .catch(() => setError('Could not load messages'));
  }, []);

  const applyUnread = (next: number) => {
    setUnread(next);
    publishUnread(next);
  };

  const open = (id: number) => {
    setMessages((current) => current.map((message) => message.id === id ? { ...message, read: true } : message));
    contactInbox.markRead(id)
      .then(applyUnread)
      .catch(() => setError('Could not update that message'));
  };

  const markRead = async (ids: number[]) => {
    const next = await contactInbox.markReadMany(ids);
    setMessages((current) => current.map((message) => ids.includes(message.id) ? { ...message, read: true } : message));
    applyUnread(next);
  };

  const remove = async (ids: number[]) => {
    const next = await contactInbox.remove(ids);
    setMessages((current) => current.filter((message) => !ids.includes(message.id)));
    applyUnread(next);
  };

  return (
    <div className="min-h-screen bg-gray-50">
      <AdminNavigation />
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 className="text-3xl font-bold text-gray-900 mb-2 flex items-center">
          Messages
          <UnreadCount count={unread} />
        </h1>
        <p className="text-gray-600 mb-8">Notes sent from the contact form.</p>
        {error ? <p className="text-red-600">{error}</p> : null}
        <section className="bg-white p-6 rounded-lg shadow-sm border">
          <ContactInbox messages={messages} onOpen={open} onMarkRead={markRead} onDelete={remove} />
        </section>
      </div>
    </div>
  );
};
