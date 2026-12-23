import { JsonDecoder } from 'ts.data.json';

import {
  AiAvailability,
  AiUnavailableReason,
  CorrelateAlertsResult,
  ExplainResourceResult
} from '../models';

// `truncated` is absent from the responses of older platforms.
const optionalTruncated = JsonDecoder.optional(JsonDecoder.boolean);

export const aiAvailabilityDecoder = JsonDecoder.object<AiAvailability>(
  {
    isAvailable: JsonDecoder.boolean,
    reason: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.enumeration<AiUnavailableReason>(
          { budget_exhausted: 'budget_exhausted', no_provider: 'no_provider' },
          'AiUnavailableReason'
        )
      )
    )
  },
  'AiAvailability',
  {
    isAvailable: 'is_available'
  }
);

export const explainResourceDecoder = JsonDecoder.object<ExplainResourceResult>(
  {
    explanation: JsonDecoder.string,
    model: JsonDecoder.string,
    truncated: optionalTruncated
  },
  'ExplainResourceResult'
);

export const correlateAlertsDecoder = JsonDecoder.object<CorrelateAlertsResult>(
  {
    analysis: JsonDecoder.string,
    model: JsonDecoder.string,
    truncated: optionalTruncated
  },
  'CorrelateAlertsResult'
);
