import Actions from './ServiceTemplates.Actions';
import Columns from './ServiceTemplates.Columns';
import Filters from './ServiceTemplates.Filters';
import Listing from './ServiceTemplates.Listing';
import MassChange from './ServiceTemplates.MassChange';

describe('Service templates: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Columns();
  Filters();
  Actions();
  MassChange();
});
