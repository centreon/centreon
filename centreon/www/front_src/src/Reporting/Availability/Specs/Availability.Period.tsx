import { afterEach, beforeEach, describe, expect, it, rs } from '@rstest/core';
import { waitForRequest } from '@test-setup/api';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelCustomPeriod,
  labelFrom,
  labelLastMonth,
  labelReportingPeriod,
  labelTo
} from '../translatedLabels';
import initialize from './initialize';
import { hostId } from './utils';

export default () => {
  describe('Period: ', () => {
    // only the date: the requests and the page keep their timers
    beforeEach(() => {
      rs.useFakeTimers({
        now: new Date('2026-12-16T12:00:00Z'),
        toFake: ['Date']
      });
    });

    afterEach(() => {
      rs.useRealTimers();
    });

    it('reports over a preset', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      await waitForRequest('@getReport');

      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelLastMonth })
      );

      const { request } = await waitForRequest('@getReport');
      expect(request.url.search).toBe('?period=last_month');
    });

    it('reports over whole days, yesterday at the latest', async () => {
      initialize({ page: 'hosts', query: `?host=${hostId}` });
      await waitForRequest('@getReport');
      const yesterday = '2026-12-15';
      await screen.findByRole('heading', { name: 'web-01' });

      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelCustomPeriod })
      );

      const { request } = await waitForRequest('@getReport');
      expect(request.url.searchParams.get('start')).toBe(yesterday);
      expect(request.url.searchParams.get('end')).toBe(yesterday);
      expect(screen.getByLabelText(labelTo)).toHaveAttribute('max', yesterday);

      fireEvent.change(screen.getByLabelText(labelFrom), {
        target: { value: '2026-11-02' }
      });
      const { request: changed } = await waitForRequest('@getReport');
      expect(changed.url.searchParams.get('start')).toBe('2026-11-02');
      expect(changed.url.searchParams.get('period')).toBeNull();
    });

    it('waits for the whole year typed, and forgets a day out of the bounds', async () => {
      initialize({
        page: 'hosts',
        query: `?host=${hostId}&start=2026-11-02&end=2026-11-08`
      });
      await screen.findByRole('heading', { name: 'web-01' });
      const from = screen.getByLabelText(labelFrom);

      // the values the browser gives while 2025 is typed
      ['0002-11-02', '0020-11-02', '0202-11-02'].forEach((value) => {
        fireEvent.change(from, { target: { value } });
        expect(from).toHaveValue(value);
      });
      expect(window.location.search).toContain('start=2026-11-02');
      fireEvent.change(from, { target: { value: '2025-11-02' } });
      await waitFor(() =>
        expect(window.location.search).toContain('start=2025-11-02')
      );

      fireEvent.change(from, { target: { value: '2026-11-09' } });
      fireEvent.blur(from);
      expect(from).toHaveValue('2025-11-02');
    });

    it('ends a custom period on the last day over on the platform', async () => {
      // already the 17th there, still the 16th for the user
      initialize({
        page: 'hosts',
        platformTimezone: 'Pacific/Kiritimati',
        query: `?host=${hostId}`
      });
      await waitForRequest('@getReport');
      await screen.findByRole('heading', { name: 'web-01' });
      const yesterday = '2026-12-16';

      await userEvent.click(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      );
      await userEvent.click(
        await screen.findByRole('option', { name: labelCustomPeriod })
      );

      const { request } = await waitForRequest('@getReport');
      expect(request.url.searchParams.get('end')).toBe(yesterday);
      expect(screen.getByLabelText(labelTo)).toHaveAttribute('max', yesterday);
    });

    it('opens at the days of the URL', async () => {
      initialize({
        page: 'hosts',
        query: `?host=${hostId}&start=2026-11-02&end=2026-11-08`
      });

      const { request } = await waitForRequest('@getReport');
      expect(request.url.search).toBe('?start=2026-11-02&end=2026-11-08');
      expect(
        screen.getByRole('combobox', { name: labelReportingPeriod })
      ).toHaveTextContent(labelCustomPeriod);
      expect(screen.getByLabelText(labelFrom)).toHaveValue('2026-11-02');
      expect(screen.getByLabelText(labelTo)).toHaveValue('2026-11-08');
    });
  });
};
