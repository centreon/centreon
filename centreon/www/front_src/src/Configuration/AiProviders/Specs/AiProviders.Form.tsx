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

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelAdd,
  labelClear,
  labelClose,
  labelRevertToPreviousPassword
} from '../../ConfigurationBase/translatedLabels';
import {
  aiProvidersEndpoint,
  discoverModelsEndpoint,
  getAiProviderEndpoint,
  modelPricesEndpoint,
  testConnectionEndpoint
} from '../api';
import {
  labelAnthropic,
  labelApiToken,
  labelApiTokenOptionalHint,
  labelApiTokenRequiredForNewEndpoint,
  labelApiTokenWillBeRemoved,
  labelAwsRegion,
  labelBedrock,
  labelConnectionSucceededWithModel,
  labelConnectionSucceededWithModelAndReasoning,
  labelConnectionSucceededWithReasoning,
  labelConnectionWarningEmptyAnswer,
  labelConnectionWarningNoReasoningSetting,
  labelConnectionWarningRefused,
  labelConnectionWarningUnknown,
  labelCurrency,
  labelCurrencyChangeResetsUsage,
  labelCurrencyRequired,
  labelDailyLimit,
  labelDefaultModel,
  labelDefaultModelInputPrice,
  labelDefaultModelOutputPrice,
  labelEnabled,
  labelEndpointUrl,
  labelFastModel,
  labelFetchModels,
  labelFetchPrices,
  labelGoogle,
  labelMistral,
  labelNameAlreadyExists,
  labelOpenAiCompatible,
  labelPricesFilled,
  labelPricingRequiredForLimit,
  labelReasoningModelDefault,
  labelTestConnection,
  labelUnreadableAnswer
} from '../translatedLabels';
import {
  expectNewKernelRequest,
  expectReasoning,
  findConnectionNote,
  getApiToken,
  getField,
  getName,
  getPanel,
  getSaveButton,
  initializeListing,
  openCreationForm,
  openProvider,
  queryAllFields,
  queryConnectionNote,
  queryReasoning,
  replaceValue,
  save,
  selectReasoning,
  selectType
} from './helpers';
import {
  connectionTestResponse,
  discoveredModelsResponse,
  getAiProviderResponse,
  getProvidersCountResponse,
  priceListUnavailableMessage
} from './utils';

interface Payload {
  [key: string]: unknown;
}

const expectValue = (label: string, value: string): Promise<void> =>
  waitFor(async () => expect(await getField(label)).toHaveValue(value));

const getEnabledSwitch = async (): Promise<HTMLElement> =>
  within(await getPanel()).findByRole('checkbox', { name: labelEnabled });

// a provider with prices, metered in USD
const pricedProvider = {
  ...getAiProviderResponse(),
  currency: 'USD',
  price_default_input: 3,
  price_default_output: 15
};

// Holds the price lookup answer until the test releases it.
const interceptSlowPrices = (): (() => void) => {
  let release = (): void => undefined;
  const released = new Promise<void>((resolve) => {
    release = resolve;
  });

  interceptRequest(
    Method.POST,
    `**${modelPricesEndpoint}`,
    async () => {
      await released;

      return HttpResponse.json({
        default_model_input: 3,
        default_model_output: 15
      });
    },
    'slowPrices'
  );

  return release;
};

const isFollowing = (first: Element, second: Element): boolean =>
  (first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING) !==
  0;

export default (): void => {
  describe('Form panel', () => {
    it('hides the endpoint URL for curated providers and sends the token when a provider is created', async () => {
      await openCreationForm();

      await userEvent.type(await getName(), 'Anthropic test');

      await selectType(labelAnthropic);

      // the endpoint of curated providers is enforced by the API
      expect(await queryAllFields(labelEndpointUrl)).toHaveLength(0);

      // the models are prefilled for curated providers
      await expectValue(labelDefaultModel, 'claude-sonnet-5-5');
      await expectValue(labelFastModel, 'claude-haiku-5-5');

      // both models reason as little as they allow by default
      await expectReasoning('default', 'minimal');
      await expectReasoning('fast', 'minimal');

      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.default_model_reasoning).toBe('minimal');
      expect(body.fast_model_reasoning).toBe('minimal');
      expect(body.name).toBe('Anthropic test');
      expect(body.type).toBe('anthropic');
      expect(body.api_token).toBe('a-very-secret-token');
      expect(body).not.toHaveProperty('endpoint_url');
      expect(body.default_model).toBe('claude-sonnet-5-5');
      expect(body.fast_model).toBe('claude-haiku-5-5');
      // the first provider is enabled by the API regardless of the form switch
      expect(body.is_activated).toBe(false);
    });

    it('sends the currency, prices and limit when they are filled', async () => {
      await openCreationForm();

      await selectType(labelAnthropic);
      await replaceValue(await getName(), 'Anthropic priced');
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await userEvent.type(await getField(labelDefaultModelInputPrice), '0.01');
      await userEvent.type(await getField(labelDefaultModelOutputPrice), '15');
      await userEvent.type(await getField(labelDailyLimit), '10');

      // Escape closes the currency dropdown so it does not cover the Save button
      await userEvent.type(await getField(labelCurrency), 'USD{Escape}');
      await expectValue(labelCurrency, 'USD');

      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.currency).toBe('USD');
      // decimal prices are kept
      expect(body.price_default_input).toBe(0.01);
      expect(body.price_default_output).toBe(15);
      expect(body.limit_daily).toBe(10);
      expect(body.limit_monthly).toBe(null);
    });

    it('enables the test-connection button only once a token can be tested', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      // on creation with no token typed yet, there is nothing to test
      expect(
        await screen.findByRole('button', { name: labelTestConnection })
      ).toBeDisabled();

      // a typed token makes the configuration testable
      await userEvent.type(await getApiToken(), 'a-very-secret-token');
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
    });

    it('offers the LiteLLM price prefill only for a USD or empty currency', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      // a model is prefilled and the currency is empty: prefill is available
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );

      // a non-USD currency would mix units: prefill is disabled
      await userEvent.type(await getField(labelCurrency), 'EUR');
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeDisabled()
      );

      await replaceValue(await getField(labelCurrency), 'USD');
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );
    });

    it('defaults the name to the provider type until the user chooses one', async () => {
      await openCreationForm();

      await selectType(labelMistral);

      await waitFor(async () => expect(await getName()).toHaveValue('Mistral'));
      await expectValue(labelDefaultModel, 'mistral-large-latest');

      // the name and models follow the type while still auto-filled
      await selectType(labelAnthropic);

      await waitFor(async () =>
        expect(await getName()).toHaveValue('Anthropic')
      );
      await expectValue(labelDefaultModel, 'claude-sonnet-5-5');

      // a name chosen by the user is left untouched
      await replaceValue(await getName(), 'My provider');

      await selectType(labelMistral);

      await waitFor(async () =>
        expect(await getName()).toHaveValue('My provider')
      );
    });

    it('warns and disables saving when the name is already used', async () => {
      await openCreationForm();

      await selectType(labelAnthropic);

      await replaceValue(await getName(), 'Anthropic production');

      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      // the name lookup is debounced
      expect(
        await screen.findByText(labelNameAlreadyExists, {}, { timeout: 3000 })
      ).toBeVisible();

      const lookups = getRequestCalls('@getAiProviders').filter(({ request }) =>
        decodeURIComponent(request.url.href).includes('name[lk]=')
      );

      expect(lookups.length).toBeGreaterThan(0);
      for (const { request } of lookups) {
        expectNewKernelRequest(request.url, aiProvidersEndpoint);
      }

      // the form publishes its validity to the panel header after rendering
      await waitFor(() => expect(getSaveButton()).toBeDisabled());
    });

    it('displays the endpoint URL above the token for OpenAI-compatible providers', async () => {
      await openCreationForm();

      await selectType(labelOpenAiCompatible);

      const endpointUrl = (await queryAllFields(labelEndpointUrl)).at(
        -1
      ) as HTMLElement;

      await userEvent.type(endpointUrl, 'https://llm-gateway.example.com');

      const [endpoint] = await queryAllFields(labelEndpointUrl);
      const [token] = await queryAllFields(labelApiToken);
      const [model] = await queryAllFields(labelDefaultModel);

      expect(isFollowing(endpoint, token)).toBe(true);
      expect(isFollowing(token, model)).toBe(true);
    });

    it('requires the token of a hosted provider, and makes it optional for an OpenAI-compatible server', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      expect(await getApiToken()).toBeRequired();
      expect(screen.queryByText(labelApiTokenOptionalHint)).toBeNull();
      expect(
        await screen.findByRole('button', { name: labelFetchModels })
      ).toBeDisabled();

      await selectType(labelOpenAiCompatible);

      expect(await screen.findByText(labelApiTokenOptionalHint)).toBeVisible();
      expect(await getApiToken()).not.toBeRequired();
      // the server may need no token: its models can be listed without one
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchModels })
        ).toBeEnabled()
      );
    });

    it('shows no stored token for a server saved without one', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'http://ollama.internal:11434',
          has_api_token: false,
          type: 'openai_compatible'
        }
      });

      const token = await getApiToken();

      await waitFor(() => expect(token).toHaveValue(''));
      expect(token).toBeEnabled();
      expect(
        within(await getPanel()).queryByRole('button', { name: labelClear })
      ).toBeNull();
      expect(screen.getByText(labelApiTokenOptionalHint)).toBeVisible();
    });

    it('saves an OpenAI-compatible server without a token', async () => {
      await openCreationForm();
      await selectType(labelOpenAiCompatible);

      await userEvent.type(
        (await queryAllFields(labelEndpointUrl)).at(-1) as HTMLElement,
        'http://ollama.internal:11434'
      );
      await replaceValue(await getField(labelDefaultModel), 'qwen3:0.6b');

      await waitFor(() => expect(getSaveButton()).toBeEnabled());
      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.type).toBe('openai_compatible');
      expect(body).not.toHaveProperty('api_token');
    });

    it('does not save a hosted provider without its token', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      await waitFor(() => expect(getSaveButton()).toBeDisabled());

      await userEvent.type(await getApiToken(), 'a-secret-token');

      await waitFor(() => expect(getSaveButton()).toBeEnabled());
    });

    it('sends a model discovery request gated on an available token', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      // no token yet: nothing to authenticate the discovery with
      expect(
        await screen.findByRole('button', { name: labelFetchModels })
      ).toBeDisabled();

      await userEvent.type(await getApiToken(), 'a-secret-token');
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchModels })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchModels })
      );

      // the typed token and type are sent to the discovery endpoint
      const { request } = await waitForRequest('@discoverModels');
      const body = request.body as Payload;

      expect(body.type).toBe('anthropic');
      expect(body.api_token).toBe('a-secret-token');
      expect(body).not.toHaveProperty('endpoint_url');
    });

    it('treats Google Gemini as a curated provider with a prefilled model', async () => {
      await openCreationForm();

      await selectType(labelGoogle);

      // Gemini is curated: its endpoint is enforced API-side, not exposed
      expect(await queryAllFields(labelEndpointUrl)).toHaveLength(0);
      expect(await queryAllFields(labelAwsRegion)).toHaveLength(0);

      await expectValue(labelDefaultModel, 'gemini-4-hydrogen');

      await userEvent.type(await getApiToken(), 'a-gemini-key');

      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.type).toBe('google');
      expect(body).not.toHaveProperty('endpoint_url');
      expect(body.default_model).toBe('gemini-4-hydrogen');
    });

    it('derives the Bedrock endpoint from the selected AWS region', async () => {
      await openCreationForm();

      await selectType(labelBedrock);

      // the raw endpoint URL field is replaced by an AWS region selector
      expect(await queryAllFields(labelEndpointUrl)).toHaveLength(0);

      // models are prefilled with bare Mantle ids (no region prefix)
      await expectValue(labelDefaultModel, 'qwen.qwen3-235b-a22b-2507');

      await userEvent.type(await getApiToken(), 'a-bedrock-key');
      // Escape closes the dropdown so it does not cover the Save button
      await userEvent.type(await getField(labelAwsRegion), 'us-east-1{Escape}');

      // the region only drives the endpoint host; the model id is left as is
      await expectValue(labelDefaultModel, 'qwen.qwen3-235b-a22b-2507');

      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.type).toBe('bedrock');
      // the endpoint is derived from the region, on the bedrock-mantle host
      expect(body.endpoint_url).toBe(
        'https://bedrock-mantle.us-east-1.api.aws'
      );
      expect(body.default_model).toBe('qwen.qwen3-235b-a22b-2507');
    });

    it('starts the add form enabled only while no provider exists, the count refreshed after a creation', async () => {
      await initializeListing({ providersTotal: 0 });

      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      const { request: countRequest } = await waitForRequest(
        '@getAiProvidersCount'
      );

      expectNewKernelRequest(countRequest.url, aiProvidersEndpoint);

      // the very first provider is enabled
      await waitFor(async () => expect(await getEnabledSwitch()).toBeChecked());

      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      // the API now counts the created provider
      interceptAPIRequest({
        alias: 'getAiProvidersCountAfterCreation',
        method: Method.GET,
        path: `**${aiProvidersEndpoint}?**`,
        query: { name: 'limit', value: '1' },
        response: getProvidersCountResponse(1)
      });

      await save();
      await waitForRequest('@createAiProvider');
      await waitForRequest('@getAiProvidersCountAfterCreation');

      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );

      // enabling a second provider would disable the first one
      await waitFor(async () =>
        expect(await getEnabledSwitch()).not.toBeChecked()
      );
    });

    it('requires a currency once a price is set', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      await userEvent.type(await getField(labelDefaultModelInputPrice), '3');
      await userEvent.click(await getField(labelCurrency));
      await userEvent.tab();

      expect(await screen.findByText(labelCurrencyRequired)).toBeVisible();
    });

    it('requires the default model prices to set a spend limit', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      await userEvent.type(await getField(labelDailyLimit), '10');
      await userEvent.tab();

      expect(
        await screen.findByText(labelPricingRequiredForLimit)
      ).toBeVisible();

      await userEvent.type(await getField(labelDefaultModelInputPrice), '3');
      await userEvent.type(await getField(labelDefaultModelOutputPrice), '15');

      await waitFor(() =>
        expect(screen.queryByText(labelPricingRequiredForLimit)).toBeNull()
      );
    });

    it('warns about the usage totals only when the currency of an existing provider changes', async () => {
      await openProvider({ aiProvider: pricedProvider });

      await expectValue(labelCurrency, 'USD');
      expect(screen.queryByText(labelCurrencyChangeResetsUsage)).toBeNull();

      await replaceValue(await getField(labelCurrency), 'EUR');

      expect(
        await screen.findByText(labelCurrencyChangeResetsUsage)
      ).toBeVisible();

      await replaceValue(await getField(labelCurrency), 'USD');

      await waitFor(() =>
        expect(screen.queryByText(labelCurrencyChangeResetsUsage)).toBeNull()
      );
    });

    it('does not warn about the usage totals when a currency is set on a new provider', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      await userEvent.type(await getField(labelCurrency), 'EUR');
      await expectValue(labelCurrency, 'EUR');

      expect(screen.queryByText(labelCurrencyChangeResetsUsage)).toBeNull();
    });

    it('hides the connection test result once the tested inputs change', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnection');

      const success = labelConnectionSucceededWithModel.replace(
        '{{model}}',
        'claude-sonnet-5-5'
      );

      expect(await screen.findByText(success)).toBeVisible();

      await replaceValue(await getField(labelDefaultModel), 'other');

      await waitFor(() => expect(screen.queryByText(success)).toBeNull());
    });

    it('sends the reasoning settings chosen for a new provider', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await selectReasoning('default', labelReasoningModelDefault);
      await selectReasoning('fast', labelReasoningModelDefault);

      await expectReasoning('default', 'default');
      await expectReasoning('fast', 'default');

      await save();

      const { request } = await waitForRequest('@createAiProvider');
      const body = request.body as Payload;

      expect(body.default_model_reasoning).toBe('default');
      expect(body.fast_model_reasoning).toBe('default');
    });

    it('shows the stored reasoning settings and sends the changed one when a provider is updated', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          default_model_reasoning: 'default',
          fast_model: 'claude-haiku-4-5',
          fast_model_reasoning: 'minimal'
        }
      });

      await expectReasoning('default', 'default');
      await expectReasoning('fast', 'minimal');

      await selectReasoning('fast', labelReasoningModelDefault);
      await expectReasoning('fast', 'default');

      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body.default_model_reasoning).toBe('default');
      expect(body.fast_model_reasoning).toBe('default');
    });

    it('offers the fast model reasoning setting only when a fast model is set', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      // the fast model is prefilled for curated providers
      await expectValue(labelFastModel, 'claude-haiku-5-5');
      expect(await queryReasoning('default')).toBeInTheDocument();
      expect(await queryReasoning('fast')).toBeInTheDocument();

      // without a fast model, the default model's setting applies
      await userEvent.clear(await getField(labelFastModel));

      await waitFor(async () =>
        expect(await queryReasoning('fast')).not.toBeInTheDocument()
      );
      expect(await queryReasoning('default')).toBeInTheDocument();

      await userEvent.type(await getField(labelFastModel), 'other');

      await waitFor(async () =>
        expect(await queryReasoning('fast')).toBeInTheDocument()
      );
      expect(await queryReasoning('default')).toBeInTheDocument();
    });

    it('sends the reasoning setting with the connection test and shows the reasoning applied', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptAPIRequest({
        alias: 'testConnectionWithReasoning',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: {
          ...connectionTestResponse,
          reasoning: 'reasoning_effort: low'
        }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );

      const { request } = await waitForRequest('@testConnectionWithReasoning');

      expect((request.body as Payload).default_model_reasoning).toBe('minimal');

      const success = labelConnectionSucceededWithModelAndReasoning
        .replace('{{model}}', 'claude-sonnet-5-5')
        .replace('{{reasoning}}', 'reasoning_effort: low');

      expect(await screen.findByText(success)).toBeVisible();

      // the result only holds for the reasoning setting it was obtained with
      await selectReasoning('default', labelReasoningModelDefault);

      await waitFor(() => expect(screen.queryByText(success)).toBeNull());

      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );

      const { request: secondRequest } = await waitForRequest(
        '@testConnectionWithReasoning'
      );

      expect((secondRequest.body as Payload).default_model_reasoning).toBe(
        'default'
      );
    });

    it('notes, under a successful connection test, that the model accepted no setting to reason less', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptAPIRequest({
        alias: 'testConnectionWithWarning',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: {
          ...connectionTestResponse,
          warning: 'no_reasoning_setting'
        }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnectionWithWarning');

      expect(
        await screen.findByText(
          labelConnectionSucceededWithModel.replace(
            '{{model}}',
            'claude-sonnet-5-5'
          )
        )
      ).toBeVisible();
      expect(
        screen.getByText(labelConnectionWarningNoReasoningSetting)
      ).toBeVisible();
      // a note, not a warning: most often a model that does not reason
      const note = await findConnectionNote();

      expect(within(note).getByTestId('InfoOutlinedIcon')).toBeInTheDocument();
      expect(within(note).queryByTestId('WarningIcon')).toBeNull();
    });

    it('shows the refusal reason with a single period, whether or not it ends with one', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      for (const [reason, shown] of [
        ['Request blocked', 'Request blocked'],
        ['Blocked by policy v1.2.', 'Blocked by policy v1.2']
      ]) {
        interceptAPIRequest({
          alias: 'testConnectionRefusedReason',
          method: Method.POST,
          path: `**${testConnectionEndpoint}`,
          response: {
            ...connectionTestResponse,
            message: reason,
            warning: 'refused'
          }
        });

        await waitFor(() =>
          expect(
            screen.getByRole('button', { name: labelTestConnection })
          ).toBeEnabled()
        );
        await userEvent.click(
          screen.getByRole('button', { name: labelTestConnection })
        );
        await waitForRequest('@testConnectionRefusedReason');

        await waitFor(async () =>
          expect(await findConnectionNote()).toHaveTextContent(
            labelConnectionWarningRefused.replace('{{reason}}', shown)
          )
        );
      }
    });

    it('warns, under a successful connection test, about an answer the AI features would reject', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptAPIRequest({
        alias: 'testConnectionRefused',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: {
          ...connectionTestResponse,
          message: 'the answer was blocked by a content filter.',
          warning: 'refused'
        }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnectionRefused');

      const warning = await findConnectionNote();

      expect(warning).toHaveTextContent(
        labelConnectionWarningRefused.replace(
          '{{reason}}',
          'the answer was blocked by a content filter'
        )
      );
      expect(within(warning).getByTestId('WarningIcon')).toBeInTheDocument();

      interceptAPIRequest({
        alias: 'testConnectionEmptyAnswer',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: { ...connectionTestResponse, warning: 'empty_answer' }
      });
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnectionEmptyAnswer');

      expect(
        await screen.findByText(labelConnectionWarningEmptyAnswer)
      ).toBeVisible();
      expect(
        within(await findConnectionNote()).getByTestId('WarningIcon')
      ).toBeInTheDocument();
    });

    it('notes a warning code it does not know, the connection still showing as successful', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptAPIRequest({
        alias: 'testConnectionWithUnknownWarning',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: { ...connectionTestResponse, warning: 'something_new' }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnectionWithUnknownWarning');

      expect(
        await screen.findByText(
          labelConnectionSucceededWithModel.replace(
            '{{model}}',
            'claude-sonnet-5-5'
          )
        )
      ).toBeVisible();
      expect(screen.getByText(labelConnectionWarningUnknown)).toBeVisible();
    });

    it('shows no warning under a plain successful connection test', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );

      expect(
        await screen.findByText(
          labelConnectionSucceededWithModel.replace(
            '{{model}}',
            'claude-sonnet-5-5'
          )
        )
      ).toBeVisible();
      expect(await queryConnectionNote()).not.toBeInTheDocument();
    });

    it('shows the reasoning applied when the provider does not name the model that answered', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptAPIRequest({
        alias: 'testConnectionWithoutModel',
        method: Method.POST,
        path: `**${testConnectionEndpoint}`,
        response: {
          ...connectionTestResponse,
          model: null,
          reasoning: 'thinking: disabled'
        }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@testConnectionWithoutModel');

      expect(
        await screen.findByText(
          labelConnectionSucceededWithReasoning.replace(
            '{{reasoning}}',
            'thinking: disabled'
          )
        )
      ).toBeVisible();
    });

    it('shows why the prices could not be fetched', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchPrices })
      );
      await waitForRequest('@fetchPrices');

      expect(
        await screen.findByText(priceListUnavailableMessage)
      ).toBeVisible();
    });

    it('forgets the discovered models once the form is closed', async () => {
      await openProvider();

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchModels })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchModels })
      );
      await waitForRequest('@discoverModels');

      await userEvent.click(await getField(labelDefaultModel));
      expect(
        await screen.findByRole('option', { name: 'claude-opus-5-5' })
      ).toBeVisible();
      await userEvent.keyboard('{Escape}');

      await userEvent.click(screen.getByLabelText(labelClose));
      await waitFor(() => expect(getSaveButton()).toBeNull());

      await userEvent.click(await screen.findByText('Anthropic production'));
      await waitForRequest('@getAiProvider');

      await userEvent.click(await getField(labelDefaultModel));

      expect(screen.queryByRole('option')).toBeNull();
    });

    it('does not offer the models discovered for a provider closed while they were fetched', async () => {
      await openProvider();

      let release = (): void => undefined;
      const released = new Promise<void>((resolve) => {
        release = resolve;
      });

      interceptRequest(
        Method.POST,
        `**${discoverModelsEndpoint}`,
        async () => {
          await released;

          return HttpResponse.json(discoveredModelsResponse);
        },
        'slowDiscoverModels'
      );
      // same type as the first provider, so the models are not filtered out
      // by type
      interceptAPIRequest({
        alias: 'getOtherAiProvider',
        method: Method.GET,
        path: `**${getAiProviderEndpoint({ id: 2 })}`,
        response: {
          ...getAiProviderResponse(),
          '@id': '/centreon/api/administration/ai-providers/2',
          id: 2,
          name: 'Mistral fallback'
        }
      });

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchModels })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchModels })
      );
      await waitFor(() =>
        expect(getRequestCalls('@slowDiscoverModels')).toHaveLength(1)
      );

      await userEvent.click(screen.getByLabelText(labelClose));
      await waitFor(() => expect(getSaveButton()).toBeNull());

      await userEvent.click(await screen.findByText('Mistral fallback'));
      await waitForRequest('@getOtherAiProvider');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('Mistral fallback')
      );

      release();
      await waitForRequest('@slowDiscoverModels');
      await new Promise((resolve) => {
        setTimeout(resolve, 100);
      });

      await userEvent.click(await getField(labelDefaultModel));

      expect(screen.queryByRole('option')).toBeNull();
    });

    it('keeps the token untouched when a provider is edited without typing a new token', async () => {
      await openProvider();

      await waitFor(async () =>
        expect(await getName()).toHaveValue('Anthropic production')
      );

      // the stored token is masked and locked, signalling it is configured
      // without exposing it
      const token = await getApiToken();

      expect(token).toHaveValue('********');
      expect(token).toBeDisabled();

      await replaceValue(await getName(), 'Anthropic renamed');

      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body.name).toBe('Anthropic renamed');
      expect(body).not.toHaveProperty('api_token');
    });

    it('asks for the token again when the endpoint of a provider that needs one is changed', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://bedrock-mantle.us-east-1.api.aws',
          type: 'bedrock'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );

      await replaceValue(await getField(labelAwsRegion), 'eu-west-1{Escape}');

      // the stored token is never sent to another endpoint: it must be typed
      await waitFor(async () => expect(await getApiToken()).toHaveValue(''));
      expect(await getApiToken()).toBeEnabled();
      expect(
        await screen.findByText(labelApiTokenRequiredForNewEndpoint)
      ).toBeVisible();
      expect(
        screen.getByRole('button', { name: labelTestConnection })
      ).toBeDisabled();
      expect(
        screen.getByRole('button', { name: labelFetchModels })
      ).toBeDisabled();
      expect(getSaveButton()).toBeDisabled();

      await userEvent.type(await getApiToken(), 'a-new-token');
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );

      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body.endpoint_url).toBe(
        'https://bedrock-mantle.eu-west-1.api.aws'
      );
      expect(body.api_token).toBe('a-new-token');
    });

    it('removes the stored token of an OpenAI-compatible server moved to another endpoint, and says so', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await replaceValue(
        (await queryAllFields(labelEndpointUrl)).at(-1) as HTMLElement,
        'https://other-gateway.example.com'
      );

      // never sent to the new endpoint, which may need no token: left empty,
      // it is removed, and the form says so
      await waitFor(async () => expect(await getApiToken()).toHaveValue(''));
      expect(
        screen.queryByText(labelApiTokenRequiredForNewEndpoint)
      ).toBeNull();
      expect(await screen.findByText(labelApiTokenWillBeRemoved)).toBeVisible();
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );

      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body.endpoint_url).toBe('https://other-gateway.example.com');
      expect(body).not.toHaveProperty('api_token');
      expect(body.remove_api_token).toBe(true);
    });

    it('removes the stored token of an OpenAI-compatible server only when it is cleared and left empty', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );
      expect(screen.queryByText(labelApiTokenWillBeRemoved)).toBeNull();

      await userEvent.click(screen.getByRole('button', { name: labelClear }));

      expect(await screen.findByText(labelApiTokenWillBeRemoved)).toBeVisible();

      await save();

      const { request } = await waitForRequest('@updateAiProvider');

      expect((request.body as Payload).remove_api_token).toBe(true);
    });

    it('keeps the stored token of an OpenAI-compatible server edited without touching it', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await replaceValue(await getName(), 'Gateway, renamed');
      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body).not.toHaveProperty('api_token');
      expect(body).not.toHaveProperty('remove_api_token');
    });

    it('keeps the stored token when its removal is withdrawn', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await userEvent.click(screen.getByRole('button', { name: labelClear }));
      expect(await screen.findByText(labelApiTokenWillBeRemoved)).toBeVisible();

      await userEvent.click(
        screen.getByRole('button', { name: labelRevertToPreviousPassword })
      );
      await waitFor(() =>
        expect(screen.queryByText(labelApiTokenWillBeRemoved)).toBeNull()
      );

      // the endpoint changed and changed back: the stored token applies again
      const endpoint = (await queryAllFields(labelEndpointUrl)).at(
        -1
      ) as HTMLElement;

      await replaceValue(endpoint, 'https://other-gateway.example.com');
      expect(await screen.findByText(labelApiTokenWillBeRemoved)).toBeVisible();
      await replaceValue(endpoint, 'https://llm-gateway.example.com');
      await waitFor(() =>
        expect(screen.queryByText(labelApiTokenWillBeRemoved)).toBeNull()
      );

      await replaceValue(await getName(), 'Gateway, renamed');
      await save();

      const { request } = await waitForRequest('@updateAiProvider');

      expect(request.body as Payload).not.toHaveProperty('remove_api_token');
    });

    it('restores the stored token when the form is reset', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await userEvent.click(screen.getByRole('button', { name: labelClear }));
      expect(await screen.findByText(labelApiTokenWillBeRemoved)).toBeVisible();

      await userEvent.click(screen.getByTestId(panelDataTestIds.reset));
      await userEvent.click(await screen.findByTestId('confirm'));

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );
      expect(screen.queryByText(labelApiTokenWillBeRemoved)).toBeNull();
    });

    it('tests a server without its stored token once the token is to be removed', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await userEvent.click(screen.getByRole('button', { name: labelClear }));
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );

      const { request } = await waitForRequest('@testConnection');
      const body = request.body as Payload;

      // without the provider, the stored token can not be used
      expect(body).not.toHaveProperty('provider_id');
      expect(body).not.toHaveProperty('api_token');
    });

    it('fetches the models without the stored token once the token is to be removed', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await userEvent.click(screen.getByRole('button', { name: labelClear }));
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchModels })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchModels })
      );

      const { request } = await waitForRequest('@discoverModels');
      const body = request.body as Payload;

      // without the provider, the stored token can not be used
      expect(body).not.toHaveProperty('provider_id');
      expect(body).not.toHaveProperty('api_token');
    });

    it('is not dirty once the clearing of the token is reverted', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          type: 'openai_compatible'
        }
      });

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );

      await userEvent.click(screen.getByRole('button', { name: labelClear }));
      await waitFor(() => expect(getSaveButton()).toBeEnabled());

      await userEvent.click(
        screen.getByRole('button', { name: labelRevertToPreviousPassword })
      );
      await waitFor(() =>
        expect(screen.queryByText(labelApiTokenWillBeRemoved)).toBeNull()
      );
      await waitFor(() => expect(getSaveButton()).toBeDisabled());
    });

    it('saves the new endpoint of a server without a token, and neither token nor removal', async () => {
      await openProvider({
        aiProvider: {
          ...getAiProviderResponse(),
          endpoint_url: 'https://llm-gateway.example.com',
          has_api_token: false,
          type: 'openai_compatible'
        }
      });

      await waitFor(async () => expect(await getApiToken()).toHaveValue(''));

      await replaceValue(
        (await queryAllFields(labelEndpointUrl)).at(-1) as HTMLElement,
        'https://other-gateway.example.com'
      );
      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body.endpoint_url).toBe('https://other-gateway.example.com');
      expect(body).not.toHaveProperty('api_token');
      expect(body).not.toHaveProperty('remove_api_token');
    });

    it('requires the token of a hosted provider saved without one', async () => {
      await openProvider({
        aiProvider: { ...getAiProviderResponse(), has_api_token: false }
      });

      const token = await getApiToken();

      await waitFor(() => expect(token).toHaveValue(''));
      await replaceValue(await getName(), 'Anthropic, renamed');
      await waitFor(() => expect(getSaveButton()).toBeDisabled());

      await userEvent.type(token, 'a-new-token');
      await waitFor(() => expect(getSaveButton()).toBeEnabled());
    });

    it('keeps the stored token of an edited provider', async () => {
      await openProvider();

      await waitFor(async () =>
        expect(await getApiToken()).toHaveValue('********')
      );
      await replaceValue(await getName(), 'Anthropic, renamed');
      await save();

      const { request } = await waitForRequest('@updateAiProvider');
      const body = request.body as Payload;

      expect(body).not.toHaveProperty('api_token');
      expect(body).not.toHaveProperty('remove_api_token');
    });

    it('prefills the prices found for the models', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      const release = interceptSlowPrices();

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchPrices })
      );
      release();
      await waitForRequest('@slowPrices');

      expect(await screen.findByText(labelPricesFilled)).toBeVisible();
      // number inputs hold numbers
      await waitFor(async () =>
        expect(await getField(labelDefaultModelInputPrice)).toHaveValue(3)
      );
      expect(await getField(labelDefaultModelOutputPrice)).toHaveValue(15);
      await expectValue(labelCurrency, 'USD');
    });

    it('does not apply the prices found for a model changed meanwhile', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);

      const release = interceptSlowPrices();

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchPrices })
      );
      await waitFor(() =>
        expect(getRequestCalls('@slowPrices')).toHaveLength(1)
      );

      await replaceValue(await getField(labelDefaultModel), 'other');

      release();
      await waitForRequest('@slowPrices');
      await new Promise((resolve) => {
        setTimeout(resolve, 100);
      });

      expect(screen.queryByText(labelPricesFilled)).toBeNull();
      expect(await getField(labelDefaultModelInputPrice)).toHaveValue(null);
      expect(await getField(labelCurrency)).toHaveValue('');
    });

    it('sets the currency to USD when it was cleared while the prices were fetched', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getField(labelCurrency), 'USD{Escape}');
      await expectValue(labelCurrency, 'USD');

      const release = interceptSlowPrices();

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelFetchPrices })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelFetchPrices })
      );
      await waitFor(() =>
        expect(getRequestCalls('@slowPrices')).toHaveLength(1)
      );

      await userEvent.clear(await getField(labelCurrency));
      await expectValue(labelCurrency, '');

      release();
      await waitForRequest('@slowPrices');

      expect(await screen.findByText(labelPricesFilled)).toBeVisible();
      await expectValue(labelCurrency, 'USD');
    });

    it('shows an error next to the button when the connection test answer cannot be read', async () => {
      await openCreationForm();
      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      interceptRequest(
        Method.POST,
        `**${testConnectionEndpoint}`,
        () =>
          new HttpResponse('<html>Bad gateway</html>', {
            headers: { 'Content-Type': 'application/json' },
            status: 200
          }),
        'unreadableTestConnection'
      );

      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toBeEnabled()
      );
      await userEvent.click(
        screen.getByRole('button', { name: labelTestConnection })
      );
      await waitForRequest('@unreadableTestConnection');

      expect(await screen.findByText(labelUnreadableAnswer)).toBeVisible();
      await waitFor(() =>
        expect(
          screen.getByRole('button', { name: labelTestConnection })
        ).toHaveTextContent(labelTestConnection)
      );
    });

    it('clears the endpoint when the provider type changes', async () => {
      await openCreationForm();
      await selectType(labelOpenAiCompatible);

      await userEvent.type(
        (await queryAllFields(labelEndpointUrl)).at(-1) as HTMLElement,
        'https://llm-gateway.example.com'
      );

      // an OpenAI-compatible URL is not a Bedrock endpoint
      await selectType(labelBedrock);
      await expectValue(labelAwsRegion, '');

      await selectType(labelAnthropic);
      await userEvent.type(await getApiToken(), 'a-very-secret-token');

      await save();

      const { request } = await waitForRequest('@createAiProvider');

      expect(request.body as Payload).not.toHaveProperty('endpoint_url');
    });
  });
};
