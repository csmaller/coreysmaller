import React, { useEffect, useRef, useState } from 'react';
import type { ContactMessage } from '../../services/contactInbox';
import { ConfirmationDialog } from './ConfirmationDialog';

function formatWhen(value: string) {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return date.toLocaleString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
}

export const ContactInbox: React.FC<{
  messages: ContactMessage[];
  onOpen: (id: number) => void;
  onMarkRead: (ids: number[]) => Promise<void>;
  onDelete: (ids: number[]) => Promise<void>;
}> = ({ messages, onOpen, onMarkRead, onDelete }) => {
  const [openId, setOpenId] = useState<number | null>(null);
  const [selected, setSelected] = useState<number[]>([]);
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const allBox = useRef<HTMLInputElement>(null);

  useEffect(() => {
    setSelected((current) => current.filter((id) => messages.some((message) => message.id === id)));
  }, [messages]);

  useEffect(() => {
    if (allBox.current) {
      allBox.current.indeterminate = selected.length > 0 && selected.length < messages.length;
    }
  }, [selected, messages.length]);

  if (messages.length === 0) {
    return <p className="text-gray-600">No contact messages yet.</p>;
  }

  const allSelected = selected.length === messages.length;
  const toggle = (id: number) => {
    setSelected((current) => current.includes(id) ? current.filter((item) => item !== id) : [...current, id]);
  };
  const markSelected = async () => {
    if (selected.length === 0) return;
    setBusy(true);
    try {
      await onMarkRead(selected);
      setSelected([]);
    } finally {
      setBusy(false);
    }
  };
  const deleteSelected = async () => {
    setBusy(true);
    try {
      await onDelete(selected);
      setSelected([]);
      setConfirming(false);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div>
      <div className="flex flex-wrap items-center gap-3 pb-3">
        <label className="inline-flex items-center gap-2 text-sm text-gray-700">
          <input
            ref={allBox}
            type="checkbox"
            aria-label="Select all messages"
            checked={allSelected}
            onChange={() => setSelected(allSelected ? [] : messages.map((message) => message.id))}
          />
          Select all
        </label>
        <button
          type="button"
          disabled={selected.length === 0 || busy}
          onClick={markSelected}
          className="px-3 py-1.5 rounded-md text-sm font-medium bg-blue-600 text-white disabled:opacity-40"
        >
          Mark read
        </button>
        <button
          type="button"
          disabled={selected.length === 0 || busy}
          onClick={() => setConfirming(true)}
          className="px-3 py-1.5 rounded-md text-sm font-medium bg-red-600 text-white disabled:opacity-40"
        >
          Delete
        </button>
      </div>
      <ul className="divide-y">
        {messages.map((message) => {
          const open = openId === message.id;
          return (
            <li key={message.id} className="flex gap-3">
              <input
                type="checkbox"
                className="mt-4"
                aria-label={`Select message from ${message.name}`}
                checked={selected.includes(message.id)}
                onChange={() => toggle(message.id)}
              />
              <div className="min-w-0 flex-1">
                <button
                  type="button"
                  className="w-full py-3 text-left"
                  onClick={() => {
                    setOpenId(open ? null : message.id);
                    if (!message.read) onOpen(message.id);
                  }}
                >
                  <span className="flex items-center justify-between gap-3">
                    <span className={message.read ? 'text-gray-700' : 'font-semibold text-gray-900'}>
                      {message.name}
                    </span>
                    <span className="text-sm text-gray-500">{formatWhen(message.createdAt)}</span>
                  </span>
                  <span className="block text-sm text-gray-600">{message.email}</span>
                </button>
                {open ? <p className="whitespace-pre-wrap pb-3 text-gray-800">{message.message}</p> : null}
              </div>
            </li>
          );
        })}
      </ul>
      <ConfirmationDialog
        isOpen={confirming}
        title="Delete messages"
        message={selected.length === 1 ? 'Delete this message?' : `Delete ${selected.length} messages?`}
        confirmText="Delete"
        onCancel={() => setConfirming(false)}
        onConfirm={deleteSelected}
        loading={busy}
      />
    </div>
  );
};
