export enum AiProviderType {
  // the declaration order drives the display order: the curated providers
  // first, then Bedrock, with the catch-all OpenAI-compatible type last
  Anthropic = 'anthropic',
  Mistral = 'mistral',
  OpenAi = 'openai',
  Google = 'google',
  Bedrock = 'bedrock',
  OpenAiCompatible = 'openai_compatible'
}

export interface AiProviderListItem {
  id: number;
  name: string;
  type: AiProviderType;
  endpointUrl: string;
  defaultModel: string;
  fastModel?: string | null;
  description?: string | null;
  isActivated: boolean;
}

// A provider as the API returns it: the API token is write-only.
export interface AiProvider {
  name: string;
  type: AiProviderType;
  endpointUrl: string;
  defaultModel: string;
  fastModel?: string | null;
  description?: string | null;
  // false for an OpenAI-compatible server that needs none
  hasApiToken?: boolean;
  isActivated: boolean;
}

// What the form edits: a provider, plus the token to send (empty to keep the
// stored one).
export interface AiProviderFormValues extends AiProvider {
  apiToken?: string;
  // the stored token was cleared in the field (not sent)
  apiTokenErased?: boolean;
  // the stored token is removed (an OpenAI-compatible server that needs none)
  removeApiToken?: boolean;
}

export interface Payload {
  default_model: string;
  description: string | null;
  fast_model: string | null;
  is_activated: boolean;
  name: string;
  api_token?: string;
  endpoint_url?: string;
  type?: AiProviderType;
}

export interface Filters {
  name: string;
  type: Array<AiProviderType>;
}
