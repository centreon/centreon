import Form from './ServiceTemplates.Form';
import FormAdvanced from './ServiceTemplates.Form.Advanced';
import MonitoringProperties from './ServiceTemplates.Form.MonitoringProperties';
import Notifications from './ServiceTemplates.Form.Notifications';
import Relations from './ServiceTemplates.Form.Relations';
import Scheduling from './ServiceTemplates.Form.Scheduling';

// Apart from the listing specs so the two run in parallel. Each section adds
// its own `ServiceTemplates.Form.<Section>.tsx` file here, one line each.
describe('Service templates configuration: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('Form: ', Form);
  describe('Form: ', FormAdvanced);
  describe('Form: Notifications: ', Notifications);
  describe('Form: ', Scheduling);
  describe('Form: ', MonitoringProperties);
  describe('Form: ', Relations);
});
