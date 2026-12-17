export type ResourceType = 'host' | 'service';

export interface NamedResource {
  id: number;
  name: string;
}

// What a comment or a downtime is set on: a host, or a service of a host. The
// API leaves an unset value out: such a field may be missing or null.
export interface MonitoredResource {
  host: NamedResource;
  resourceType: ResourceType;
  // The name users know the service by, its technical description aside.
  service?: (NamedResource & { description: string }) | null;
}
