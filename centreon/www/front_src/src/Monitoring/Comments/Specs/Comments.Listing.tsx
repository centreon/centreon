import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelActions,
  labelAuthor,
  labelClearFilters,
  labelEntryTime,
  labelFilters,
  labelHost,
  labelMetaService,
  labelRefresh,
  labelRetry,
  labelSearch,
  labelService,
  labelServices
} from '../../shared/translatedLabels';
import { commentsEndpoint } from '../api/endpoints';
import {
  labelAddComment,
  labelComments,
  labelDeleteComment,
  labelLoadFailed,
  labelLoadingFailed,
  labelNoComment,
  labelPersistent,
  labelPersistentOnly,
  labelSource
} from '../translatedLabels';
import initialize from './initialize';
import { commentsResponse, xssText } from './utils';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<URL> => {
  initialize(props);

  const { request } = await waitForRequest('@getComments');
  await screen.findByText('Disk replaced');

  return request.url;
};

export default () => {
  describe('Listing: ', () => {
    it('asks for the most recent comments first, without any filter', async () => {
      const url = await initializeListing();

      expect(url.searchParams.get('sort[entry_time]')).toBe('desc');
      expect(url.searchParams.get('page')).toBe('1');
      expect(url.searchParams.get('itemsPerPage')).toBe('30');
      expect(url.searchParams.has('search')).toBe(false);
      expect(url.searchParams.has('type')).toBe(false);
    });

    it('shows each comment with its resource, author and text', async () => {
      await initializeListing();

      expect(screen.getByText(labelComments)).toBeInTheDocument();
      expect(screen.getAllByText('web-01')).toHaveLength(2);
      expect(screen.getByText('HTTP')).toBeInTheDocument();
      expect(screen.getByText('admin')).toBeInTheDocument();
      // A meta service reads as such, not as its technical host.
      expect(screen.getByText(labelMetaService)).toBeInTheDocument();
      expect(screen.getByText('Global latency')).toBeInTheDocument();
      expect(screen.queryByText('_Module_Meta')).not.toBeInTheDocument();
    });

    it('shows a dash for what a comment does not have', async () => {
      await initializeListing();

      const row = (text: string): HTMLElement =>
        screen.getByText(text).closest('[role="row"]') as HTMLElement;
      // The dash of a row sits in the column under the header given.
      const isUnder = (dash: HTMLElement, header: string): boolean => {
        const column = screen
          .getByText(header)
          .closest('.MuiTableCell-root')
          ?.getBoundingClientRect() as DOMRect;
        const { left, right } = dash.getBoundingClientRect();

        return left >= column.left && right <= column.right;
      };

      // A host comment has no service; this comment has no author.
      expect(
        isUnder(within(row('Disk replaced')).getByText('-'), labelService)
      ).toBe(true);
      expect(
        isUnder(within(row('Global latency')).getByText('-'), labelAuthor)
      ).toBe(true);
    });

    it('tells whether each comment is kept on restart, and who wrote it', async () => {
      await initializeListing();

      const row = (text: string): HTMLElement =>
        screen.getByText(text).closest('[role="row"]') as HTMLElement;

      expect(within(row('Disk replaced')).getByText('Yes')).toHaveAttribute(
        'data-persistent',
        'true'
      );
      expect(within(row('HTTP')).getByText('No')).toHaveAttribute(
        'data-persistent',
        'false'
      );
      expect(within(row('Disk replaced')).getByText('AD')).toBeInTheDocument();
      expect(
        within(row('Disk replaced')).getByTitle('admin')
      ).toBeInTheDocument();
    });

    it('shows how old each comment is, and exactly when on hover', async () => {
      await initializeListing();

      const entryTime = screen
        .getByText('Disk replaced')
        .closest('[role="row"]')
        ?.querySelector('time') as HTMLElement;
      expect(entryTime).toHaveAttribute(
        'datetime',
        '2026-12-10T09:30:00+00:00'
      );
      expect(entryTime).toHaveTextContent(/ago|now|yesterday|last/);

      await userEvent.hover(entryTime);

      expect(await screen.findByRole('tooltip')).toHaveTextContent(
        /December 10, 2026/
      );
    });

    it('tells the exact time in the time zone of the user', async () => {
      initialize({ timezone: 'Pacific/Kiritimati' });
      await screen.findByText('Disk replaced');

      const entryTime = screen
        .getByText('HTTP')
        .closest('[role="row"]')
        ?.querySelector('time') as HTMLElement;
      await userEvent.hover(entryTime);

      // 14:00 UTC on December 11 is 4 AM the next day, 14 hours ahead.
      const tooltip = await screen.findByRole('tooltip');
      expect(tooltip).toHaveTextContent(/December 12, 2026/);
      expect(tooltip).toHaveTextContent(/4:00:00\sAM/);
      expect(tooltip).toHaveTextContent('Pacific/Kiritimati');
    });

    it('centres the author, entry time, persistence and actions', async () => {
      await initializeListing();

      const centre = (element: Element): number => {
        const { left, right } = element.getBoundingClientRect();

        return (left + right) / 2;
      };
      const header = (label: string): Element =>
        screen.getByText(label).closest('.MuiTableCell-root') as Element;
      const row = screen
        .getByText('Disk replaced')
        .closest('[role="row"]') as HTMLElement;

      // Off by less than 2 px: a pixel of rounding is not a misalignment.
      const offCentre = (element: Element, label: string): number =>
        Math.abs(centre(element) - centre(header(label)));

      expect(
        offCentre(within(row).getByTitle('admin'), labelAuthor)
      ).toBeLessThan(2);
      expect(
        offCentre(row.querySelector('time') as Element, labelEntryTime)
      ).toBeLessThan(2);
      expect(
        offCentre(within(row).getByText('Yes'), labelPersistent)
      ).toBeLessThan(2);
      expect(
        offCentre(
          within(row).getByRole('button', { name: labelDeleteComment }),
          labelActions
        )
      ).toBeLessThan(2);
    });

    it('keeps the row actions at the end of the row', async () => {
      initialize({
        selectedColumns: ['host', 'text', 'actions', 'entry_type']
      });
      await screen.findByText('Disk replaced');

      const left = (label: string): number =>
        screen.getByText(label).getBoundingClientRect().left;
      expect(left(labelActions)).toBeGreaterThan(left(labelSource));
    });

    it('refreshes the listing on demand', async () => {
      await initializeListing();

      const requestCount = getRequestCalls('@getComments').length;

      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      await waitForRequest('@getComments');
      expect(getRequestCalls('@getComments')).toHaveLength(requestCount + 1);
    });

    it('keeps the comments on screen when a refresh fails, and says so', async () => {
      await initializeListing();

      interceptAPIRequest({
        alias: 'getComments',
        method: Method.GET,
        path: `**${commentsEndpoint}?**`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      expect(await screen.findByText(labelLoadingFailed)).toBeInTheDocument();
      expect(screen.getByText('Disk replaced')).toBeInTheDocument();
      expect(screen.queryByText(labelNoComment)).not.toBeInTheDocument();
    });

    it('keeps the listing for filters that match nothing', async () => {
      initialize({ isEmpty: true, storedFilters: { search: 'zzz' } });
      await waitForRequest('@getComments');

      expect(await screen.findByPlaceholderText(labelSearch)).toHaveValue(
        'zzz'
      );
      expect(screen.queryByText(labelNoComment)).not.toBeInTheDocument();
    });

    it('clears the filters of the panel, keeping the search', async () => {
      initialize({ storedFilters: { hostName: 'web', search: 'disk' } });
      await waitForRequest('@getComments');

      await userEvent.click(
        await screen.findByRole('button', { name: labelFilters })
      );
      const filters = await screen.findByRole('region', { name: labelFilters });
      await userEvent.click(
        within(filters).getByRole('button', { name: labelClearFilters })
      );

      const { request } = await waitForRequest('@getComments');
      expect(request.url.searchParams.has('host_name[lk]')).toBe(false);
      expect(request.url.searchParams.get('search')).toBe('disk');
      expect(within(filters).getByLabelText(labelHost)).toHaveValue('');
      expect(
        within(filters).getByRole('button', { name: labelClearFilters })
      ).toBeDisabled();
    });

    it('opens the filters under the whole search field', async () => {
      await initializeListing();

      await userEvent.click(screen.getByRole('button', { name: labelFilters }));
      const filters = await screen.findByRole('region', { name: labelFilters });

      const panel = filters.closest('.MuiPopper-root') as HTMLElement;
      const search = screen
        .getByPlaceholderText(labelSearch)
        .closest('.MuiFormControl-root') as HTMLElement;
      await waitFor(() => {
        expect(
          Math.abs(
            panel.getBoundingClientRect().left -
              search.getBoundingClientRect().left
          )
        ).toBeLessThan(2);
        expect(
          Math.abs(
            panel.getBoundingClientRect().width -
              search.getBoundingClientRect().width
          )
        ).toBeLessThan(2);
      });
      // Its fields span it, but for its padding.
      const field = within(filters)
        .getByLabelText(labelHost)
        .closest('.MuiFormControl-root') as HTMLElement;
      expect(field.getBoundingClientRect().width).toBeGreaterThan(
        panel.getBoundingClientRect().width - 40
      );
    });

    it('gives the table room to draw its rows', async () => {
      await initializeListing();

      // The listing sizes its table on its container, once measured: a
      // container without height leaves the rows in the page but off screen.
      const text = screen.getByText('Disk replaced');
      await waitFor(() => {
        const { height, left, top, width } = text.getBoundingClientRect();
        expect(
          text.contains(
            document.elementFromPoint(left + width / 2, top + height / 2)
          )
        ).toBe(true);
      });
    });

    it('renders a comment as plain text, its web addresses as links', async () => {
      const { container } = initialize();
      await waitForRequest('@getComments');

      const link = await screen.findByRole('link', {
        name: 'https://example.com/runbook'
      });

      expect(link).toHaveAttribute('href', 'https://example.com/runbook');
      expect(link).toHaveAttribute('target', '_blank');
      expect(link).toHaveAttribute('rel', 'noopener noreferrer');
      // The markup of the comment shows as typed: no element is made of it.
      expect(container.querySelector('img[src="x"]')).toBeNull();
      expect(link.parentElement).toHaveAttribute('title', xssText);
    });

    it('links an address without the punctuation that follows it', async () => {
      const texts = [
        'See https://example.com/a.',
        'Two: https://example.com/b, https://example.com/c; done',
        'Is it https://example.com/d? Yes: https://example.com/e!',
        'Runbook (https://example.com/f): read it',
        'Kept: https://en.wikipedia.org/wiki/Mars_(planet)'
      ];
      initialize({ commentTexts: texts });
      await waitForRequest('@getComments');
      await screen.findByText(/See/);

      const hrefsOf = (text: string): Array<string | null> =>
        within(screen.getByTitle(text).closest('[role="row"]') as HTMLElement)
          .queryAllByRole('link')
          .map((link) => link.getAttribute('href'));

      expect(hrefsOf(texts[0])).toEqual(['https://example.com/a']);
      expect(hrefsOf(texts[1])).toEqual([
        'https://example.com/b',
        'https://example.com/c'
      ]);
      expect(hrefsOf(texts[2])).toEqual([
        'https://example.com/d',
        'https://example.com/e'
      ]);
      expect(hrefsOf(texts[3])).toEqual(['https://example.com/f']);
      // A parenthesis opened in the address is part of it.
      expect(hrefsOf(texts[4])).toEqual([
        'https://en.wikipedia.org/wiki/Mars_(planet)'
      ]);
      // The punctuation still shows, as text after the link.
      expect(screen.getByTitle(texts[0])).toHaveTextContent(texts[0]);
      expect(screen.getByTitle(texts[3])).toHaveTextContent(texts[3]);
    });

    it('never links an address of another scheme', async () => {
      const texts = [
        'javascript:alert(1) http://a.b/c"onmouseover=x',
        'JaVaScRiPt:alert(1)',
        'data:text/html,<script>alert(1)</script>'
      ];
      const { container } = initialize({ commentTexts: texts });
      await waitForRequest('@getComments');
      await screen.findByTitle(texts[0]);

      const links = screen.getAllByRole('link');
      expect(links).toHaveLength(1);
      expect(links[0]).toHaveAttribute('href', 'http://a.b/c');
      expect(links[0]).not.toHaveAttribute('onmouseover');
      expect(container.querySelector('script')).toBeNull();
      expect(screen.getByTitle(texts[1])).toHaveTextContent(texts[1]);
      expect(screen.getByTitle(texts[2])).toHaveTextContent(texts[2]);
    });

    it('searches through the search parameter, from the first page', async () => {
      await initializeListing();

      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'disk');

      const { request } = await waitForRequest('@getComments');
      expect(request.url.searchParams.get('search')).toBe('disk');
      expect(request.url.searchParams.get('page')).toBe('1');
    });

    it('sorts on the column clicked', async () => {
      await initializeListing();

      await userEvent.click(
        within(screen.getByRole('table')).getByLabelText('Column Host')
      );

      const { request } = await waitForRequest('@getComments');
      expect(request.url.searchParams.get('sort[host_name]')).toBe('desc');
    });

    it('invites to add a first comment when there is none', async () => {
      initialize({ isEmpty: true });
      await waitForRequest('@getComments');

      expect(await screen.findByText(labelNoComment)).toBeInTheDocument();
      // Found by its text: the empty state names its button "create".
      expect(screen.getByText(labelAddComment).closest('button')).toBeEnabled();
    });
    it('narrows the listing with the advanced filters, from the first page', async () => {
      await initializeListing();

      await userEvent.click(screen.getByRole('button', { name: labelFilters }));
      const filters = await screen.findByRole('region', { name: labelFilters });

      await userEvent.type(within(filters).getByLabelText(labelHost), 'web');
      const byHost = await waitForRequest('@getComments');
      expect(byHost.request.url.searchParams.get('host_name[lk]')).toBe('web');
      expect(byHost.request.url.searchParams.get('page')).toBe('1');
      // The panel stays open while the filters change.
      expect(
        screen.getByRole('region', { name: labelFilters })
      ).toBeInTheDocument();

      await userEvent.click(within(filters).getByLabelText(labelServices));
      const byType = await waitForRequest('@getComments');
      expect(byType.request.url.searchParams.get('type')).toBe('service');

      await userEvent.click(
        within(filters).getByLabelText(labelPersistentOnly)
      );
      const persistent = await waitForRequest('@getComments');
      expect(persistent.request.url.searchParams.get('persistent')).toBe(
        'true'
      );
    });

    it('offers to try again when the comments could not be loaded at all', async () => {
      initialize({ listFails: true });
      await waitForRequest('@getComments');

      expect(await screen.findByText(labelLoadFailed)).toBeInTheDocument();
      expect(screen.queryByText(labelLoadingFailed)).not.toBeInTheDocument();

      interceptAPIRequest({
        alias: 'getComments',
        method: Method.GET,
        path: `**${commentsEndpoint}?**`,
        response: commentsResponse
      });
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitForRequest('@getComments');
      expect(await screen.findByText('Disk replaced')).toBeInTheDocument();
      expect(screen.queryByText(labelLoadFailed)).not.toBeInTheDocument();
    });

    it('shows the applied filters in their fields when the panel opens again', async () => {
      await initializeListing();

      await userEvent.click(screen.getByRole('button', { name: labelFilters }));
      await userEvent.type(
        within(
          await screen.findByRole('region', { name: labelFilters })
        ).getByLabelText(labelHost),
        'web'
      );
      await waitForRequest('@getComments');
      // Closed by a click outside, then opened again.
      await userEvent.click(screen.getByText(labelComments));
      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelFilters })
        ).not.toBeInTheDocument();
      });
      await userEvent.click(screen.getByRole('button', { name: labelFilters }));

      expect(
        within(
          await screen.findByRole('region', { name: labelFilters })
        ).getByLabelText(labelHost)
      ).toHaveValue('web');
    });

    it('applies what was typed in a filter when the panel closes before it is applied', async () => {
      await initializeListing();

      await userEvent.click(screen.getByRole('button', { name: labelFilters }));
      const filters = await screen.findByRole('region', { name: labelFilters });
      await userEvent.type(within(filters).getByLabelText(labelHost), 'db');
      await userEvent.click(screen.getByText(labelComments));

      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: labelFilters })
        ).not.toBeInTheDocument();
      });
      await waitFor(() => {
        expect(
          getRequestCalls('@getComments').some(
            ({ request }) =>
              request.url.searchParams.get('host_name[lk]') === 'db'
          )
        ).toBe(true);
      });
    });

    it('drops the rows of other filters when the request for the new ones fails', async () => {
      await initializeListing();

      interceptAPIRequest({
        alias: 'getComments',
        method: Method.GET,
        path: `**${commentsEndpoint}?**`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.type(screen.getByPlaceholderText(labelSearch), 'db');
      await waitForRequest('@getComments');

      expect(await screen.findByText(labelLoadFailed)).toBeInTheDocument();
      expect(screen.queryByText('Disk replaced')).not.toBeInTheDocument();
      expect(screen.queryByTestId('delete-comment-1')).not.toBeInTheDocument();
    });
  });
};
