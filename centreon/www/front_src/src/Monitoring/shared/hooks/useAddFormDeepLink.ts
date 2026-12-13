import {
  type ListingModel,
  type ResponseError,
  type SelectEntry,
  useFetchQuery,
  useSnackbar
} from '@centreon/ui';

import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router';

import { namedChoicesDecoder, serviceChoicesDecoder } from '../api/decoders';
import {
  getDeepLinkResourceEndpoint,
  monitoringBaseEndpoint
} from '../api/endpoints';
import { labelRightsNotLoaded } from '../translatedLabels';
import { type AddFormDeepLink, readAddFormDeepLink } from '../utils';

const addFormParameters = ['mode', 'host_id', 'service_id', 'name'];

// How long a link to the add form waits for the rights, which a full page
// load fetches separately, before giving up.
const rightsTimeoutMs = 5_000;

// The filters a link may set, by the name of their parameter.
export interface FilterLink {
  host_name?: string;
  search?: string;
  service_name?: string;
}

const filterParameters: Array<keyof FilterLink> = [
  'search',
  'host_name',
  'service_name'
];

// The address without the parameters of a link, the others kept. A copy: the
// parameters the page holds must not change under it.
const withoutParameters =
  (keys: Array<string>) =>
  (parameters: URLSearchParams): URLSearchParams => {
    const remaining = new URLSearchParams(parameters);
    keys.forEach((key) => {
      remaining.delete(key);
    });

    return remaining;
  };

interface Selection {
  hosts: Array<SelectEntry>;
  services: Array<SelectEntry>;
}

interface Props {
  // Applies a filter link to the listing, on the pages taking one. Like the
  // other callbacks, stable across renders: the effect reruns when one
  // changes.
  applyFilters?: (link: FilterLink) => void;
  // Whether the user may open the form on what the link names.
  isAllowed: (link: Extract<AddFormDeepLink, { isReadable: true }>) => boolean;
  // Whether the rights are known.
  isLoaded: boolean;
  labels: { invalidLink: string; notAllowed: string };
  open: (selection: Selection) => void;
  // The form's own host and service selectors, which give the resource its
  // label: the link's ids are checked there, as the user may see them.
  selectors: { hosts: string; services: string };
}

type Target = { hostId: number; serviceId: number | null };

interface AddFormDeepLinkState {
  // A filter link is in the address, not applied yet: the listing would be
  // asked for with the filters it is about to replace.
  hasPendingFilterLink: boolean;
}

// Links from other pages, each read once then removed from the address, so
// that a reload does not apply it again: `?mode=add` opens the add form, on
// the resource it names if the user may see it, once the rights are known;
// `?search=`, `?host_name=` and `?service_name=` fill the filters of the
// listing.
export const useAddFormDeepLink = ({
  applyFilters,
  isAllowed,
  isLoaded,
  labels,
  open,
  selectors
}: Props): AddFormDeepLinkState => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const [searchParams, setSearchParams] = useSearchParams();
  // The address a link was last read from: until the router hands the
  // address without it, a render for another reason must not read it again.
  const handledRef = useRef<string | null>(null);
  // The resource being looked up, read when the request leaves.
  const targetRef = useRef<Target | null>(null);

  const getEndpoint = (): string =>
    getDeepLinkResourceEndpoint({
      endpoints: selectors,
      ...(targetRef.current as Target)
    });

  // Keyed by the ids looked up: another link followed while the first answer
  // is still fresh must not be given it.
  const { fetchQuery: fetchHost } = useFetchQuery<ListingModel<SelectEntry>>({
    baseEndpoint: monitoringBaseEndpoint,
    decoder: namedChoicesDecoder,
    getEndpoint,
    getQueryKey: () => [
      'deep-link-host',
      selectors.hosts,
      targetRef.current?.hostId ?? null
    ],
    queryOptions: { enabled: false, suspense: false }
  });
  const { fetchQuery: fetchService } = useFetchQuery<ListingModel<SelectEntry>>(
    {
      baseEndpoint: monitoringBaseEndpoint,
      decoder: serviceChoicesDecoder,
      getEndpoint,
      getQueryKey: () => [
        'deep-link-service',
        selectors.services,
        targetRef.current?.hostId ?? null,
        targetRef.current?.serviceId ?? null
      ],
      queryOptions: { enabled: false, suspense: false }
    }
  );

  const asksForForm = searchParams.get('mode') === 'add';

  // Rights that never come would leave the link pending: it is given up,
  // saying why.
  useEffect(() => {
    if (!asksForForm || isLoaded) {
      return undefined;
    }

    const timer = setTimeout(() => {
      setSearchParams(withoutParameters(addFormParameters), { replace: true });
      showWarningMessage(t(labelRightsNotLoaded));
    }, rightsTimeoutMs);

    return () => clearTimeout(timer);
  }, [asksForForm, isLoaded, setSearchParams, showWarningMessage, t]);

  useEffect(() => {
    const filterKeys = applyFilters
      ? filterParameters.filter((key) => searchParams.has(key))
      : [];
    // The page may show before the rights arrive, on the full load a link from
    // another page makes.
    const opensForm = asksForForm && isLoaded;
    const address = searchParams.toString();

    if (filterKeys.length === 0 && !asksForForm) {
      // Gone from the address: the same link followed again is read again.
      handledRef.current = null;

      return;
    }

    if (
      (filterKeys.length === 0 && !opensForm) ||
      handledRef.current === address
    ) {
      return;
    }

    handledRef.current = address;

    setSearchParams(
      withoutParameters([
        ...filterKeys,
        ...(opensForm ? addFormParameters : [])
      ]),
      { replace: true }
    );

    if (filterKeys.length > 0) {
      applyFilters?.(
        Object.fromEntries(
          filterKeys.map((key) => [key, searchParams.get(key) ?? ''])
        )
      );
    }

    if (!opensForm) {
      return;
    }

    const link = readAddFormDeepLink(searchParams);

    if (!link.isReadable) {
      showWarningMessage(t(labels.invalidLink));

      return;
    }

    if (!isAllowed(link)) {
      showWarningMessage(t(labels.notAllowed));

      return;
    }

    if (link.hostId === null) {
      open({ hosts: [], services: [] });

      return;
    }

    const isService = link.serviceId !== null;
    targetRef.current = { hostId: link.hostId, serviceId: link.serviceId };

    // Unknown, or out of the user's sight: nothing comes back.
    (isService ? fetchService() : fetchHost()).then((response) => {
      const option = (response as ResponseError).isError
        ? undefined
        : (response as ListingModel<SelectEntry>).result[0];

      if (!option) {
        showWarningMessage(t(labels.invalidLink));

        return;
      }

      open(
        isService
          ? { hosts: [], services: [option] }
          : { hosts: [option], services: [] }
      );
    });
  }, [
    applyFilters,
    asksForForm,
    fetchHost,
    fetchService,
    isAllowed,
    isLoaded,
    labels,
    open,
    searchParams,
    setSearchParams,
    showWarningMessage,
    t
  ]);

  return {
    hasPendingFilterLink:
      !!applyFilters && filterParameters.some((key) => searchParams.has(key))
  };
};
