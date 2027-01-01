import { equals, type } from 'ramda';

import { getFederatedModuleFederationFile } from '../../federatedModules/useFederatedModules';
import { getFederatedWidget } from '../../federatedModules/useFederatedWidgets';

interface LoadedExtension {
  moduleName: string;
  remoteEntry?: string;
  remoteUrl?: string;
}

export interface LoadedVersion {
  modules: Array<LoadedExtension> | null;
  widgets: Array<LoadedExtension> | null;
}

// Files and not the API: unlike `customFetch`, it must go past the cache.
const fetchFile = async (path: string): Promise<Response | null> => {
  const response = await fetch(path, { cache: 'no-store' });

  return response.ok ? response : null;
};

// Only the scripts of the build: a proxy can add its own to the page.
const getScripts = (page: Document): Array<string> =>
  Array.from(page.querySelectorAll('script[src^="./static/"]')).map(
    (script) => script.getAttribute('src') as string
  );

const isNewApplicationServed = async (): Promise<boolean> => {
  const response = await fetchFile('./index.html');

  if (!response) {
    return false;
  }

  const servedPage = new DOMParser().parseFromString(
    await response.text(),
    'text/html'
  );
  const loadedScripts = getScripts(document);

  // The names of the scripts change with their content.
  return getScripts(servedPage).some((src) => !loadedScripts.includes(src));
};

const isNewExtensionServed = async (
  { moduleName, remoteEntry }: LoadedExtension,
  getFile: (moduleName: string) => string
): Promise<boolean> => {
  // Same address as when the application loads it: a proxy which keeps the file
  // would otherwise answer with a former version, and cause a reload each time.
  const response = await fetchFile(`${getFile(moduleName)}?t=${Date.now()}`);
  const served = await response?.json();

  return !!served?.remoteEntry && !equals(served.remoteEntry, remoteEntry);
};

// The widgets built with the application have no entry file, and the extensions
// with a remote URL are not served by the platform.
const getServedExtensions = (
  extensions: Array<LoadedExtension> | null
): Array<LoadedExtension> =>
  (extensions || []).filter(
    (extension) =>
      equals(type(extension), 'Object') &&
      !!extension.remoteEntry &&
      !extension.remoteUrl
  );

// Tells whether the platform serves other files than the ones this tab runs. A
// file which cannot be read, as during an update, tells nothing.
export const isNewVersionServed = async ({
  modules,
  widgets
}: LoadedVersion): Promise<boolean> => {
  const checks = await Promise.allSettled([
    isNewApplicationServed(),
    ...getServedExtensions(modules).map((module) =>
      isNewExtensionServed(module, getFederatedModuleFederationFile)
    ),
    ...getServedExtensions(widgets).map((widget) =>
      isNewExtensionServed(widget, getFederatedWidget)
    )
  ]);

  return checks.some((check) => check.status === 'fulfilled' && check.value);
};
