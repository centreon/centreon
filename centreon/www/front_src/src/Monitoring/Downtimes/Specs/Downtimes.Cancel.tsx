import {
  getRequestCalls,
  interceptRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HttpResponse } from 'msw';

import { labelServerUnreachable } from '../../shared/translatedLabels';
import { getDowntimeEndpoint } from '../api/endpoints';
import {
  labelCancelDowntime,
  labelCancelDowntimes,
  labelCancelDowntimeTitle,
  labelCancellationRequested,
  labelKeep,
  labelNoLongerVisible
} from '../translatedLabels';
import initialize, { cancelRefusedMessages } from './initialize';
import { notCancellableResponse } from './utils';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getDowntimes');
  await screen.findByText('Disk replacement');
};

const row = (text: string): HTMLElement =>
  screen.getByText(text).closest('[role="row"]') as HTMLElement;

const cancelFromRow = async (text: string): Promise<void> => {
  await userEvent.click(
    within(row(text)).getByRole('button', { name: labelCancelDowntime })
  );
};

const massCancelButton = (count: number): HTMLElement =>
  screen.getByRole('button', { name: `Cancel (${count})` });

const confirm = async (label = labelCancelDowntime): Promise<void> => {
  await userEvent.click(
    within(await screen.findByRole('dialog')).getByRole('button', {
      name: label
    })
  );
};

// By the ids of the fixtures: 1 in progress, 2 scheduled, 3 finished, 4
// cancelled.
const selectRows = async (...indexes: Array<number>): Promise<void> => {
  for (const index of indexes) {
    await userEvent.click(screen.getByLabelText(`Select row ${index}`));
  }
};

export default () => {
  describe('Cancel: ', () => {
    it('cancels a downtime once confirmed, naming its resource', async () => {
      await initializeListing();

      await cancelFromRow('Disk replacement');

      expect(
        await screen.findByText(labelCancelDowntimeTitle)
      ).toBeInTheDocument();
      expect(
        screen.getByText(
          'The downtime on web-01 will be cancelled: alerts and notifications will no longer be suspended.'
        )
      ).toBeInTheDocument();

      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
      // The listing is asked again, the cancellation being applied
      // asynchronously.
      await waitForRequest('@getDowntimes');
    });

    it('keeps the downtime when the dialog is dismissed', async () => {
      await initializeListing();

      await cancelFromRow('Disk replacement');
      await userEvent.click(
        await screen.findByRole('button', { name: labelKeep })
      );

      await waitFor(() => {
        expect(
          screen.queryByText(labelCancelDowntimeTitle)
        ).not.toBeInTheDocument();
      });
      expect(getRequestCalls('@cancelDowntime1')).toHaveLength(0);
    });

    it('cancels the selected downtimes, one request each', async () => {
      await initializeListing();

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));

      expect(
        await screen.findByText('Cancel 2 downtimes?')
      ).toBeInTheDocument();
      await confirm(labelCancelDowntimes);

      await waitForRequest('@cancelDowntime1');
      await waitForRequest('@cancelDowntime2');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
    });

    it('cancels only the selected downtimes still active', async () => {
      await initializeListing();

      await selectRows(1, 3, 4);
      await userEvent.click(massCancelButton(1));
      expect(
        await screen.findByText(labelCancelDowntimeTitle)
      ).toBeInTheDocument();
      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
      expect(getRequestCalls('@cancelDowntime3')).toHaveLength(0);
      expect(getRequestCalls('@cancelDowntime4')).toHaveLength(0);
    });

    it('cancels only the selected downtimes the user may cancel', async () => {
      await initializeListing({ canScheduleServices: false });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(1));
      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
      expect(getRequestCalls('@cancelDowntime2')).toHaveLength(0);
    });

    it('offers no cancellation for a selection of downtimes over', async () => {
      await initializeListing();

      await selectRows(3, 4);

      expect(
        screen.queryByRole('button', { name: /^Cancel \(/ })
      ).not.toBeInTheDocument();
    });

    it('reports a downtime no longer active, and lets it leave the selection', async () => {
      await initializeListing({ cancelFails: { 2: 409 } });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      await waitForRequest('@cancelDowntime1');
      await waitForRequest('@cancelDowntime2');
      expect(
        await screen.findByText(
          `1 of the 2 downtimes could not be cancelled: ${cancelRefusedMessages[409]}`
        )
      ).toBeInTheDocument();
      expect(
        screen.queryByText(labelCancellationRequested)
      ).not.toBeInTheDocument();
      // A refusal would be refused again: nothing is left to retry.
      await waitFor(() => {
        expect(
          screen.queryByRole('button', { name: /^Cancel \(/ })
        ).not.toBeInTheDocument();
      });
    });

    it('reports a downtime out of sight and one no longer active, leaving neither selected', async () => {
      await initializeListing({ cancelFails: { 2: 409 }, cancelGone: [1] });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      expect(
        await screen.findByText(
          `None of the 2 downtimes could be cancelled: ${labelNoLongerVisible}; ${cancelRefusedMessages[409]}`
        )
      ).toBeInTheDocument();
      expect(
        screen.queryByText(labelCancellationRequested)
      ).not.toBeInTheDocument();
      await waitFor(() => {
        expect(
          screen.queryByRole('button', { name: /^Cancel \(/ })
        ).not.toBeInTheDocument();
      });
    });

    it('keeps selected, for a retry, the downtimes whose cancellation got no answer', async () => {
      await initializeListing({ cancelNetworkFails: [2] });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      // In words, not the browser's own text.
      expect(
        await screen.findByText(
          `1 of the 2 downtimes could not be cancelled: ${labelServerUnreachable}`
        )
      ).toBeInTheDocument();
      expect(
        await screen.findByRole('button', { name: 'Cancel (1)' })
      ).toBeEnabled();
    });

    it('keeps selected, for a retry, the downtimes the server failed to cancel', async () => {
      await initializeListing({ cancelFails: { 1: 503, 2: 503 } });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      expect(
        await screen.findByText(
          `None of the 2 downtimes could be cancelled: ${cancelRefusedMessages[503]}`
        )
      ).toBeInTheDocument();
      expect(
        await screen.findByRole('button', { name: 'Cancel (2)' })
      ).toBeEnabled();
    });

    it('reports the reason of a refused cancellation', async () => {
      await initializeListing({ cancelFails: { 1: 409 } });

      await cancelFromRow('Disk replacement');
      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(
        await screen.findByText(cancelRefusedMessages[409])
      ).toBeInTheDocument();
      expect(
        screen.queryByText(labelCancellationRequested)
      ).not.toBeInTheDocument();
    });

    it('lets a forbidden cancellation leave the selection, as it would be refused again', async () => {
      await initializeListing({ cancelFails: { 2: 403 } });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      await waitForRequest('@cancelDowntime2');
      expect(
        await screen.findByText(
          `1 of the 2 downtimes could not be cancelled: ${cancelRefusedMessages[403]}`
        )
      ).toBeInTheDocument();
      expect(
        screen.queryByText(labelCancellationRequested)
      ).not.toBeInTheDocument();
      await waitFor(() => {
        expect(
          screen.queryByRole('button', { name: /^Cancel \(/ })
        ).not.toBeInTheDocument();
      });
    });

    it('does not take a downtime out of sight as cancelled', async () => {
      await initializeListing({ cancelGone: [1] });

      await cancelFromRow('Disk replacement');
      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(await screen.findByText(labelNoLongerVisible)).toBeInTheDocument();
      expect(
        screen.queryByText(labelCancellationRequested)
      ).not.toBeInTheDocument();
    });

    it('keeps the other selected downtimes when one is cancelled from its row', async () => {
      await initializeListing();

      await selectRows(2);
      await cancelFromRow('Disk replacement');
      await confirm();

      await waitForRequest('@cancelDowntime1');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
      expect(
        await screen.findByRole('button', { name: 'Cancel (1)' })
      ).toBeInTheDocument();
    });

    it('cancels a downtime a recurrent schedule set, like any other', async () => {
      await initializeListing();

      await cancelFromRow('HTTP');
      expect(
        await screen.findByText(
          'The downtime on web-01 / HTTP will be cancelled: alerts and notifications will no longer be suspended.'
        )
      ).toBeInTheDocument();
      await confirm();

      await waitForRequest('@cancelDowntime2');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
    });

    it('cannot be closed while a cancellation is under way', async () => {
      await initializeListing();

      let answer = (): void => undefined;
      const answered = new Promise<void>((resolve) => {
        answer = resolve;
      });
      interceptRequest(
        Method.DELETE,
        `**${getDowntimeEndpoint({ id: 1 })}`,
        async () => {
          await answered;

          return new HttpResponse(null, { status: 202 });
        },
        'slowCancelDowntime1'
      );

      await cancelFromRow('Disk replacement');
      await confirm();

      const dialog = screen.getByRole('dialog');
      await waitFor(() => {
        expect(
          within(dialog).getByRole('button', { name: labelKeep })
        ).toBeDisabled();
      });
      expect(
        within(dialog).queryByRole('button', { name: 'close' })
      ).not.toBeInTheDocument();

      await userEvent.keyboard('{Escape}');
      await userEvent.click(
        document.querySelector('.MuiDialog-container') as HTMLElement
      );
      // Given time to close, which it must not do.
      await expect(
        waitFor(
          () => {
            expect(
              screen.queryByText(labelCancelDowntimeTitle)
            ).not.toBeInTheDocument();
          },
          { timeout: 500 }
        )
      ).rejects.toThrow();

      answer();

      await waitForRequest('@slowCancelDowntime1');
      await waitFor(() => {
        expect(
          screen.queryByText(labelCancelDowntimeTitle)
        ).not.toBeInTheDocument();
      });
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
    });

    it('keeps the dialog busy until every cancellation of the selection is answered', async () => {
      await initializeListing();

      // The first request answers last: the dialog must wait for it too.
      let answerFirst = (): void => undefined;
      const firstAnswered = new Promise<void>((resolve) => {
        answerFirst = resolve;
      });
      interceptRequest(
        Method.DELETE,
        `**${getDowntimeEndpoint({ id: 1 })}`,
        async () => {
          await firstAnswered;

          return new HttpResponse(null, { status: 202 });
        },
        'slowCancelDowntime1'
      );

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      const dialog = await screen.findByRole('dialog');
      const confirmButton = within(dialog).getByRole('button', {
        name: labelCancelDowntimes
      });
      await userEvent.click(confirmButton);

      await waitForRequest('@cancelDowntime2');
      // Given time to re-enable, which it must not do.
      await expect(
        waitFor(
          () => {
            expect(confirmButton).toBeEnabled();
          },
          { timeout: 500 }
        )
      ).rejects.toThrow();

      answerFirst();

      await waitForRequest('@slowCancelDowntime1');
      expect(
        await screen.findByText(labelCancellationRequested)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
      });
      // Both cancelled: they leave the selection.
      expect(screen.getByLabelText('Select row 1')).not.toBeChecked();
      expect(screen.getByLabelText('Select row 2')).not.toBeChecked();
    });

    it('shows the reason of a refusal with its quotes as written', async () => {
      await initializeListing({ cancelFails: { 1: 409 } });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      // The API's text: `"web-01"`, never `&quot;web-01&quot;`.
      expect(
        await screen.findByText(
          '1 of the 2 downtimes could not be cancelled: The downtime of the host "web-01" cannot be cancelled: it is already over.'
        )
      ).toBeInTheDocument();
    });

    it('says once a reason all the refusals share', async () => {
      await initializeListing({ cancelFails: { 1: 409, 2: 409 } });

      await selectRows(1, 2);
      await userEvent.click(massCancelButton(2));
      await confirm(labelCancelDowntimes);

      expect(
        await screen.findByText(
          `None of the 2 downtimes could be cancelled: ${cancelRefusedMessages[409]}`
        )
      ).toBeInTheDocument();
    });

    it('offers no cancellation of an active downtime the API would not cancel', async () => {
      initialize({ listResponse: notCancellableResponse });
      await screen.findByText('Poller gone');

      expect(
        within(row('Poller gone')).queryByRole('button', {
          name: labelCancelDowntime
        })
      ).not.toBeInTheDocument();
      await selectRows(6);
      expect(
        screen.queryByRole('button', { name: /^Cancel \(/ })
      ).not.toBeInTheDocument();
    });
  });
};
