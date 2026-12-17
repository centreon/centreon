import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelAddCurve,
  labelAreaColor,
  labelComment,
  labelDefaultCurve,
  labelDefaultCurveLocked,
  labelFillArea,
  labelForbiddenCharacters,
  labelInvalidColor,
  labelInvertCurve,
  labelLegendName,
  labelLineColor,
  labelMetricName,
  labelName,
  labelOneService,
  labelOrder,
  labelRandom,
  labelRandomColorHelper,
  labelRequired,
  labelService,
  labelStackCurve,
  labelTransparency,
  labelUnreadableMetricName
} from '../translatedLabels';
import {
  getPanel,
  getSaveButton,
  initializeListing,
  openCreationForm,
  openRow,
  refusedMessage
} from './initialize';
import { unusableMetricNames } from './utils';

// What a curve named and aimed at a metric, nothing else changed, sends.
const defaultPayload = {
  area_color: null,
  color_mode: 'manual',
  comment: null,
  is_filled: false,
  is_inverted: false,
  is_stacked: false,
  legend: null,
  legend_values: { average: true, maximum: false, minimum: false },
  line_color: '#0000FF',
  metric_name: 'cpu*',
  name: 'CPU',
  order: null,
  round_min_max: false,
  service: null,
  transparency: 80
};

// The panel shows before the form it loads: wait for the field.
const getField = async (label: string): Promise<HTMLInputElement> =>
  (await within(await getPanel()).findByLabelText(label, {
    selector: 'input, textarea'
  })) as HTMLInputElement;

const fillIdentity = async (): Promise<void> => {
  await userEvent.type(await getField(labelName), 'CPU');
  await userEvent.type(await getField(labelMetricName), 'cpu*');
};

const save = async (): Promise<void> => {
  const saveButton = await getSaveButton();

  await waitFor(() => expect(saveButton).toBeEnabled());
  await userEvent.click(saveButton);
};

export default () => {
  describe('Creation: ', () => {
    it('creates a curve from a name and a metric, with the engine defaults', async () => {
      await initializeListing();
      await openCreationForm();

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent(labelAddCurve);

      await fillIdentity();
      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.url.pathname).toContain('/api/configuration/graph_curves');
      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.body).toEqual(defaultPayload);

      expect(await screen.findByText('Curve created')).toBeVisible();
      await waitFor(() =>
        expect(
          screen.queryByTestId(panelDataTestIds.content)
        ).not.toBeInTheDocument()
      );
    });

    it('suggests the metric names the storage knows, and keeps free text', async () => {
      await initializeListing();
      await openCreationForm();

      const metricName = await getField(labelMetricName);

      await userEvent.type(metricName, 'tra');

      await waitFor(() =>
        expect(
          getRequestCalls('@getMetricNames').some(
            ({ request }) => request.url.searchParams.get('search') === 'tra'
          )
        ).toBe(true)
      );

      const rta = await screen.findByRole('option', { name: 'rta' });

      unusableMetricNames.forEach((name) => {
        expect(screen.queryByRole('option', { name })).not.toBeInTheDocument();
      });

      await userEvent.click(rta);

      await waitFor(() => expect(metricName).toHaveValue('rta'));
    });

    it('applies a curve to one service', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(
        screen.getByRole('button', { name: labelOneService })
      );

      // Required as soon as the curve applies to one service.
      expect(await getSaveButton()).toBeDisabled();

      const service = await getField(labelService);

      await userEvent.type(service, 'web');

      const { request } = await waitForRequest('@getServices');

      expect(request.url.pathname).toContain(
        '/api/configuration/graph_curves/services'
      );
      await waitFor(() =>
        expect(
          getRequestCalls('@getServices').some(
            ({ request: call }) => call.url.searchParams.get('search') === 'web'
          )
        ).toBe(true)
      );

      await userEvent.click(
        await screen.findByRole('option', { name: 'web-01 / Ping' })
      );
      await save();

      const { request: create } = await waitForRequest('@createCurve');

      expect(create.body).toEqual({
        ...defaultPayload,
        service: { host_id: 11, service_id: 31 }
      });
    });

    it('draws the curve in a random colour without asking for one', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(screen.getByRole('button', { name: labelRandom }));

      expect(await screen.findByText(labelRandomColorHelper)).toBeVisible();
      expect(
        within(await getPanel()).queryByLabelText(labelLineColor, {
          selector: 'input'
        })
      ).not.toBeInTheDocument();

      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.body).toMatchObject({ color_mode: 'random' });
    });

    it('fills the area, previewing its colour and transparency', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      expect(screen.queryByTestId('curve-style-preview-area')).toBeNull();

      await userEvent.click(await getField(labelFillArea));

      // 80 % transparent by default.
      const area = await screen.findByTestId('curve-style-preview-area');

      expect(area).toHaveAttribute('fill-opacity', '0.2');
      // The line colour while the area has none of its own.
      expect(area).toHaveAttribute('fill', '#0000FF');

      await userEvent.type(await getField(labelAreaColor), '#FF0000');

      await waitFor(() => expect(area).toHaveAttribute('fill', '#FF0000'));

      await userEvent.click(await getField(labelInvertCurve));
      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.body).toEqual({
        ...defaultPayload,
        area_color: '#FF0000',
        is_filled: true,
        is_inverted: true
      });
    });

    it('stacks the curve at the order given', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(await getField(labelStackCurve));
      await userEvent.type(await getField(labelOrder), '3');
      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.body).toMatchObject({ is_stacked: true, order: 3 });
    });

    it('creates the default curve without any legend', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      const legend = await getField(labelLegendName);

      await userEvent.type(legend, 'CPU usage');
      await userEvent.click(await getField(labelDefaultCurve));

      await waitFor(() => expect(legend).toHaveValue(''));
      expect(legend).toBeDisabled();

      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.body).toMatchObject({ is_default: true, legend: null });
    });

    it('gives the legend back when the default switch is turned off again', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      const legend = await getField(labelLegendName);

      await userEvent.type(legend, 'CPU usage');
      await userEvent.click(await getField(labelDefaultCurve));
      await waitFor(() => expect(legend).toHaveValue(''));
      await userEvent.click(await getField(labelDefaultCurve));

      await waitFor(() => expect(legend).toHaveValue('CPU usage'));
      expect(legend).toBeEnabled();

      await save();

      const { request } = await waitForRequest('@createCurve');

      expect(request.body).toEqual({ ...defaultPayload, legend: 'CPU usage' });
    });

    it('saves despite an invalid value in a field the form hides', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(await getField(labelFillArea));
      const transparency = await getField(labelTransparency);

      await userEvent.clear(transparency);
      await userEvent.type(transparency, '0');
      await userEvent.tab();

      expect(await screen.findByText('Between 1 and 100')).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();

      await userEvent.click(await getField(labelFillArea));
      await save();

      const { request } = await waitForRequest('@createCurve');

      // Left out: the API would refuse it.
      expect(request.body).not.toHaveProperty('transparency');
      expect(request.body).toMatchObject({ is_filled: false });
    });

    it('keeps the form open on a metric name the API could not read', async () => {
      const refusal =
        '[metric_name] The graphs read this value as a regular expression: escape its special characters with "\\".';

      await initializeListing({ createFailsWith: 422, refusal });
      await openCreationForm();
      await fillIdentity();
      await save();

      await waitForRequest('@createCurve');

      expect(await screen.findByText(refusal)).toBeVisible();
      expect(await getField(labelMetricName)).toHaveValue('cpu*');
    });

    it('keeps the form open on what the API refused', async () => {
      await initializeListing({ createFailsWith: 409 });
      await openCreationForm();
      await fillIdentity();
      await save();

      await waitForRequest('@createCurve');

      expect(await screen.findByText(refusedMessage)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.header)).toHaveTextContent(
        labelAddCurve
      );
      expect(await getField(labelName)).toHaveValue('CPU');
    });
  });

  describe('Validation: ', () => {
    it('requires a name and a metric name', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getField(labelName);

      await userEvent.type(name, 'a');
      await userEvent.clear(name);
      await userEvent.click(await getField(labelMetricName));
      await userEvent.tab();

      expect(await screen.findAllByText(labelRequired)).toHaveLength(2);
      expect(await getSaveButton()).toBeDisabled();
    });

    it('refuses a name longer than the API stores', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.click(await getField(labelName));
      await userEvent.paste('a'.repeat(256));
      await userEvent.tab();

      expect(await screen.findByText('At most 255 characters')).toBeVisible();
    });

    it('refuses a colour that is not hexadecimal', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      const lineColor = await getField(labelLineColor);

      await userEvent.clear(lineColor);
      await userEvent.type(lineColor, '#12');
      await userEvent.tab();

      expect(await screen.findByText(labelInvalidColor)).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });

    it('requires a line colour drawn by hand', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.clear(await getField(labelLineColor));
      await userEvent.tab();

      expect(await screen.findByText(labelRequired)).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });

    it('keeps the transparency and the order in their ranges', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(await getField(labelFillArea));
      const transparency = await getField(labelTransparency);

      await userEvent.clear(transparency);
      await userEvent.type(transparency, '150');
      await userEvent.tab();

      expect(await screen.findByText('Between 1 and 100')).toBeVisible();

      // 0 would be read by the graphs as no transparency set.
      await userEvent.clear(transparency);
      await userEvent.type(transparency, '0');
      await userEvent.tab();

      expect(await screen.findByText('Between 1 and 100')).toBeVisible();

      await userEvent.click(await getField(labelStackCurve));
      await userEvent.type(await getField(labelOrder), '0');
      await userEvent.tab();

      expect(await screen.findAllByText('Between 1 and 100')).toHaveLength(2);
      expect(await getSaveButton()).toBeDisabled();
    });

    it('refuses the angle brackets the API refuses', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'CPU <b>');
      await userEvent.type(await getField(labelMetricName), 'cpu>');
      await userEvent.tab();

      expect(await screen.findAllByText(labelForbiddenCharacters)).toHaveLength(
        2
      );
      expect(await getSaveButton()).toBeDisabled();
    });

    it('refuses a metric name the graphs cannot read', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getField(labelName), 'Disk');
      await userEvent.click(await getField(labelMetricName));
      await userEvent.paste('disk[1');
      await userEvent.tab();

      expect(await screen.findByText(labelUnreadableMetricName)).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });

    it('bounds the comment in bytes, as the API stores it', async () => {
      await initializeListing();
      await openCreationForm();
      await fillIdentity();

      await userEvent.click(await getField(labelComment));
      await userEvent.paste('é'.repeat(32768));
      await userEvent.tab();

      expect(await screen.findByText('At most 65535 bytes')).toBeVisible();
      expect(await getSaveButton()).toBeDisabled();
    });
  });

  describe('Edition: ', () => {
    it('opens a curve on what the API holds and saves a partial update', async () => {
      await initializeListing();
      await openRow('Traffic in', 2);

      expect(
        await screen.findByTestId(panelDataTestIds.header)
      ).toHaveTextContent('Traffic in');

      await waitFor(async () =>
        expect(await getField(labelName)).toHaveValue('Traffic in')
      );
      expect(await getField(labelMetricName)).toHaveValue('traffic_in*');
      expect(await getField(labelService)).toHaveValue(
        'router-01 / Interfaces'
      );
      expect(await getField(labelAreaColor)).toHaveValue('#A5D6A7');
      expect(await getField(labelTransparency)).toHaveValue(60);
      expect(await getField(labelOrder)).toHaveValue(2);

      const legend = await getField(labelLegendName);

      await userEvent.clear(legend);
      await userEvent.type(legend, 'Inbound traffic');
      await save();

      const { request } = await waitForRequest('@patchCurve2');

      expect(request.url.pathname).not.toContain('/api/latest');
      expect(request.body).toEqual({
        area_color: '#A5D6A7',
        color_mode: 'manual',
        comment: 'Inbound traffic of the WAN link',
        is_filled: true,
        is_inverted: false,
        is_stacked: true,
        legend: 'Inbound traffic',
        legend_values: { average: true, maximum: true, minimum: true },
        line_color: '#4CAF50',
        metric_name: 'traffic_in*',
        name: 'Traffic in',
        order: 2,
        round_min_max: true,
        service: { host_id: 10, service_id: 20 },
        transparency: 60
      });
      expect(await screen.findByText('Curve updated')).toBeVisible();
    });

    it('makes a curve the default one, clearing its legend', async () => {
      await initializeListing();
      await openRow('Traffic in', 2);

      const legend = await getField(labelLegendName);

      await waitFor(() => expect(legend).toHaveValue('Inbound'));

      await userEvent.click(await getField(labelDefaultCurve));

      await waitFor(() => expect(legend).toHaveValue(''));
      await save();

      const { request } = await waitForRequest('@patchCurve2');

      expect(request.body).toMatchObject({ is_default: true, legend: null });
    });

    it('keeps the default curve the default until another one takes over', async () => {
      await initializeListing();
      await openRow('Fallback', 1);

      const isDefault = await getField(labelDefaultCurve);

      await waitFor(() => expect(isDefault).toBeChecked());
      expect(isDefault).toBeDisabled();
      expect(screen.getByText(labelDefaultCurveLocked)).toBeVisible();
      expect(await getField(labelLegendName)).toBeDisabled();

      // Deleting it is refused, duplicating it is not.
      expect(screen.queryByTestId(panelDataTestIds.delete)).toBeNull();
      expect(screen.getByTestId(panelDataTestIds.duplicate)).toBeVisible();
    });

    it('saves the default curve without a legend, leaving its flag as stored', async () => {
      await initializeListing();
      await openRow('Fallback', 1);

      await waitFor(async () =>
        expect(await getField(labelName)).toHaveValue('Fallback')
      );
      await userEvent.click(await getField(labelFillArea));

      const transparency = await getField(labelTransparency);

      expect(transparency).toHaveValue(80);
      await userEvent.clear(transparency);
      await userEvent.type(transparency, '50');
      await save();

      const { request } = await waitForRequest('@patchCurve1');

      expect(request.body).toMatchObject({
        is_filled: true,
        legend: null,
        transparency: 50
      });
      // Left out: another curve may have become the default since.
      expect(request.body).not.toHaveProperty('is_default');
      expect(await screen.findByText('Curve updated')).toBeVisible();
    });

    it('keeps the form open on an edit the API refused', async () => {
      await initializeListing({ patchFailsWith: 409 });
      await openRow('Traffic in', 2);

      const name = await getField(labelName);

      await waitFor(() => expect(name).toHaveValue('Traffic in'));
      await userEvent.type(name, ' 2');
      await save();

      await waitForRequest('@patchCurve2');

      expect(await screen.findByText(refusedMessage)).toBeVisible();
      expect(screen.queryByText('Curve updated')).not.toBeInTheDocument();
      expect(await getField(labelName)).toHaveValue('Traffic in 2');
    });
  });
};
