import {
  getRequestCalls,
  interceptAPIRequest,
  interceptRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HttpResponse } from 'msw';

import {
  foldersEndpoint,
  getImageEndpoint,
  imagesEndpoint
} from '../api/endpoints';
import {
  labelActions,
  labelAllFolders,
  labelComment,
  labelDelete,
  labelDeleteImage,
  labelEmptyFolder,
  labelFileMissing,
  labelFolder,
  labelFoldersLoadFailed,
  labelImages,
  labelLoadFailed,
  labelLoadingFailed,
  labelName,
  labelNoImage,
  labelNoImageFound,
  labelRefresh,
  labelRetry,
  labelSearch,
  labelUsedBy
} from '../translatedLabels';
import initialize, { type InitializeProps } from './initialize';
import {
  emptyImagesResponse,
  folderRow,
  foldersResponse,
  imagesResponse,
  row,
  secondPageResponse,
  xssName
} from './utils';

const initializeListing = async (props: InitializeProps = {}): Promise<URL> => {
  initialize(props);

  const { request } = await waitForRequest('@getImages');
  await screen.findByText('logo.png');

  return request.url;
};

// The rows of the listing, top to bottom: a folder by its name, an image by
// its file name.
const rowTexts = (): Array<string | null> =>
  screen
    .getAllByRole('row')
    .slice(1)
    .map((element) => {
      const header = within(element).queryByRole('rowheader');

      return header
        ? within(header).getByText(/^(logos|icons|empty)$/).textContent
        : within(element).getByText(/\.(png|svg|gif)$/).textContent;
    });

export default () => {
  describe('Listing: ', () => {
    it('asks for the images sorted by folder, then by name, without any filter', async () => {
      const url = await initializeListing();

      expect(url.searchParams.get('sort[folder]')).toBe('asc');
      expect(url.searchParams.get('sort[name]')).toBe('asc');
      expect(url.searchParams.get('page')).toBe('1');
      expect(url.searchParams.get('itemsPerPage')).toBe('30');
      expect(url.searchParams.has('search')).toBe(false);
      expect(url.searchParams.has('folder_id')).toBe(false);

      const { request } = await waitForRequest('@getFolders');
      expect(request.url.searchParams.get('sort[name]')).toBe('asc');
    });

    it('groups the images under their folder, the empty folder where its name sorts', async () => {
      await initializeListing();
      await screen.findByRole('rowheader', { name: /^empty/ });

      expect(screen.getByText(labelImages)).toBeInTheDocument();
      expect(rowTexts()).toEqual([
        'empty',
        'icons',
        'server.gif',
        'logos',
        'logo.png',
        'logo-dark.svg'
      ]);
      expect(within(folderRow('logos')).getByText('(2 images)')).toBeVisible();
      expect(within(folderRow('logos')).getByText('Brand logos')).toBeVisible();
      expect(within(folderRow('icons')).getByText('(1 image)')).toBeVisible();
      expect(
        within(folderRow('empty')).getByText(labelEmptyFolder)
      ).toBeVisible();
    });

    it('draws a folder across the whole row', async () => {
      await initializeListing();

      const folderCell = folderRow('logos');
      const table = folderCell.closest('.MuiTable-root') as HTMLElement;

      expect(folderCell.getBoundingClientRect().width).toBeCloseTo(
        table.getBoundingClientRect().width,
        0
      );
    });

    it('shows each image as a thumbnail loaded once in view', async () => {
      await initializeListing();

      // Decorative, the name following it: it has no name of its own.
      const thumbnail = row('logo.png').querySelector('img') as HTMLElement;

      expect(thumbnail).toHaveAttribute('alt', '');
      expect(thumbnail).toHaveAttribute(
        'src',
        `/centreon/img/media/logos/logo.png?v=${encodeURIComponent(
          '2026-12-10T09:30:00+00:00'
        )}`
      );
      expect(thumbnail).toHaveAttribute('loading', 'lazy');
      expect(thumbnail).toHaveClass('object-contain');
    });

    it('shows the size of each image in the units of the user', async () => {
      await initializeListing();

      expect(within(row('logo.png')).getByText(/12\.3\skB/)).toBeVisible();
      expect(within(row('logo-dark.svg')).getByText(/2\sMB/)).toBeVisible();
      expect(within(row('server.gif')).getByText(/512\sbyte/)).toBeVisible();
    });

    it('tells when the file of an image is missing, without a broken picture', async () => {
      await initializeListing({ withMissingFile: true });

      const missing = row('gone.png');
      expect(within(missing).getByText(labelFileMissing)).toBeVisible();
      await waitForRequest('@getMissingFile');
      await waitFor(() => {
        expect(missing.querySelector('img')).toBeNull();
      });
      expect(row('logo.png').querySelector('img')).not.toBeNull();
    });

    it('tells how many objects show each image', async () => {
      await initializeListing();

      expect(
        within(row('logo.png')).getByText('Used by 3 objects')
      ).toBeInTheDocument();
      expect(
        within(row('server.gif')).getByText('Used by 1 object')
      ).toBeInTheDocument();
      expect(
        within(row('logo-dark.svg')).getByText('Not used')
      ).toBeInTheDocument();
    });

    it('shows how long ago each file changed, and exactly when on hover', async () => {
      initialize({ timezone: 'Pacific/Kiritimati' });
      await screen.findByText('logo.png');

      const modified = row('server.gif').querySelector('time') as HTMLElement;
      expect(modified).toHaveAttribute('datetime', '2026-12-11T14:00:00+00:00');
      expect(modified).toHaveTextContent(/ago|now|yesterday|last/);

      await userEvent.hover(modified);

      // 14:00 UTC on December 11 is 4 AM the next day, 14 hours ahead.
      const tooltip = await screen.findByRole('tooltip');
      expect(tooltip).toHaveTextContent(/December 12, 2026/);
      expect(tooltip).toHaveTextContent('Pacific/Kiritimati');
    });

    it('shows names and comments as text, never as markup', async () => {
      await initializeListing({
        selectedColumns: ['name', 'comment', 'actions']
      });

      expect(screen.getByText(xssName)).toBeInTheDocument();
      expect(document.querySelector('img[src="x"]')).toBeNull();
    });

    it('shows the columns chosen, the actions last', async () => {
      await initializeListing({
        selectedColumns: ['name', 'actions', 'comment']
      });

      expect(screen.queryByText(labelUsedBy)).not.toBeInTheDocument();
      expect(row('logo.png').querySelector('img')).toBeNull();

      const left = (label: string): number =>
        screen.getByText(label).getBoundingClientRect().left;
      expect(left(labelActions)).toBeGreaterThan(left(labelComment));
      expect(left(labelComment)).toBeGreaterThan(left(labelName));
    });

    it('searches once typing pauses, from the first page', async () => {
      await initializeListing({ many: true });

      await userEvent.click(screen.getByLabelText('Next page'));
      await waitForRequest('@getImages');

      await userEvent.type(screen.getByLabelText(labelSearch), 'logo');

      await waitFor(() => {
        const calls = getRequestCalls('@getImages');
        const { url } = calls[calls.length - 1].request;

        expect(url.searchParams.get('search')).toBe('logo');
        expect(url.searchParams.get('page')).toBe('1');
      });
      // One request for the word, not one per letter.
      expect(
        getRequestCalls('@getImages').filter(({ request }) =>
          request.url.searchParams.has('search')
        )
      ).toHaveLength(1);
    });

    it('narrows the listing to one folder, then back to every folder', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(labelFolder));
      await userEvent.click(
        await screen.findByRole('option', { name: 'icons' })
      );

      const { request } = await waitForRequest('@getImages');
      expect(request.url.searchParams.get('folder_id')).toBe('2');

      await userEvent.click(screen.getByLabelText(labelFolder));
      await userEvent.click(
        await screen.findByRole('option', { name: labelAllFolders })
      );

      const { request: allRequest } = await waitForRequest('@getImages');
      expect(allRequest.url.searchParams.has('folder_id')).toBe(false);
    });

    it('lists the images one after another when sorted by name', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText(`Column ${labelName}`));

      const { request } = await waitForRequest('@getImages');
      expect(request.url.searchParams.get('sort[name]')).toBe('desc');
      expect(request.url.searchParams.has('sort[folder]')).toBe(false);
      await waitFor(() => {
        expect(screen.queryByText('(2 images)')).not.toBeInTheDocument();
      });
      expect(rowTexts()).toEqual(['server.gif', 'logo.png', 'logo-dark.svg']);
    });

    it('goes back to every folder when the folder filter left names a folder gone', async () => {
      initialize({ storedFilters: { folderId: 42 } });
      await waitForRequest('@getFolders');

      await waitFor(() => {
        const calls = getRequestCalls('@getImages');

        expect(
          calls[calls.length - 1].request.url.searchParams.has('folder_id')
        ).toBe(false);
      });
      // The listing replaces the skeleton once the images answer.
      expect(await screen.findByLabelText(labelFolder)).toHaveValue(
        labelAllFolders
      );
    });

    it('keeps a folder filter on a folder of the last page of folders', async () => {
      initialize({ manyFolders: true, storedFilters: { folderId: 198 } });

      await waitFor(() => {
        expect(screen.getByLabelText(labelFolder)).toHaveValue('z_folder_099');
      });
      expect(
        getRequestCalls('@getImages').every(
          ({ request }) => request.url.searchParams.get('folder_id') === '198'
        )
      ).toBe(true);
    });

    it('keeps the folder filter when the folders cannot be loaded', async () => {
      initialize({ foldersFail: true, storedFilters: { folderId: 2 } });
      await waitForRequest('@getFolders');
      await screen.findByText('logo.png');

      expect(
        getRequestCalls('@getImages').every(
          ({ request }) => request.url.searchParams.get('folder_id') === '2'
        )
      ).toBe(true);
    });

    it('keeps the folder filter when there are more folders than it reads', async () => {
      initialize({ storedFilters: { folderId: 99_999 }, tooManyFolders: true });

      await waitFor(() => {
        expect(getRequestCalls('@getFolders')).toHaveLength(10);
      });
      await waitForRequest('@getImages');
      expect(
        getRequestCalls('@getImages').every(
          ({ request }) => request.url.searchParams.get('folder_id') === '99999'
        )
      ).toBe(true);
    });

    it('reads every page of folders', async () => {
      await initializeListing({ manyFolders: true });

      await waitFor(() => {
        expect(
          new Set(
            getRequestCalls('@getFolders').map(({ request }) =>
              request.url.searchParams.get('page')
            )
          )
        ).toEqual(new Set(['1', '2']));
      });
      await userEvent.click(screen.getByLabelText(labelFolder));

      expect(
        await screen.findByRole('option', { name: 'z_folder_099' })
      ).toBeInTheDocument();
    });

    it('selects within the page shown', async () => {
      await initializeListing({ many: true });
      interceptAPIRequest({
        alias: 'getSecondPage',
        method: Method.GET,
        path: `**${imagesEndpoint}?**`,
        query: { name: 'page', value: '2' },
        response: secondPageResponse
      });

      await userEvent.click(screen.getByLabelText('Select row 10'));
      await userEvent.click(screen.getByLabelText('Next page'));
      await waitForRequest('@getSecondPage');
      await screen.findByText('router.gif');

      // The image selected on the first page is not counted here.
      expect(screen.getByLabelText('Select all')).not.toBeChecked();
      expect(
        screen.queryByRole('button', { name: /^Delete \(/ })
      ).not.toBeInTheDocument();

      await userEvent.click(screen.getByLabelText('Select all'));

      expect(screen.getByLabelText('Select all')).toBeChecked();
      expect(
        await screen.findByRole('button', { name: 'Delete (1)' })
      ).toBeVisible();
    });

    it('pages through the images, an empty folder on the page its name sorts on', async () => {
      await initializeListing({ many: true });

      expect(await screen.findByText(labelEmptyFolder)).toBeVisible();

      await userEvent.click(screen.getByLabelText('Next page'));

      const { request } = await waitForRequest('@getImages');
      expect(request.url.searchParams.get('page')).toBe('2');
      // The empty folder sorts before the images of this page: it showed on
      // the first one.
      await waitFor(() => {
        expect(screen.queryByText(labelEmptyFolder)).not.toBeInTheDocument();
      });
    });

    it('goes back to the last page holding images once the page shown is emptied', async () => {
      await initializeListing({ many: true });
      interceptAPIRequest({
        alias: 'getSecondPage',
        method: Method.GET,
        path: `**${imagesEndpoint}?**`,
        query: { name: 'page', value: '2' },
        response: secondPageResponse
      });
      interceptRequest(
        Method.DELETE,
        `**${getImageEndpoint({ id: 13 })}`,
        () => new HttpResponse(null, { status: 204 }),
        'deleteImage13'
      );

      await userEvent.click(screen.getByLabelText('Next page'));
      await screen.findByText('router.gif');

      await userEvent.click(
        within(row('router.gif')).getByRole('button', {
          name: labelDeleteImage
        })
      );
      const dialog = await screen.findByRole('dialog');
      // Its last image deleted, the second page holds none.
      interceptAPIRequest({
        alias: 'getEmptiedPage',
        method: Method.GET,
        path: `**${imagesEndpoint}?**`,
        query: { name: 'page', value: '2' },
        response: { ...emptyImagesResponse, totalItems: 30 }
      });
      const firstPageCalls = getRequestCalls('@getImages').length;
      await userEvent.click(
        within(dialog).getByRole('button', { name: labelDelete })
      );

      await waitForRequest('@deleteImage13');
      await waitForRequest('@getEmptiedPage');
      await waitFor(() => {
        expect(getRequestCalls('@getImages').length).toBeGreaterThan(
          firstPageCalls
        );
      });
      const calls = getRequestCalls('@getImages');
      expect(calls[calls.length - 1].request.url.searchParams.get('page')).toBe(
        '1'
      );
      expect(await screen.findByText('logo.png')).toBeVisible();
      expect(screen.queryByText(labelNoImageFound)).not.toBeInTheDocument();
    });

    it('refreshes the images and the folders on demand', async () => {
      await initializeListing();
      await waitForRequest('@getFolders');

      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      await waitForRequest('@getImages');
      await waitForRequest('@getFolders');
      expect(screen.getByRole('button', { name: labelRefresh })).toBeEnabled();
    });

    it('offers to upload a first image when there is none', async () => {
      initialize({ isEmpty: true });

      expect(await screen.findByText(labelNoImage)).toBeVisible();
      expect(screen.getByRole('button', { name: 'create' })).toBeVisible();
    });

    it('says the folders could not be loaded rather than that there is no image', async () => {
      initialize({ foldersFail: true, isEmpty: true });
      await waitForRequest('@getFolders');

      expect(await screen.findByText(labelFoldersLoadFailed)).toBeVisible();
      expect(screen.queryByText(labelNoImage)).not.toBeInTheDocument();

      interceptAPIRequest({
        alias: 'getFoldersAgain',
        method: Method.GET,
        path: `**${foldersEndpoint}?**`,
        response: foldersResponse
      });
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitForRequest('@getFoldersAgain');
      expect(await screen.findByText(labelEmptyFolder)).toBeVisible();
      expect(folderRow('logos')).toBeVisible();
    });

    it('offers to try again when the images cannot be loaded', async () => {
      initialize({ listFails: true });
      await waitForRequest('@getImages');

      expect(await screen.findByText(labelLoadFailed)).toBeVisible();

      interceptAPIRequest({
        alias: 'getImagesAgain',
        method: Method.GET,
        path: `**${imagesEndpoint}?**`,
        response: imagesResponse
      });
      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitForRequest('@getImagesAgain');
      expect(await screen.findByText('logo.png')).toBeVisible();
    });

    it('keeps the images shown when a refresh fails, and says so', async () => {
      await initializeListing();

      interceptAPIRequest({
        alias: 'getImagesFails',
        method: Method.GET,
        path: `**${imagesEndpoint}?**`,
        response: { code: 500, message: 'Internal error' },
        statusCode: 500
      });
      await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

      expect(await screen.findByText(labelLoadingFailed)).toBeVisible();
      expect(screen.getByText('logo.png')).toBeVisible();
    });

    it('keeps the listing its height when the body has no alert to show', async () => {
      await initializeListing();

      const listing = screen
        .getByText('logo.png')
        .closest('.MuiTable-root') as HTMLElement;

      expect(listing.getBoundingClientRect().height).toBeGreaterThan(200);
    });
  });
};
