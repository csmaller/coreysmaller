import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { DatePicker } from '../DatePicker';

describe('DatePicker', () => {
  it('opens a calendar and returns the chosen day', async () => {
    const user = userEvent.setup();
    const onChange = jest.fn();
    const now = new Date();
    render(<DatePicker value="" onChange={onChange} />);

    expect(screen.getByRole('button', { name: /mm\/dd\/yyyy/i })).toHaveTextContent('mm/dd/yyyy');
    await user.click(screen.getByRole('button', { name: /mm\/dd\/yyyy/i }));
    const dialog = screen.getByRole('dialog', { name: 'Choose a date' });
    expect(dialog).toHaveTextContent(now.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }));

    await user.click(screen.getByRole('button', { name: 'Next month' }));
    const next = new Date(now.getFullYear(), now.getMonth() + 1, 1);
    expect(dialog).toHaveTextContent(next.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }));

    const label = next.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).replace('1,', '15,');
    await user.click(screen.getByRole('button', { name: label }));

    const month = String(next.getMonth() + 1).padStart(2, '0');
    expect(onChange).toHaveBeenCalledWith(`${next.getFullYear()}-${month}-15`);
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('shows a chosen date as mm/dd/yyyy', () => {
    render(<DatePicker value="2026-12-20" onChange={jest.fn()} />);
    expect(screen.getByRole('button', { name: /12\/20\/2026/ })).toHaveTextContent('12/20/2026');
  });
});
