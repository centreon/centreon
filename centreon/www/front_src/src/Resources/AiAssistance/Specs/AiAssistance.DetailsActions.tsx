import { aclAtom } from '@centreon/ui-context';

import { waitForRequest } from '@test-setup/api';
import { screen, waitFor } from '@testing-library/react';

import { panelWidthStorageAtom } from '../../Details/detailsAtoms';
import DetailsActions from '../../Details/tabs/Details/DetailsActions';
import { labelAcknowledge } from '../../translatedLabels';
import initialize from './initialize';

const actions = {
  acknowledgement: true,
  check: true,
  comment: true,
  disacknowledgement: true,
  downtime: true,
  forced_check: true,
  submit_status: true
};

const acl = {
  actions: { host: actions, metaservice: actions, service: actions }
};

const details = {
  id: 1,
  is_acknowledged: false,
  is_in_downtime: false,
  type: 'service'
};

// Between the widths under which the actions condense, without and with AI.
const panelWidth = 650;

export default (): void => {
  describe('Details actions', () => {
    const renderActions = (
      availability: {
        is_available: boolean;
        reason?: string;
      },
      availabilityDelay = 0
    ): void => {
      const store = initialize(<DetailsActions details={details as never} />, {
        availability,
        availabilityDelay
      });

      store.set(aclAtom, acl as never);
      store.set(panelWidthStorageAtom, panelWidth);
    };

    it('condenses the actions into icons at a 650 px panel width when an AI provider is configured', async () => {
      // held back, so that the actions show before the availability is known
      renderActions({ is_available: true }, 2000);

      // not condensed at this width until an AI provider is known
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelAcknowledge })
        ).toHaveTextContent(labelAcknowledge)
      );

      await waitForRequest('@getAiAvailability');

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelAcknowledge })
        ).not.toHaveTextContent(labelAcknowledge)
      );
    });

    it('displays the actions as buttons at a 650 px panel width when no AI provider is configured', async () => {
      renderActions({ is_available: false, reason: 'no_provider' });

      await waitForRequest('@getAiAvailability');

      expect(
        await screen.findByRole('button', { name: labelAcknowledge })
      ).toHaveTextContent(labelAcknowledge);
    });
  });
};
