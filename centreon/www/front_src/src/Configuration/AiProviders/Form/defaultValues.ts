interface Options {
  // The first provider is enabled when created: AI features need one enabled
  // provider. A later one starts disabled, since enabling it disables the
  // current one.
  isActivated: boolean;
}

export const getDefaultValues = ({ isActivated }: Options) => ({
  apiToken: '',
  defaultModel: '',
  description: null,
  endpointUrl: '',
  fastModel: null,
  isActivated,
  name: '',
  removeApiToken: false,
  type: null
});
