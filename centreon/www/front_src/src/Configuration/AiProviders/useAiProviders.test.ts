import { adaptFormToApiPayload } from './useAiProviders';

// What the form holds for a new Anthropic provider with nothing optional set.
const formValues = {
  apiToken: '',
  defaultModel: 'claude-sonnet-5-5',
  description: null,
  endpointUrl: '',
  fastModel: null,
  isActivated: false,
  name: 'Anthropic',
  type: 'anthropic'
};

describe('AI provider payload', () => {
  it('sends every field of a provider with nothing optional set', () => {
    expect(adaptFormToApiPayload(formValues)).toEqual({
      default_model: 'claude-sonnet-5-5',
      description: null,
      fast_model: null,
      is_activated: false,
      name: 'Anthropic',
      type: 'anthropic'
    });
  });

  it('sends the name trimmed', () => {
    expect(
      adaptFormToApiPayload({ ...formValues, name: '  My provider \t' }).name
    ).toBe('My provider');
  });

  it('leaves out an empty token, so the stored one is kept', () => {
    expect(adaptFormToApiPayload(formValues)).not.toHaveProperty('api_token');
    expect(
      adaptFormToApiPayload({ ...formValues, apiToken: undefined })
    ).not.toHaveProperty('api_token');
  });

  it('sends a typed token', () => {
    expect(
      adaptFormToApiPayload({ ...formValues, apiToken: 'a-secret' }).api_token
    ).toBe('a-secret');
  });

  it('sends the endpoint only when one is set', () => {
    expect(adaptFormToApiPayload(formValues)).not.toHaveProperty(
      'endpoint_url'
    );
    expect(
      adaptFormToApiPayload({
        ...formValues,
        endpointUrl: 'https://llm-gateway.example.com',
        type: 'openai_compatible'
      }).endpoint_url
    ).toBe('https://llm-gateway.example.com');
  });

  it('sends the description, fast model and activation as filled', () => {
    const payload = adaptFormToApiPayload({
      ...formValues,
      description: 'Main provider',
      fastModel: 'claude-haiku-5-5',
      isActivated: true
    });

    expect(payload).toMatchObject({
      description: 'Main provider',
      fast_model: 'claude-haiku-5-5',
      is_activated: true
    });
  });
});
