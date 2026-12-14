import Form from './ServiceTemplates.Form';
import Scheduling from './ServiceTemplates.Form.Scheduling';

// Apart from the listing specs so the two run in parallel. Each section adds
// its own `ServiceTemplates.Form.<Section>.tsx` file here, one line each.
describe('Service templates configuration: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('Form: ', Form);
  describe('Form: ', Scheduling);
});
