export const labelAiProviders = 'AI Providers';
export const labelAiProvidersDescription =
  'Connect the AI features to the LLM provider of your choice.';
export const labelAddAiProvider = 'Add provider configuration';
export const labelWelcomePageTitle = 'Welcome to AI provider configurations';
export const labelWelcomePageDescription =
  'Configure the AI providers used by AI features. Requests made by AI features send monitoring data to the configured provider: host and service names, statuses, check outputs, performance data, the plugin and options of the check command (other values removed), and timeline events with their comments.';

export const labelName = 'Name';
export const labelType = 'Type';
export const labelTypePlaceholder = 'Select a provider type';
export const labelEndpointUrl = 'Endpoint URL';
export const labelApiToken = 'API token';
export const labelApiTokenOptionalHint =
  'Optional: leave empty if the server needs none.';
export const labelApiTokenWillBeRemoved =
  'The stored token will be removed when you save: type it again if the server needs one.';
export const labelDefaultModel = 'Default model';
export const labelDefaultModelPlaceholder =
  'e.g. claude-sonnet-5-5, mistral-large-latest, gpt-6.2-sol';
export const labelFastModel = 'Fast model';
export const labelFastModelPlaceholder =
  'e.g. claude-haiku-5-5, mistral-small-latest, gpt-6-luna — defaults to the default model';
export const labelDescription = 'Description';
export const labelEnabled = 'Enabled';

export const labelAnthropic = 'Anthropic';
export const labelMistral = 'Mistral';
export const labelOpenAi = 'OpenAI';
export const labelGoogle = 'Google Gemini';
export const labelBedrock = 'Amazon Bedrock';
export const labelOpenAiCompatible = 'OpenAI-compatible';

export const labelAwsRegion = 'AWS region';
export const labelAwsRegionPlaceholder = 'e.g. eu-west-1, eu-west-3, us-east-1';

export const labelGeneralInformation = 'General information';
export const labelConnection = 'Connection';
export const labelModels = 'Models';

export const labelRequired = 'Required';
export const labelInvalidUrl = 'The endpoint must be a valid URL';
export const labelApiTokenRequiredForNewEndpoint =
  'Enter the API token again to use it with this endpoint';
export const labelNameAlreadyExists =
  'An AI provider with this name already exists';

export const labelTestConnection = 'Test connection';
export const labelTestingConnection = 'Testing connection…';
export const labelConnectionSucceeded = 'Connection successful';
export const labelConnectionSucceededWithModel =
  'Connection successful ({{model}})';
export const labelConnectionFailed = 'Connection failed';

export const labelFetchModels = 'Fetch models';
export const labelFetchingModels = 'Fetching models…';
export const labelModelsFetched = 'Models fetched from the provider';
export const labelNoModelsFound = 'The provider returned no models';
export const labelFetchModelsFailed = 'Could not fetch the models';
export const labelFetchModelsHint =
  'Lists the models the provider exposes, using the token entered above. Doubles as a connection test.';
export const labelUnreadableAnswer = "The server's answer could not be read";
