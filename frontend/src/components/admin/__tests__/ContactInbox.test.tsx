import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ContactInbox } from '../ContactInbox';
import type { ContactMessage } from '../../../services/contactInbox';

const messages: ContactMessage[] = [
  { id: 1, name: 'Ada', email: 'ada@example.com', message: 'Hello Ada', createdAt: '2026-11-23T12:00:00Z', read: false },
  { id: 2, name: 'Grace', email: 'grace@example.com', message: 'Hello Grace', createdAt: '2026-11-23T13:00:00Z', read: true },
];

describe('ContactInbox', () => {
  it('marks the checked messages read and deletes them after confirmation', async () => {
    const user = userEvent.setup();
    const onMarkRead = jest.fn().mockResolvedValue(undefined);
    const onDelete = jest.fn().mockResolvedValue(undefined);

    render(
      <ContactInbox messages={messages} onOpen={jest.fn()} onMarkRead={onMarkRead} onDelete={onDelete} />
    );

    await user.click(screen.getByRole('checkbox', { name: 'Select all messages' }));
    await user.click(screen.getByRole('button', { name: 'Mark read' }));
    expect(onMarkRead).toHaveBeenCalledWith([1, 2]);

    await user.click(screen.getByRole('checkbox', { name: 'Select message from Ada' }));
    await user.click(screen.getByRole('button', { name: 'Delete' }));
    const confirm = screen.getAllByRole('button', { name: 'Delete' })[1];
    await user.click(confirm);
    expect(onDelete).toHaveBeenCalledWith([1]);
  });
});