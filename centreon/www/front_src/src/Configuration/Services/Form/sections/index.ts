import {
  isUnchangedInherited,
  type MacroRow
} from '../../../ConfigurationBase/Form/Macros';
import {
  getAvailableBlocks,
  getInputBlocks
} from '../../../ResourceForm/blocks';
import { getCheckCommandBlock } from '../../../ResourceForm/fieldBlocks/checkCommand';
import {
  getAcknowledgmentTimeoutBlock,
  getEventHandlerBlock,
  getFlappingBlock,
  getFreshnessBlock,
  getObsessRetainAndStalkingBlock
} from '../../../ResourceForm/fieldBlocks/dataProcessing';
import {
  getActionUrlAndGeoCoordinatesBlock,
  getCommentBlock,
  getNotesAndIconsBlock
} from '../../../ResourceForm/fieldBlocks/extendedInfos';
import { getGraphTemplateBlock } from '../../../ResourceForm/fieldBlocks/graphTemplate';
import { getMacrosBlock } from '../../../ResourceForm/fieldBlocks/macros';
import {
  getNotificationDelaysBlock,
  getNotificationRecipientsBlock,
  getNotifyOnBlock,
  type NotificationOptions
} from '../../../ResourceForm/fieldBlocks/notifications';
import { getRelationListBlock } from '../../../ResourceForm/fieldBlocks/relationList';
import {
  getActiveAndPassiveChecksBlock,
  getCheckPeriodAndIntervalsBlock
} from '../../../ResourceForm/fieldBlocks/scheduling';
import { getSeverityBlock } from '../../../ResourceForm/fieldBlocks/severity';
import { getSnmpTrapsBlock } from '../../../ResourceForm/fieldBlocks/snmpTraps';
import { getTemplateBlock } from '../../../ResourceForm/fieldBlocks/template';
import type {
  Blocks,
  DetailOfBlocks,
  FormValues,
  PlatformContext,
  ResourceOptions,
  SectionContext
} from '../../../ResourceForm/models';
import {
  labelCritical,
  labelNone,
  labelRequired,
  labelUnknown,
  labelWarning
} from '../../../ResourceForm/translatedLabels';
import {
  serviceFormCommandsEndpoint,
  serviceFormContactGroupsEndpoint,
  serviceFormContactsEndpoint,
  serviceFormGraphTemplatesEndpoint,
  serviceFormHostsEndpoint,
  serviceFormMediasEndpoint,
  serviceFormServiceCategoriesEndpoint,
  serviceFormServiceGroupsEndpoint,
  serviceFormServiceSeveritiesEndpoint,
  serviceFormTimePeriodsEndpoint,
  serviceFormTrapsEndpoint,
  servicesBaseEndpoint,
  serviceTemplatesEndpoint
} from '../../api/endpoints';
import {
  labelDowntimeScheduled,
  labelFlapping,
  labelMustBeIntegerBetweenZeroAndOneHundred,
  labelRecovery,
  labelServiceCategories,
  labelServiceGraphTemplate,
  labelServiceGroups,
  labelServiceSeverity,
  labelServiceTraps,
  labelTemplate
} from '../../translatedLabels';
import { getServiceIdentityBlock } from '../blocks/serviceIdentity';
import { hasServiceTemplate } from '../inheritance';
import ServiceMacros from '../ServiceMacros';

export const serviceResource: ResourceOptions = {
  baseEndpoint: servicesBaseEndpoint,
  idPrefix: 'service-form',
  // The services PATCH also takes `x_to_remove` on its relation lists.
  relationUpdateModes: ['incremental', 'replacement', 'removal']
};

const resource = serviceResource;

// Where the services API keeps what the host API calls its scheduling options
// and most of its extended informations.
const monitoringEngineGroup = 'monitoring_engine';
// And where it keeps the data processing, and the comment with it.
const advancedGroup = 'advanced';

// Legacy `w,u,c,r,f,s,n`, as the services API spells them.
const serviceNotificationOptions: NotificationOptions = [
  [labelWarning, 'warning'],
  [labelUnknown, 'unknown'],
  [labelCritical, 'critical'],
  [labelRecovery, 'recovery'],
  [labelFlapping, 'flapping'],
  [labelDowntimeScheduled, 'downtime_scheduled'],
  [labelNone, 'none']
];

// As the service detail says (`Command::isCentreonMonitoringAgent()`).
const hasCentreonMonitoringAgentCommand = (values: FormValues): boolean =>
  (
    values.checkOptions as {
      command?: { isCentreonMonitoringAgent?: boolean } | null;
    } | null
  )?.command?.isCentreonMonitoringAgent === true;

// A value, unless the row is still what the service inherits (not sent) or a
// stored password left as is (sent as null, the server keeps it).
const isMissingValue = (macro: MacroRow): boolean =>
  !isUnchangedInherited(macro) &&
  !(macro.hasStoredPassword && !macro.isErased) &&
  (macro.value ?? '') === '';

// The blocks of fields the service form edits. The sections it shows them in,
// and their order, are `../layout.ts`'s.
export const blocks = [
  getServiceIdentityBlock({
    hostsEndpoint: serviceFormHostsEndpoint,
    resource
  }),
  // Required without a template, whose command the service runs otherwise:
  // the usual case is a template's command with the service's own arguments.
  getCheckCommandBlock({
    endpoint: serviceFormCommandsEndpoint,
    hasInheritedCommand: hasServiceTemplate,
    isCommandRequired: true,
    resource,
    validateArguments: true
  }),
  // The API requires one on a cloud platform.
  getTemplateBlock({
    endpoint: serviceTemplatesEndpoint,
    isRequired: ({ isCloudPlatform }) => isCloudPlatform,
    label: labelTemplate,
    payloadKey: 'service_template_id',
    resource
  }),
  getMacrosBlock({
    Component: ServiceMacros,
    getSchema: (schema, { t }) =>
      schema.test('values-required', function checkValuesRequired(macros) {
        const index = ((macros ?? []) as Array<MacroRow>).findIndex(
          isMissingValue
        );

        return (
          index === -1 ||
          this.createError({
            message: t(labelRequired),
            path: `${this.path}[${index}].value`
          })
        );
      }),
    prefix: '$_SERVICE',
    reservedNames: ['$_SERVICECRITICALITY_LEVEL$', '$_SERVICECRITICALITY_ID$'],
    resource
  }),
  // Unlike the host groups of a host, optional on a cloud platform too.
  getRelationListBlock({
    decoderNames: ['Service group', 'Service groups'],
    detailKey: 'service_groups',
    endpoint: serviceFormServiceGroupsEndpoint,
    id: 'groups',
    label: labelServiceGroups,
    name: 'service-groups',
    payloadKey: 'service_group_ids',
    resource
  }),
  getSnmpTrapsBlock({
    endpoint: serviceFormTrapsEndpoint,
    label: labelServiceTraps,
    resource
  }),
  // The user's visible categories only: the server keeps the others. A
  // detail without them opens on none, as the previous service form did.
  getRelationListBlock({
    decoderNames: ['Category', 'Categories'],
    endpoint: serviceFormServiceCategoriesEndpoint,
    id: 'categories',
    label: labelServiceCategories,
    name: 'categories',
    payloadKey: 'category_ids',
    resource,
    withOptionalDetailKey: true
  }),
  getSeverityBlock({
    endpoint: serviceFormServiceSeveritiesEndpoint,
    label: labelServiceSeverity,
    resource,
    // As the legacy service form shows a severity.
    withLevel: true
  }),
  getGraphTemplateBlock({
    endpoint: serviceFormGraphTemplatesEndpoint,
    label: labelServiceGraphTemplate,
    resource
  }),
  getNotesAndIconsBlock({
    apiGroup: monitoringEngineGroup,
    mediasEndpoint: serviceFormMediasEndpoint,
    resource
  }),
  getActionUrlAndGeoCoordinatesBlock({
    apiGroup: monitoringEngineGroup,
    resource
  }),
  getCheckPeriodAndIntervalsBlock({
    apiGroup: monitoringEngineGroup,
    resource,
    timePeriodsEndpoint: serviceFormTimePeriodsEndpoint
  }),
  getActiveAndPassiveChecksBlock({
    apiGroup: monitoringEngineGroup,
    resource,
    withVolatile: true
  }),
  getNotificationRecipientsBlock({
    contactGroupsEndpoint: serviceFormContactGroupsEndpoint,
    contactsEndpoint: serviceFormContactsEndpoint,
    resource,
    // A key the detail leaves out keeps its default.
    withOptionalDetailKeys: true,
    withUseOnlyContactsFromHost: true
  }),
  getNotifyOnBlock({
    options: serviceNotificationOptions,
    resource,
    withOptionalDetailKeys: true
  }),
  getNotificationDelaysBlock({
    resource,
    timePeriodsEndpoint: serviceFormTimePeriodsEndpoint
  }),
  getEventHandlerBlock({
    apiGroup: advancedGroup,
    commandsEndpoint: serviceFormCommandsEndpoint,
    resource,
    withArgumentsRules: true
  }),
  getFreshnessBlock({
    apiGroup: advancedGroup,
    isForced: hasCentreonMonitoringAgentCommand,
    resource
  }),
  getAcknowledgmentTimeoutBlock({ apiGroup: advancedGroup, resource }),
  getFlappingBlock({
    apiGroup: advancedGroup,
    maxThreshold: {
      max: 100,
      message: labelMustBeIntegerBetweenZeroAndOneHundred
    },
    resource
  }),
  getObsessRetainAndStalkingBlock({ apiGroup: advancedGroup, resource }),
  getCommentBlock({ apiGroup: advancedGroup, resource })
] as const;

// Each available block, as a section of the data.
export const getAvailableSections = (
  context: PlatformContext
): Array<{ section: (typeof blocks)[number] }> =>
  getAvailableBlocks(blocks, context).map((section) => ({ section }));

// Every input block the available blocks hand over.
export const getBlocks = (context: SectionContext): Blocks =>
  getInputBlocks(blocks, context);

// What the form opens on: the fields every block reads back.
export type ServiceDetail = DetailOfBlocks<typeof blocks>;

export type {
  BlockId,
  Blocks,
  FieldBlock,
  FormValues,
  PlatformContext,
  SectionContext
} from '../../../ResourceForm/models';
