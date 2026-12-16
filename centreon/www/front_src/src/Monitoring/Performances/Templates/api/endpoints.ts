export const graphTemplatesEndpoint = '/configuration/graph_templates';

export const getGraphTemplateEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${graphTemplatesEndpoint}/${id}`;

export const duplicateGraphTemplatesEndpoint = `${graphTemplatesEndpoint}/_duplicate`;
