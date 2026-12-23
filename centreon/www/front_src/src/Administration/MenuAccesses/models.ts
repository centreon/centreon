import type { NamedEntity } from '../../Configuration/models';

export enum PageRight {
  ReadOnly = 'read_only',
  ReadWrite = 'read_write'
}

// By page id: a page left out is not accessible.
export type PageRights = Record<string, PageRight>;

export interface MenuPage extends NamedEntity {
  // Otherwise the page is either accessible or not.
  hasReadOnlyRight: boolean;
  parentId: number | null;
  section: string | null;
}

export interface MenuNode extends MenuPage {
  children: Array<MenuNode>;
  // The same menu with all its pages, when a search leaves some out.
  whole?: MenuNode;
}

export interface MenuAccessListItem extends NamedEntity {
  accessGroupsCount: number;
  alias: string;
  isActivated: boolean;
}

export interface FormValues {
  accessGroups: Array<NamedEntity>;
  alias: string;
  comment: string;
  name: string;
  pages: PageRights;
}

// Read by the panel's header and the delete confirmation, never sent.
export interface MenuAccessDetail extends FormValues {
  accessGroupsCount: number;
  id: number;
  isActivated: boolean;
}

export interface Payload {
  access_group_ids: Array<number>;
  alias: string;
  comment: string;
  name: string;
  pages: Array<{ id: number; right: PageRight }>;
}

export interface Filters {
  disabled: boolean;
  enabled: boolean;
  search: string;
}
