// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import InstallIcon from '@mui/icons-material/Add';
import UpdateIcon from '@mui/icons-material/SystemUpdateAlt';
import { Button } from '@mui/material';
import Stack from '@mui/material/Stack';

import type { SelectEntry } from '@centreon/ui';
import {
  getData,
  Method,
  postData,
  type ResponseError,
  Responsive,
  useMutationQuery,
  useRequest,
  useSnackbar
} from '@centreon/ui';

import { useAtomValue } from 'jotai';
import {
  any,
  filter,
  find,
  isEmpty,
  isNil,
  pathEq,
  propEq,
  range,
  values
} from 'ramda';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { makeStyles } from 'tss-react/mui';

import FederatedComponents from '../../components/FederatedComponents';
import usePlatformVersions from '../../Main/usePlatformVersions';
import useNavigation from '../../Navigation/useNavigation';
import { appliedFilterCriteriasAtom } from '../Filter/filterAtoms';
import {
  labelExtensionFailure,
  labelInstallAll,
  labelInstallSucceeded,
  labelUnexpectedResponse,
  labelUpdateAll,
  labelUpdateSucceeded
} from '../translatedLabels';
import { deleteExtension } from './api';
import { actionResultDecoder } from './api/decoders';
import {
  buildEndPoint,
  buildExtensionEndPoint,
  clearCacheEndpoint
} from './api/endpoint';
import ExtensionDeletePopup from './ExtensionDeleteDialog';
import ExtensionDetailsPopup from './ExtensionDetailsDialog';
import ExtensionsHolder from './ExtensionsHolder';
import {
  ActionResult,
  EntityDeleting,
  EntityType,
  ExtensionResult,
  Extensions,
  ExtensionsStatus,
  InstallOrUpdateExtensionResult
} from './models';
import updateSequentially from './updateSequentially';

const useStyles = makeStyles()((theme) => ({
  contentWrapper: {
    [theme.breakpoints.up(767)]: {
      padding: theme.spacing(1.5, 1.5, 1.5, 0)
    },
    boxSizing: 'border-box',
    margin: theme.spacing(0, 'auto'),
    padding: theme.spacing(1.5, 2.5, 0, 0)
  }
}));

interface Props {
  reloadNavigation: () => void;
}

const scrollMargin = 20;

const ExtensionsManager = ({ reloadNavigation }: Props): JSX.Element => {
  const { classes } = useStyles();
  const { t } = useTranslation();

  const { showErrorMessage, showSuccessMessage } = useSnackbar();

  const [extensions, setExtension] = useState<Extensions>({
    module: {
      entities: []
    },
    widget: {
      entities: []
    }
  });

  const [modulesActive, setModulesActive] = useState(false);
  const [widgetsActive, setWidgetsActive] = useState(false);

  const [entityDetails, setEntityDetails] = useState<EntityType | null>(null);

  const [entityDeleting, setEntityDeleting] = useState<EntityDeleting | null>(
    null
  );

  const [extensionsInstallingStatus, setExtensionsInstallingStatus] =
    useState<ExtensionsStatus>({});

  const [extensionsUpdatingStatus, setExtensionsUpdatingStatus] =
    useState<ExtensionsStatus>({});

  const [isUpdatingAll, setIsUpdatingAll] = useState(false);
  const [isInstallingAll, setIsInstallingAll] = useState(false);

  const isMounted = useRef(true);
  useEffect(
    () => () => {
      isMounted.current = false;
    },
    []
  );

  const [confirmedDeletingEntityId, setConfirmedDeletingEntityId] = useState<
    string | null
  >(null);

  const { sendRequest: sendExtensionsRequests } = useRequest<ExtensionResult>({
    request: getData
  });

  const { sendRequest: sendUpdateOrInstallExtensionRequests } =
    useRequest<InstallOrUpdateExtensionResult>({
      request: postData
    });

  // Not cancelled when the page is left: the updates of a batch skip their cache clear.
  const { mutateAsync: sendBatchAction } = useMutationQuery<
    ActionResult,
    string
  >({
    decoder: actionResultDecoder,
    defaultFailureMessage: t(labelUnexpectedResponse),
    getEndpoint: (endpoint) => endpoint,
    // Reported below: its own snackbar only shows the last request of a batch.
    httpCodesBypassErrorSnackbar: range(0, 600),
    method: Method.POST
  });

  // With an id, the failure message names the extension.
  const isActionSuccessful = (
    response: ActionResult | ResponseError | null,
    id?: string
  ): boolean => {
    const showFailure = (message?: string | null): void => {
      const reason = message || t(labelUnexpectedResponse);

      showErrorMessage(
        isNil(id) ? reason : t(labelExtensionFailure, { id, message: reason })
      );
    };

    if (isNil(response)) {
      showFailure();

      return false;
    }
    if ((response as ResponseError).isError) {
      showFailure((response as ResponseError).message);

      return false;
    }
    if (!(response as ActionResult).status) {
      showFailure((response as ActionResult).result?.message);

      return false;
    }

    return true;
  };

  const { sendRequest: sendDeleteExtensionRequests } = useRequest({
    request: deleteExtension
  });

  const getAppliedFilterCriteriasAtom = useAtomValue(
    appliedFilterCriteriasAtom
  );

  const getFilterCriteria = (name) =>
    find(propEq(name, 'name'), getAppliedFilterCriteriasAtom);

  useEffect(() => {
    const types = getFilterCriteria('types');

    if (types?.value) {
      const typesValues = types.value as Array<SelectEntry>;
      setModulesActive(!!find(propEq('MODULE', 'id'), typesValues));
      setWidgetsActive(!!find(propEq('WIDGET', 'id'), typesValues));
    }

    sendExtensionsRequests({
      endpoint: buildExtensionEndPoint({
        action: 'list',
        criteriaSearch: getFilterCriteria('search'),
        criteriaStatus: getFilterCriteria('statuses'),
        criteriaTypes: types
      })
    }).then(({ status, result }) => {
      if (status) {
        const data = result as Extensions;
        setExtension({
          module: data.module ?? { entities: [] },
          widget: data.widget ?? { entities: [] }
        });

        return;
      }

      showErrorMessage(result as string);
    });
  }, [getAppliedFilterCriteriasAtom]);

  const getEntitiesByKeyAndVersionParam = (
    param,
    equals,
    key
  ): Array<EntityType> => {
    const resArray: Array<EntityType> = [];
    if (extensions) {
      for (let i = 0; i < extensions[key].entities.length; i += 1) {
        const entity = extensions[key].entities[i];
        if (entity.version[param] === equals) {
          resArray.push({
            id: entity.id,
            type: key
          });
        }
      }
    }

    return resArray;
  };

  const getAllEntitiesByVersionParam = (param, equals): Array<EntityType> => {
    if (
      (!modulesActive && !widgetsActive) ||
      (modulesActive && widgetsActive)
    ) {
      return [
        ...getEntitiesByKeyAndVersionParam(param, equals, 'module'),
        ...getEntitiesByKeyAndVersionParam(param, equals, 'widget')
      ];
    }
    if (modulesActive) {
      return [...getEntitiesByKeyAndVersionParam(param, equals, 'module')];
    }

    return [...getEntitiesByKeyAndVersionParam(param, equals, 'widget')];
  };

  const updateAllEntities = (): void => {
    if (isUpdatingAll) {
      return;
    }
    const entities = getAllEntitiesByVersionParam('outdated', true);
    if (entities.length <= 0 || !entities) {
      return;
    }
    const ids = entities.map(({ id }) => id);
    setIsUpdatingAll(true);
    setExtensionsUpdatingStatusByIds(ids, true);
    updateSequentially({
      clearCache: () =>
        sendBatchAction({ _meta: clearCacheEndpoint }).then(isActionSuccessful),
      extensions: entities,
      update: ({ id, type }) =>
        sendBatchAction({
          _meta: buildEndPoint({
            action: 'update',
            clearCache: false,
            id,
            type
          })
        }).then((response) => {
          if (isActionSuccessful(response, id)) {
            showSuccessMessage(t(labelUpdateSucceeded));
          }
        })
    })
      .then(() =>
        sendExtensionsRequests({
          endpoint: buildExtensionEndPoint({
            action: 'list',
            criteriaSearch: getFilterCriteria('search'),
            criteriaStatus: getFilterCriteria('statuses'),
            criteriaTypes: getFilterCriteria('types')
          })
        })
      )
      .then(({ status, result }) => {
        if (status) {
          const data = result as Extensions;
          setExtension({
            module: data.module ?? { entities: [] },
            widget: data.widget ?? { entities: [] }
          });
        }
      })
      .catch(() => undefined)
      .finally(() => {
        setIsUpdatingAll(false);
        setExtensionsUpdatingStatusByIds(ids, false);
        // Its requests are cancelled once the page is left.
        if (isMounted.current) {
          reloadNavigation();
        }
      });
  };

  const installAllEntities = (): void => {
    if (isInstallingAll) {
      return;
    }
    const entities = getAllEntitiesByVersionParam('installed', false);
    if (entities.length <= 0 || !entities) {
      return;
    }
    const ids = entities.map(({ id }) => id);
    setIsInstallingAll(true);
    setExtensionsInstallingStatusByIds(ids, true);
    // One at a time: each module install waits for the update lock.
    entities
      .reduce<Promise<unknown>>(
        (previous, { id, type }) =>
          previous.then(() =>
            sendBatchAction({
              _meta: buildEndPoint({ action: 'install', id, type })
            })
              .then((response) => {
                if (isActionSuccessful(response, id)) {
                  showSuccessMessage(t(labelInstallSucceeded));
                }
              })
              .catch(() => undefined)
          ),
        Promise.resolve()
      )
      .then(() =>
        sendExtensionsRequests({
          endpoint: buildExtensionEndPoint({
            action: 'list',
            criteriaSearch: getFilterCriteria('search'),
            criteriaStatus: getFilterCriteria('statuses'),
            criteriaTypes: getFilterCriteria('types')
          })
        })
      )
      .then(({ status, result }) => {
        if (status) {
          const data = result as Extensions;
          setExtension({
            module: data.module ?? { entities: [] },
            widget: data.widget ?? { entities: [] }
          });
        }
      })
      .catch(() => undefined)
      .finally(() => {
        setIsInstallingAll(false);
        setExtensionsInstallingStatusByIds(ids, false);
        if (isMounted.current) {
          reloadNavigation();
        }
      });
  };

  const updateById = (id: string, type: string): void => {
    setExtensionsUpdatingStatusByIds([id], true);
    sendUpdateOrInstallExtensionRequests({
      endpoint: buildEndPoint({
        action: 'update',
        id,
        type
      })
    })
      .then(({ status, result }) => {
        if (!status) {
          showErrorMessage(result.message as string);
        } else {
          showSuccessMessage(t(labelUpdateSucceeded));
        }
      })
      .catch(() => undefined)
      .then(() =>
        sendExtensionsRequests({
          endpoint: buildExtensionEndPoint({
            action: 'list',
            criteriaSearch: getFilterCriteria('search'),
            criteriaStatus: getFilterCriteria('statuses'),
            criteriaTypes: getFilterCriteria('types')
          })
        })
      )
      .then(({ status, result }) => {
        if (status) {
          const data = result as Extensions;
          setExtension({
            module: data.module ?? { entities: [] },
            widget: data.widget ?? { entities: [] }
          });
        }
      })
      .catch(() => undefined)
      .finally(() => {
        setExtensionsUpdatingStatusByIds([id], false);
        reloadNavigation();
      });
  };

  const installById = (id: string, type: string): void => {
    setExtensionsInstallingStatusByIds([id], true);
    sendUpdateOrInstallExtensionRequests({
      endpoint: buildEndPoint({
        action: 'install',
        id,
        type
      })
    })
      .then(({ status, result }) => {
        if (!status) {
          showErrorMessage(result.message as string);
        } else {
          showSuccessMessage(t(labelInstallSucceeded));
        }

        return sendExtensionsRequests({
          endpoint: buildExtensionEndPoint({
            action: 'list',
            criteriaSearch: getFilterCriteria('search'),
            criteriaStatus: getFilterCriteria('statuses'),
            criteriaTypes: getFilterCriteria('types')
          })
        });
      })
      .then(({ status, result }) => {
        if (status) {
          const data = result as Extensions;
          setExtension({
            module: data.module ?? { entities: [] },
            widget: data.widget ?? { entities: [] }
          });
        }
        setExtensionsInstallingStatusByIds([id], false);
        reloadNavigation();
      });
  };

  const setExtensionsUpdatingStatusByIds = (
    ids: Array<string>,
    updating: boolean
  ): void => {
    setExtensionsUpdatingStatus((statuses) => ({
      ...statuses,
      ...Object.fromEntries(ids.map((id) => [id, updating]))
    }));
  };

  const setExtensionsInstallingStatusByIds = (
    ids: Array<string>,
    installing: boolean
  ): void => {
    setExtensionsInstallingStatus((statuses) => ({
      ...statuses,
      ...Object.fromEntries(ids.map((id) => [id, installing]))
    }));
  };

  const activateExtensionsDetails = (id: string, type: string): void => {
    setEntityDetails({
      id,
      type
    });
  };

  const onCancelToggleDeleteModal = (): void => {
    setEntityDeleting(null);
  };

  const toggleDeleteModal = (
    id: string,
    type: string,
    description: string
  ): void => {
    setEntityDeleting({
      description,
      id,
      type
    });
  };

  const hideExtensionDetails = (): void => {
    setEntityDetails(null);
  };

  const deleteById = (id: string, type: string): void => {
    setConfirmedDeletingEntityId(id);
    setEntityDeleting(null);
    sendDeleteExtensionRequests({
      id,
      type
    })
      .then(({ status, result }) => {
        setConfirmedDeletingEntityId(null);
        if (!status) {
          showErrorMessage(result as string);
        } else {
          showSuccessMessage('Successful Deletion');
        }

        return sendExtensionsRequests({
          endpoint: buildExtensionEndPoint({
            action: 'list',
            criteriaSearch: getFilterCriteria('search'),
            criteriaStatus: getFilterCriteria('statuses'),
            criteriaTypes: getFilterCriteria('types')
          })
        });
      })
      .then(({ status, result }) => {
        if (status) {
          const data = result as Extensions;
          setExtension({
            module: data.module ?? { entities: [] },
            widget: data.widget ?? { entities: [] }
          });
        }
        reloadNavigation();
      });
  };

  const allModulesInstalled = isEmpty(
    filter(pathEq(false, ['version', 'installed']), extensions.module.entities)
  );

  const allWidgetsInstalled = isEmpty(
    filter(pathEq(false, ['version', 'installed']), extensions.widget.entities)
  );

  const allWidgetsUpToDate = isEmpty(
    filter(pathEq(true, ['version', 'outdated']), extensions.module.entities)
  );

  const allModulesUpToDate = isEmpty(
    filter(pathEq(true, ['version', 'outdated']), extensions.widget.entities)
  );

  const disableUpdate = allWidgetsUpToDate && allModulesUpToDate;
  const isUpdating = any(Boolean, values(extensionsUpdatingStatus));

  const disableInstall = allModulesInstalled && allWidgetsInstalled;
  const isInstalling = any(Boolean, values(extensionsInstallingStatus));

  return (
    <Responsive margin={scrollMargin}>
      <div className={classes.contentWrapper}>
        <Stack direction="row" spacing={2}>
          <Button
            color="primary"
            data-testid="update-all"
            disabled={disableUpdate || isUpdating}
            onClick={updateAllEntities}
            size="small"
            startIcon={<UpdateIcon />}
            variant="contained"
          >
            {t(labelUpdateAll)}
          </Button>
          <Button
            color="primary"
            data-testid="install-all"
            disabled={disableInstall || isInstalling}
            onClick={installAllEntities}
            size="small"
            startIcon={<InstallIcon />}
            variant="contained"
          >
            {t(labelInstallAll)}
          </Button>
          <FederatedComponents path="/lm/administration/extensions/manager" />
        </Stack>
      </div>
      {extensions && (
        <>
          {extensions.module &&
            (modulesActive || (!modulesActive && !widgetsActive)) && (
              <ExtensionsHolder
                deletingEntityId={confirmedDeletingEntityId}
                entities={extensions.module.entities}
                installing={extensionsInstallingStatus}
                onCard={activateExtensionsDetails}
                onDelete={toggleDeleteModal}
                onInstall={installById}
                onUpdate={updateById}
                title="Modules"
                type="module"
                updating={extensionsUpdatingStatus}
              />
            )}

          {extensions.widget &&
            (widgetsActive || (!modulesActive && !widgetsActive)) && (
              <ExtensionsHolder
                deletingEntityId={confirmedDeletingEntityId}
                entities={extensions.widget.entities}
                installing={extensionsInstallingStatus}
                onCard={activateExtensionsDetails}
                onDelete={toggleDeleteModal}
                onInstall={installById}
                onUpdate={updateById}
                title="Widgets"
                type="widget"
                updating={extensionsUpdatingStatus}
              />
            )}
        </>
      )}

      {entityDetails && (
        <ExtensionDetailsPopup
          id={entityDetails.id}
          isLoading={
            extensionsInstallingStatus[entityDetails.id] ||
            extensionsUpdatingStatus[entityDetails.id] ||
            confirmedDeletingEntityId === entityDetails.id
          }
          onClose={hideExtensionDetails}
          onDelete={toggleDeleteModal}
          onInstall={installById}
          onUpdate={updateById}
          type={entityDetails.type}
        />
      )}

      {entityDeleting && (
        <ExtensionDeletePopup
          deletingEntity={entityDeleting}
          onCancel={onCancelToggleDeleteModal}
          onConfirm={deleteById}
        />
      )}
    </Responsive>
  );
};

const ExtensionsRoute = (): JSX.Element => {
  const { getNavigation } = useNavigation();
  const { getPlatformVersions } = usePlatformVersions();

  const reloadNavigation = useCallback(() => {
    getNavigation();
    getPlatformVersions();
  }, []);

  return <ExtensionsManager reloadNavigation={reloadNavigation} />;
};

export default ExtensionsRoute;
