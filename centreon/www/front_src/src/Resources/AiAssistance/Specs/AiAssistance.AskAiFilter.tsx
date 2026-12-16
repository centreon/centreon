import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { atom, useAtomValue, useSetAtom } from 'jotai';

import {
  appliedFilterAtom,
  applyCurrentFilterDerivedAtom,
  searchAtom
} from '../../Filter/filterAtoms';
import { listingAtom, sendingAtom } from '../../Listing/listingAtoms';
import { ResourceListing } from '../../models';
import AskAiFilter from '../AskAiFilter/AskAiFilter';
import {
  aiAlertCorrelationEndpoint,
  aiResourceFilterEndpoint
} from '../api/endpoints';
import {
  labelAiBudgetExhausted,
  labelAiCouldNotTranslate,
  labelAskAi,
  labelAskAiApply,
  labelAskAiPlaceholder,
  labelAskAiUnsupported
} from '../translatedLabels';
import {
  closeDialog,
  expectNewKernelRequest,
  expectTooltip,
  findResultLoader,
  interceptSlowFirstRequest,
  waitForAllAnswers
} from './helpers';
import initialize from './initialize';
import {
  aiErrorMessage,
  derivedQuery,
  displayedListing,
  emptyFilterTranslationResponse,
  explainCurrentViewResponse,
  explainDerivedQueryResponse,
  filterTranslationResponse,
  getDerivedListing,
  getErrorResponse,
  model,
  unsupportedResponse
} from './utils';

type Store = ReturnType<typeof initialize>;

// Remounts the filter bar whenever the key changes, as a page change does.
const remountKeyAtom = atom(0);

const RemountableAskAiFilter = (): JSX.Element => {
  const key = useAtomValue(remountKeyAtom);

  return <AskAiFilter key={key} />;
};

// The search field of the filter bar, which applies its search on Enter.
const AskAiFilterInSearchField = (): JSX.Element => {
  const applyCurrentFilter = useSetAtom(applyCurrentFilterDerivedAtom);

  return (
    // biome-ignore lint/a11y/noStaticElementInteractions: stands for the search field
    <div
      onKeyDown={(event) => {
        if (event.key === 'Enter') {
          applyCurrentFilter();
        }
      }}
    >
      <AskAiFilter />
    </div>
  );
};

// What the resources listing does when it loads a filter, one render at a
// time: the listing lands, then the loading flag clears.
const loadListing = (store: Store, listing?: ResourceListing): void => {
  act(() => {
    store.set(sendingAtom, true);
  });
  act(() => {
    if (listing) {
      store.set(listingAtom, listing);
    }
  });
  act(() => {
    store.set(sendingAtom, false);
  });
};

const waitForSearch = (store: Store, search: string): Promise<void> =>
  waitFor(() => {
    // the filter rebuild can leave a trailing separator in the search string
    expect(store.get(searchAtom).trim()).toBe(search);
  });

const getCorrelatedNames = async (): Promise<Array<string>> => {
  const { request } = await waitForRequest('@correlateAlerts');

  return (request.body as { resources: Array<{ name: string }> }).resources.map(
    ({ name }) => name
  );
};

const ask = async (prompt: string): Promise<void> => {
  await userEvent.click(
    await screen.findByRole('button', { name: labelAskAi })
  );
  await userEvent.type(
    await screen.findByRole('textbox', { name: labelAskAiPlaceholder }),
    prompt
  );
  await userEvent.click(screen.getByRole('button', { name: labelAskAiApply }));
};

export default (): void => {
  describe('AskAiFilter', () => {
    it('applies the translated search expression for a filter intent', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: filterTranslationResponse
      });

      await ask('critical services');

      const { request } = await waitForRequest('@translateFilter');

      expectNewKernelRequest(request.url, aiResourceFilterEndpoint);
      expect((request.body as { prompt: string }).prompt).toBe(
        'critical services'
      );

      await waitForSearch(store, 'type:service status:critical');
    });

    it('warns when no filter could be derived', async () => {
      initialize(<AskAiFilter />, {
        filterTranslation: emptyFilterTranslationResponse
      });

      await ask('hello there');

      await waitForRequest('@translateFilter');

      expect(await screen.findByText(labelAiCouldNotTranslate)).toBeVisible();
    });

    it('explains the current view for an explain intent', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainCurrentViewResponse
      });
      store.set(listingAtom, displayedListing);

      await ask('why is everything failing?');

      const { request } = await waitForRequest('@correlateAlerts');

      expect(
        (request.body as { resources: Array<unknown> }).resources
      ).toHaveLength(2);

      expect(
        await screen.findByText('The host db-server-01 is down', {
          exact: false
        })
      ).toBeVisible();
      expect(await screen.findByText(model, { exact: false })).toBeVisible();
    });

    it('explains the derived filter once its first page has loaded', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainDerivedQueryResponse
      });
      store.set(listingAtom, displayedListing);

      await ask('why are the critical services failing?');

      await waitForRequest('@translateFilter');
      await waitForSearch(store, derivedQuery);

      // another page of the filter lands first: it is not explained
      loadListing(store, getDerivedListing(2));
      loadListing(store, getDerivedListing());

      expect(
        await screen.findByText('AI explanation — Disk-/var')
      ).toBeVisible();

      const { request } = await waitForRequest('@explainResource');

      expect((request.body as { name: string }).name).toBe('Disk-/var');
      expect(getRequestCalls('@explainResource')).toHaveLength(1);
      expect(getRequestCalls('@correlateAlerts')).toHaveLength(0);
    });

    it('drops the explanation of the derived filter when its listing fails to load', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainDerivedQueryResponse
      });
      store.set(listingAtom, displayedListing);

      await ask('why are the critical services failing?');

      await waitForRequest('@translateFilter');
      await waitForSearch(store, derivedQuery);

      // the load settles without a listing
      loadListing(store);
      // a later refresh is not taken for the answer
      loadListing(store, getDerivedListing());

      await waitFor(() =>
        expect(store.get(listingAtom)).toEqual(getDerivedListing())
      );
      await new Promise((resolve) => {
        setTimeout(resolve, 100);
      });

      expect(screen.queryByRole('dialog')).toBeNull();
      expect(getRequestCalls('@explainResource')).toHaveLength(0);
      expect(getRequestCalls('@correlateAlerts')).toHaveLength(0);
    });

    it('explains the current view when the derived query is the current search', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainDerivedQueryResponse
      });
      store.set(searchAtom, derivedQuery);
      store.set(listingAtom, displayedListing);

      await ask('why are the critical services failing?');

      expect(await getCorrelatedNames()).toEqual(['Ping', 'db-server-01']);
      expect(store.get(searchAtom)).toBe(derivedQuery);
    });

    it('warns when the question is neither a filter nor an explanation', async () => {
      initialize(<AskAiFilter />, { filterTranslation: unsupportedResponse });

      await ask('write me a poem');

      await waitForRequest('@translateFilter');

      expect(await screen.findByText(labelAskAiUnsupported)).toBeVisible();
    });

    it('shows the error only once when the translation fails', async () => {
      initialize(<AskAiFilter />, { failures: { translateFilter: 502 } });

      await ask('critical services');

      await waitForRequest('@translateFilter');

      expect(await screen.findByText(aiErrorMessage)).toBeVisible();
      expect(screen.getAllByText(aiErrorMessage)).toHaveLength(1);
      expect(screen.queryByText(labelAiCouldNotTranslate)).toBeNull();
    });

    it('closes the dialog and shows the error once when the explanation fails', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainCurrentViewResponse
      });
      store.set(listingAtom, displayedListing);

      const releaseFirst = interceptSlowFirstRequest({
        alias: 'failingCorrelation',
        first: { body: getErrorResponse(502), status: 502 },
        next: { analysis: 'Unused', model },
        path: `**/api${aiAlertCorrelationEndpoint}`
      });

      await ask('why is everything failing?');

      const loader = await findResultLoader();

      releaseFirst();

      expect(await screen.findByText(aiErrorMessage)).toBeVisible();
      await waitFor(() =>
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
      );
      expect(loader).not.toBeInTheDocument();
      expect(screen.getAllByText(aiErrorMessage)).toHaveLength(1);
    });

    it('ignores the late answer of a superseded explanation', async () => {
      const store = initialize(<AskAiFilter />, {
        filterTranslation: explainCurrentViewResponse
      });
      store.set(listingAtom, displayedListing);

      const releaseFirst = interceptSlowFirstRequest({
        alias: 'slowCorrelation',
        first: { body: { analysis: 'First analysis', model } },
        next: { analysis: 'Second analysis', model },
        path: `**/api${aiAlertCorrelationEndpoint}`
      });

      await ask('why is everything failing?');
      expect(await findResultLoader()).toBeVisible();
      await closeDialog();

      await ask('why is everything failing?');
      expect(await screen.findByText('Second analysis')).toBeVisible();

      releaseFirst();
      await waitForAllAnswers('@slowCorrelation');

      expect(screen.getByText('Second analysis')).toBeVisible();
      expect(screen.queryByText('First analysis')).toBeNull();
    });

    it('ignores the late answer of an explanation superseded after a remount', async () => {
      const store = initialize(<RemountableAskAiFilter />, {
        filterTranslation: explainCurrentViewResponse
      });
      store.set(listingAtom, displayedListing);

      const releaseFirst = interceptSlowFirstRequest({
        alias: 'slowCorrelation',
        first: { body: { analysis: 'First analysis', model } },
        next: { analysis: 'Second analysis', model },
        path: `**/api${aiAlertCorrelationEndpoint}`
      });

      await ask('why is everything failing?');
      await waitFor(() =>
        expect(getRequestCalls('@slowCorrelation')).toHaveLength(1)
      );

      act(() => {
        store.set(remountKeyAtom, 1);
      });

      // the dialog lives in the store: it survives the remount
      expect(await findResultLoader()).toBeVisible();
      await closeDialog();

      await ask('why is everything failing?');
      expect(await screen.findByText('Second analysis')).toBeVisible();

      releaseFirst();
      await waitForAllAnswers('@slowCorrelation');

      expect(screen.getByText('Second analysis')).toBeVisible();
      expect(screen.queryByText('First analysis')).toBeNull();
    });

    it('closes the popup on Escape and gives the focus back to its button', async () => {
      initialize(<AskAiFilter />);

      const trigger = await screen.findByRole('button', { name: labelAskAi });

      await userEvent.click(trigger);

      const input = await screen.findByRole('textbox', {
        name: labelAskAiPlaceholder
      });

      await waitFor(() => expect(input).toHaveFocus());

      await userEvent.keyboard('{Escape}');

      await waitFor(() =>
        expect(
          screen.queryByRole('textbox', { name: labelAskAiPlaceholder })
        ).toBeNull()
      );
      expect(trigger).toHaveFocus();
    });

    it('does not apply the search typed in the filter bar on Enter in the prompt', async () => {
      const store = initialize(<AskAiFilterInSearchField />, {
        filterTranslation: unsupportedResponse
      });
      const appliedFilter = store.get(appliedFilterAtom);

      act(() => {
        store.set(searchAtom, 'typed search');
      });

      await userEvent.click(
        await screen.findByRole('button', { name: labelAskAi })
      );
      await userEvent.type(
        await screen.findByRole('textbox', { name: labelAskAiPlaceholder }),
        'critical services{Enter}'
      );
      await waitForRequest('@translateFilter');

      expect(await screen.findByText(labelAskAiUnsupported)).toBeVisible();
      expect(store.get(appliedFilterAtom)).toBe(appliedFilter);
      expect(store.get(searchAtom)).toBe('typed search');
    });

    it('is visible but disabled when the AI budget is exhausted', async () => {
      initialize(<AskAiFilter />, {
        availability: { is_available: false, reason: 'budget_exhausted' }
      });

      await waitForRequest('@getAiAvailability');

      const button = await screen.findByRole('button', { name: labelAskAi });

      expect(button).toBeDisabled();
      await expectTooltip(button, labelAiBudgetExhausted);
    });

    it('is hidden, without any error, when the user may not check the AI availability', async () => {
      initialize(<AskAiFilter />, { availabilityStatus: 403 });

      await waitForRequest('@getAiAvailability');

      await waitFor(() =>
        expect(
          screen.queryByRole('button', { name: labelAskAi })
        ).not.toBeInTheDocument()
      );
      expect(screen.queryByText(aiErrorMessage)).toBeNull();
    });
  });
};
