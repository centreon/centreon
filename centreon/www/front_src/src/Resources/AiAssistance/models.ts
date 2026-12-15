export type AiUnavailableReason = 'no_provider' | 'budget_exhausted';

export interface AiAvailability {
  isAvailable: boolean;
  reason?: AiUnavailableReason | null;
}

export interface ExplainResourceResult {
  explanation: string;
  model: string;
  truncated?: boolean;
}

export interface CorrelateAlertsResult {
  analysis: string;
  model: string;
  truncated?: boolean;
}

// What the result dialog shows, whatever the feature.
export interface AiResult {
  content: string;
  model: string;
  // shown next to the disclaimer, e.g. what was left out of the request
  notice?: string;
  // the answer reached the length limit of the provider and was cut short
  truncated?: boolean;
}
