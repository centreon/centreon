import type { MemberAvailability, ReportType } from '../models';
import { useReportLinks } from './useReportLinks';
import { useReportSearchParams } from './useReportSearchParams';

type ParentType = Exclude<ReportType, 'service'>;

interface ParentReport {
  link: string;
  type: ParentType;
}

interface ReportPath {
  // the report of a member; null when the user may not open it
  getMemberLink: (member: MemberAvailability) => string | null;
  // the report one level up; null at the top
  parent: ParentReport | null;
}

// Where each type of report is reached from, the closest first.
const parentTypes: Record<ReportType, Array<ParentType>> = {
  host: ['hostGroup'],
  hostGroup: [],
  service: ['serviceGroup', 'host', 'hostGroup'],
  serviceGroup: []
};

// The way down from a group to a host then a service, and back up. The URL of
// each report names the group it was reached from: the way back survives a
// reload, a change of period, and sharing the link.
export const useReportPath = (type: ReportType): ReportPath => {
  const { getId, period } = useReportSearchParams();
  const { getLink } = useReportLinks(period);
  const hostGroup = getId('hostGroup');
  const serviceGroup = getId('serviceGroup');

  const getParentLink = (parentType: ParentType): string | null => {
    const id = getId(parentType);

    return id === null
      ? null
      : getLink(parentType, {
          [parentType]: id,
          ...(parentType === 'host' && { hostGroup })
        });
  };

  const [parent = null] = parentTypes[type]
    .map((parentType) => ({
      link: getParentLink(parentType),
      type: parentType
    }))
    .filter((candidate): candidate is ParentReport => candidate.link !== null);

  return {
    getMemberLink: ({ host, id }) =>
      host
        ? getLink('service', {
            host: host.id,
            hostGroup,
            service: id,
            serviceGroup
          })
        : getLink('host', { host: id, hostGroup }),
    parent
  };
};
