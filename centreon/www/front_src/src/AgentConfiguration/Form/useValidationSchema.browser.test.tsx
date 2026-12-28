import { renderHook } from '@testing-library/react';

import { AgentType } from '../models';
import {
  labelAtLeastOneConnexionMode,
  labelInvalidExtension,
  labelPortMustStartFrom1,
  labelRelativePathAreNotAllowed,
  labelRequired
} from '../translatedLabels';
import { useValidationSchema } from './useValidationSchema';

describe('useValidationSchema', () => {
  let schema: ReturnType<typeof useValidationSchema>;

  beforeEach(() => {
    expect.hasAssertions();

    schema = renderHook(() => useValidationSchema()).result.current;
  });

  it('validate certificate files with .crt extension', async () => {
    const validData = {
      configuration: {
        confServerPort: 8080,
        otelPublicCertificate: '/path/to/cert.crt'
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    const result = await schema.validate(validData, {
      context: { connectionMode: { id: 'secure' } }
    });
    expect(result).toBeDefined();
  });

  it('validate certificate files with .cert extension', async () => {
    const validData = {
      configuration: {
        confServerPort: 8080,
        otelPublicCertificate: 'cert.cert'
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    const result = await schema.validate(validData, {
      context: { connectionMode: { id: 'secure' } }
    });
    expect(result).toBeDefined();
  });

  it('validate key files with .key extension', async () => {
    const validData = {
      configuration: {
        confServerPort: 8080,
        otelPrivateKey: '/path/to/key.key'
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    const result = await schema.validate(validData, {
      context: { connectionMode: { id: 'secure' } }
    });
    expect(result).toBeDefined();
  });

  it('reject invalid certificate extensions', async () => {
    const invalidData = {
      configuration: {
        confServerPort: 8080,
        otelPublicCertificate: '/path/to/cert.txt'
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelInvalidExtension);
  });

  it('reject relative paths', async () => {
    const invalidData = {
      configuration: {
        confServerPort: 8080,
        otelPublicCertificate: './path/to/cert.cert'
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelRelativePathAreNotAllowed);
  });

  it('validate valid port numbers', async () => {
    const validData = {
      configuration: {
        confServerPort: 443
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    const result = await schema.validate(validData, {
      context: { connectionMode: { id: 'secure' } }
    });
    expect(result).toBeDefined();
  });

  it('reject invalid port numbers', async () => {
    const invalidData = {
      configuration: {
        confServerPort: 0
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelPortMustStartFrom1);
  });

  it('validate CMA agent with agentInitiated', async () => {
    const validData = {
      configuration: {
        agentInitiated: true,
        hosts: [],
        pollerInitiated: false,
        port: 4317,
        tokens: [{ creatorId: 1, id: '1', name: 'token1' }]
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.CMA }
    };

    const result = await schema.validate(validData, {
      context: {
        configuration: { agentInitiated: true },
        connectionMode: { id: 'secure' },
        type: { id: AgentType.CMA }
      }
    });
    expect(result).toBeDefined();
  });

  it('validate CMA agent with pollerInitiated', async () => {
    const validData = {
      configuration: {
        agentInitiated: false,
        hosts: [
          {
            address: '192.168.1.100',
            id: 1,
            pollerCaCertificate: null,
            pollerCaName: null,
            port: 4317,
            token: {
              creatorId: 1,
              id: '1',
              name: 'token1',
              token_name: 'test-token'
            }
          }
        ],
        pollerInitiated: true,
        port: null,
        tokens: null
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.CMA }
    };

    const result = await schema.validate(validData, {
      context: {
        configuration: { pollerInitiated: true },
        connectionMode: { id: 'secure' },
        type: { id: AgentType.CMA }
      }
    });
    expect(result).toBeDefined();
  });

  it('ignores the receiver of a CMA agent that does not connect by itself', async () => {
    const values = {
      configuration: {
        agentInitiated: false,
        hiddenHostsCount: 1,
        hosts: [],
        otelCaCertificate: './ca.txt',
        otelPrivateKey: 'key.txt',
        otelPublicCertificate: 'public.txt',
        pollerInitiated: true,
        port: ''
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.CMA }
    };
    const options = {
      context: { connectionMode: { id: 'secure' }, type: { id: AgentType.CMA } }
    };

    expect(await schema.isValid(values, options)).toBe(true);
    await expect(
      schema.validateAt(
        'configuration.otelPrivateKey',
        {
          ...values,
          configuration: { ...values.configuration, agentInitiated: true }
        },
        options
      )
    ).rejects.toThrow(labelInvalidExtension);
  });

  it('require at least one connection mode for CMA', async () => {
    const invalidData = {
      configuration: {
        agentInitiated: false,
        hosts: [],
        pollerInitiated: false,
        port: 4317,
        tokens: null
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.CMA }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelAtLeastOneConnexionMode);
  });

  it('require agent name', async () => {
    const invalidData = {
      configuration: {
        confServerPort: 8080
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: '',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.Telegraf }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelRequired);
  });

  it('require at least one poller', async () => {
    const invalidData = {
      configuration: {
        confServerPort: 8080
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [],
      type: { id: AgentType.Telegraf }
    };

    await expect(
      schema.validate(invalidData, {
        context: { connectionMode: { id: 'secure' } }
      })
    ).rejects.toThrow(labelRequired);
  });

  it('validate host addresses', async () => {
    const validData = {
      configuration: {
        agentInitiated: false,
        hosts: [
          {
            address: '192.168.1.1',
            id: 1,
            pollerCaCertificate: null,
            pollerCaName: null,
            port: 4317,
            token: {
              creatorId: 1,
              id: '1',
              name: 'token1',
              token_name: 'test-token'
            }
          }
        ],
        pollerInitiated: true,
        port: null
      },
      connectionMode: { id: 'secure', name: 'Secure' },
      name: 'test',
      pollers: [{ id: 1, name: 'poller1' }],
      type: { id: AgentType.CMA }
    };

    const result = await schema.validate(validData, {
      context: {
        configuration: {
          pollerInitiated: true
        },
        connectionMode: { id: 'secure' },
        type: { id: AgentType.CMA }
      }
    });
    expect(result).toBeDefined();
  });
});
