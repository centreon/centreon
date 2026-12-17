import { waitForRequest } from '@test-setup/api';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import AnalyzeResources from '../AnalyzeResources/AnalyzeResources';
import {
  labelAiBudgetExhausted,
  labelAnswerTruncated,
  labelExplain
} from '../translatedLabels';
import { expectTooltip } from './helpers';
import initialize from './initialize';
import {
  aiErrorMessage,
  model,
  resourceExplanationResponse,
  selectedResources
} from './utils';

export default (): void => {
  describe('AnalyzeResources', () => {
    it('says when the explanation was cut short', async () => {
      initialize(<AnalyzeResources resources={[selectedResources[0]]} />, {
        responses: {
          explainResource: { ...resourceExplanationResponse, truncated: true }
        }
      });

      await userEvent.click(
        await screen.findByRole('button', { name: labelExplain })
      );

      expect(await screen.findByText(labelAnswerTruncated)).toBeVisible();
    });

    it('explains a single selected resource through the explanation feature', async () => {
      initialize(<AnalyzeResources resources={[selectedResources[0]]} />);

      // a single resource turns the action into the explain feature
      await userEvent.click(
        await screen.findByRole('button', { name: labelExplain })
      );

      const { request } = await waitForRequest('@explainResource');
      const body = request.body as Record<string, unknown>;

      expect(body.name).toBe('Ping');
      expect(body.resource_type).toBe('service');
      expect(body.status).toBe('CRITICAL');
      expect(body.information).toBe('CRITICAL - Packet loss = 100%');
      expect(body.parent_name).toBe('db-server-01');

      expect(
        await screen.findByText('The ping check lost all packets', {
          exact: false
        })
      ).toBeVisible();
      expect(await screen.findByText(model, { exact: false })).toBeVisible();
      // a single resource reuses the explanation dialog, host in the title
      expect(
        await screen.findByText('on db-server-01', { exact: false })
      ).toBeVisible();
    });

    it('is visible but disabled when the AI budget is exhausted', async () => {
      initialize(<AnalyzeResources resources={[selectedResources[0]]} />, {
        availability: { is_available: false, reason: 'budget_exhausted' }
      });

      await waitForRequest('@getAiAvailability');

      const button = await screen.findByRole('button', { name: labelExplain });

      expect(button).toBeVisible();
      expect(button).toBeDisabled();
      await expectTooltip(button, labelAiBudgetExhausted);
    });

    it('closes the dialog and shows the error once when the explanation fails', async () => {
      initialize(<AnalyzeResources resources={[selectedResources[0]]} />, {
        failures: { explainResource: 409 }
      });

      await userEvent.click(
        await screen.findByRole('button', { name: labelExplain })
      );

      await waitForRequest('@explainResource');

      expect(await screen.findByText(aiErrorMessage)).toBeVisible();
      await waitFor(() =>
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
      );
      expect(screen.getAllByText(aiErrorMessage)).toHaveLength(1);
    });

    it('is hidden when no AI provider is enabled', async () => {
      initialize(<AnalyzeResources resources={selectedResources} />, {
        availability: { is_available: false, reason: 'no_provider' }
      });

      await waitForRequest('@getAiAvailability');

      await waitFor(() =>
        expect(
          screen.queryByRole('button', { name: labelExplain })
        ).not.toBeInTheDocument()
      );
    });
  });
};
