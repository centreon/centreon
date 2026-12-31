// TODO merge models on api level

import ReactGridLayout from 'react-grid-layout';

import { NamedEntity } from '../../api/models';

export interface PanelConfiguration {
  isAddWidgetPanel?: boolean;
  panelMinHeight?: number;
  panelMinWidth?: number;
  panelDefaultWidth?: number;
  panelDefaultHeight?: number;
  path: string;
}

export type Layout = Array<ReactGridLayout.Layout>;

export type WidgetOptions = Record<string, unknown> & {
  description?: {
    content?: string | null;
    enabled?: boolean;
  };
  name?: string;
};

export interface Panel extends ReactGridLayout.Layout {
  data?: object;
  name: string;
  options?: WidgetOptions;
  panelConfiguration: PanelConfiguration;
  refreshCount?: number;
}
export interface Thumbnail {
  id: number;
  name: string;
  directory: string;
}

export interface DashboardProperties {
  description: string;
  name: string;
}

export interface DashboardPropertiesDraft {
  dashboardId?: string;
  properties: Partial<DashboardProperties>;
}

export interface Dashboard {
  layout: Array<Panel>;
  thumbnail?: Thumbnail | null;
}

export interface PanelDetailsToAPI extends NamedEntity {
  layout: {
    height: number;
    min_height: number;
    min_width: number;
    width: number;
    x: number;
    y: number;
  };
  widget_settings: {
    [key: string]: unknown;
  };
  widget_type: string;
}

export interface QuitWithoutSavedDashboard extends Dashboard {
  date: string;
  id?: number;
  name?: string;
}
