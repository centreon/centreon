export interface NamedEntity {
  id: number;
  name: string;
}

export interface Icon extends NamedEntity {
  url: string;
}

export interface ServiceTemplateListItem extends NamedEntity {
  alias?: string | null;
  // The template's own icon, else the first one inherited through its parents.
  icon?: Icon | null;
  isLocked: boolean;
  // Multiples of the engine interval length, already resolved through the
  // template chain; null when no template sets them either.
  normalCheckInterval?: number | null;
  retryCheckInterval?: number | null;
  // The direct parent only, not the whole inheritance chain.
  template?: NamedEntity | null;
}

// `include_locked` is sent as-is; `name` goes out as `name[lk]`.
export interface Filters {
  name: string;
  include_locked: boolean;
}
