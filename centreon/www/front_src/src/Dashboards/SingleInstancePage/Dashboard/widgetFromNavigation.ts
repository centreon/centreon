import { isNil } from 'ramda';

/**
 * A widget another page asks to add to a dashboard. That page stores it for
 * the dashboard, in the session storage of the tab, then opens the dashboard
 * in edit mode; the dashboard adds it once, and the user saves the dashboard to
 * keep it, or cancels.
 *
 * Not router state: the pages are rendered with a location made of the
 * pathname alone, so they never see it.
 */
export interface WidgetToAdd {
  data: object;
  moduleName: string;
  options: Record<string, unknown>;
}

const storageKey = 'centreon-dashboard-widget-to-add';

/** A request older than this was not followed by the dashboard opening: it is dropped. */
const maxAgeInMs = 60_000;

export const getDashboardEditionPath = (dashboardId: number): string =>
  `/home/dashboards/library/${dashboardId}?edit=true`;

const isObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && !isNil(value) && !Array.isArray(value);

export const toWidgetToAdd = (value: unknown): WidgetToAdd | null => {
  if (!isObject(value)) {
    return null;
  }

  const { data, moduleName, options } = value;

  return typeof moduleName === 'string' && isObject(data) && isObject(options)
    ? { data, moduleName, options }
    : null;
};

export const requestWidgetAddition = ({
  dashboardId,
  widget,
  now = Date.now()
}: {
  dashboardId: number;
  now?: number;
  widget: WidgetToAdd;
}): void => {
  sessionStorage.setItem(
    storageKey,
    JSON.stringify({ dashboardId, requestedAt: now, widget })
  );
};

const readRequest = (): unknown => {
  try {
    return JSON.parse(sessionStorage.getItem(storageKey) ?? 'null');
  } catch {
    return null;
  }
};

/** The widget waiting for this dashboard, if any, left in the storage: to check it can be added before taking it. */
export const peekWidgetToAdd = (
  dashboardId: number,
  now: number = Date.now()
): WidgetToAdd | null => {
  const request = readRequest();
  const isForThisDashboard =
    isObject(request) &&
    request.dashboardId === dashboardId &&
    typeof request.requestedAt === 'number' &&
    now - request.requestedAt >= 0 &&
    now - request.requestedAt <= maxAgeInMs;

  return isForThisDashboard ? toWidgetToAdd(request.widget) : null;
};

/**
 * The widget waiting for this dashboard, if any, removed from the storage so
 * that it is added once. A request for another dashboard is left for it,
 * unless too old; anything else stored under the key is dropped.
 */
export const takeWidgetToAdd = (
  dashboardId: number,
  now: number = Date.now()
): WidgetToAdd | null => {
  const request = readRequest();

  if (isNil(request)) {
    return null;
  }

  const isValid =
    isObject(request) &&
    typeof request.dashboardId === 'number' &&
    typeof request.requestedAt === 'number' &&
    now - request.requestedAt >= 0 &&
    now - request.requestedAt <= maxAgeInMs;

  if (isValid && request.dashboardId !== dashboardId) {
    return null;
  }

  sessionStorage.removeItem(storageKey);

  return isValid ? toWidgetToAdd(request.widget) : null;
};
