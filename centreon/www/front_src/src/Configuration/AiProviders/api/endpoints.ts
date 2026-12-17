export const aiProvidersEndpoint = '/administration/ai-providers';

export const testConnectionEndpoint = `${aiProvidersEndpoint}/test-connection`;

export const modelPricesEndpoint = `${aiProvidersEndpoint}/model-prices`;

export const discoverModelsEndpoint = `${aiProvidersEndpoint}/discover-models`;

export const getAiProviderEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${aiProvidersEndpoint}/${id}`;

// the count only needs the meta of a one-item page
export const getAiProvidersCountEndpoint = (): string =>
  `${aiProvidersEndpoint}?page=1&limit=1`;

// the providers whose name contains the given one; an empty name sends no
// name filter (the list is then unfiltered, not empty)
export const getAiProvidersNamedLikeEndpoint = ({
  name
}: {
  name: string;
}): string =>
  name
    ? `${aiProvidersEndpoint}?name[lk]=${encodeURIComponent(name)}`
    : aiProvidersEndpoint;
