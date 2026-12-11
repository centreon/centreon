import { isNil } from 'ramda';

/**
 * A widget another page, such as Performance graphs, asks to add to a dashboard. That page stores it for the
 * dashboard in the session storage of the tab, then opens the dashboard in edit mode; the dashboard adds it once, and
 * the user saves the dashboard to keep it, or cancels.
 *
 * Not router state: ReactRouter renders pages with a location made of the pathname alone, so the state never reaches
 * them. Session storage also keeps the request to the tab that made it.
 */
export interface WidgetToAdd {
  data: object;
  moduleName: string;
  options: Record<string, unknown>;
}

const storageKey = 'centreon-dashboard-widget-to-add';

/**
 * A request older than this was not followed by the dashboard opening (navigation failed or was cancelled): it is
 * dropped, so that a later visit to the dashboard does not add a forgotten widget.
 */
const maxAgeInMs = 60_000;

/** The dashboard opened in edit mode, where the widget can be added without saving it. */
export const getDashboardEditionPath = (dashboardId: number): string =>
  `/home/dashboards/library/${dashboardId}?edit=true`;

const isObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && !isNil(value) && !Array.isArray(value);

/** The widget read back from storage, checked field by field since anything may be stored under the key. */
export const toWidgetToAdd = (value: unknown): WidgetToAdd | null => {
  if (!isObject(value)) {
    return null;
  }

  const { data, moduleName, options } = value;

  return typeof moduleName === 'string' && isObject(data) && isObject(options)
    ? { data, moduleName, options }
    : null;
};

/** Stores the widget for the given dashboard, replacing any earlier request; the caller then opens the dashboard. */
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

/** The stored request, or null if there is none or it is not JSON. */
const readRequest = (): unknown => {
  try {
    return JSON.parse(sessionStorage.getItem(storageKey) ?? 'null');
  } catch {
    return null;
  }
};

/**
 * The widget waiting for this dashboard, if any, left in the storage: the dashboard checks that it can add it (edit
 * mode, widget properties loaded) before taking it.
 */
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
