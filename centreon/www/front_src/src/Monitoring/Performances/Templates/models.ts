// What points at a template: those fall back to the default one without it.
export interface GraphTemplateUsage {
  commands: number;
  metaServices: number;
  services: number;
}

// A graph template as the API reads it, keys in camelCase.
export interface GraphTemplate {
  // 1000 or 1024: what 1 k stands for.
  base: number;
  comment: string | null;
  id: number;
  isDefault: boolean;
  minimumValue: number | null;
  name: string;
  usage: GraphTemplateUsage | null;
}

export interface FormValues {
  base: number;
  comment: string;
  isDefault: boolean;
  // As typed, empty for none: a number field would drop the decimals.
  minimumValue: string;
  name: string;
  // Read only, for the delete confirmation.
  usage?: GraphTemplateUsage | null;
  // Whether the template opened is the default one, which cannot be unset.
  wasDefault: boolean;
}

export interface Payload {
  base: number;
  comment: string | null;
  // Left out unless switched on.
  is_default?: boolean;
  minimum_value: number | null;
  name: string;
}

export interface Filters {
  name: string;
}
