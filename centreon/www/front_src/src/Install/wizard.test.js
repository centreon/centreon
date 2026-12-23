// The wizard is a plain script, outside the bundle: it is evaluated as the browser does.
const fs = require('node:fs');
const path = require('node:path');

const www = path.join(__dirname, '../../..');
const read = (file) => fs.readFileSync(path.join(www, file), 'utf8');
const wizardScript = read('install/wizard.js');
const readScript = (file) =>
  read(`install/${file}`)
    .match(/\{literal\}([\s\S]*?)\{\/literal\}/)[1]
    .replace(/<\/?script>/g, '');
const upgradeScript = readScript('step_upgrade/templates/step4_run.tpl');
const releaseNotesScript = readScript('step_upgrade/templates/step3.tpl');
const installScript = readScript('steps/templates/step7.tpl');
const extensionsScript = readScript('steps/templates/step8.tpl');

const html = (body) => `
  <main class="wizard-step" data-previous="previous" data-refresh="refresh" data-next="next">
    <canvas class="wz-scene" data-scene="full"></canvas>${body}
  </main>`;

const form = html(`
  <form><div class="wz-field"><input id="login" name="login"><p class="wz-field-error" id="login-error"></p></div></form>
  <button id="previous"></button><button id="next"></button>`);

const run = html(`
  <span id="tasks_done"></span><span id="tasks_total"></span>
  <h1 id="run_title" data-done="Done" data-failed="Paused"></h1><p id="run_lead"></p>
  <div id="troubleshoot" hidden></div><ol id="step_contents"></ol>
  <button id="refresh" hidden></button><button id="next" disabled></button>`);

// The scripts of the repository, in the page.
const execute = (script) => {
  // biome-ignore lint/security/noGlobalEval: jsdom does not run the script elements of this configuration
  window.eval(script);
};

const byId = (id) => document.getElementById(id);

const states = () =>
  Object.fromEntries(
    [...byId('step_contents').children].map(({ dataset, className }) => [
      dataset.task,
      className.replace('wz-task is-', '')
    ])
  );

let requests;
let respond;

const setUp = (content) => {
  document.body.innerHTML = `<div id="installationContent">${content}</div><div id="wizard-toast" hidden></div>`;
  requests = [];
  respond = () => '{}';
  window.jQuery.ajax = ({ url, data, success, error }) => {
    requests.push(
      data?.action ? `${data.action} ${data.id ?? ''}`.trim() : url
    );
    const response = respond(url, data);
    typeof response === 'number'
      ? error({ status: response })
      : success(response);
  };
};

beforeAll(() => {
  window.scrollTo = jest.fn();
  Element.prototype.scrollIntoView = jest.fn();
  HTMLCanvasElement.prototype.getContext = () => ({
    arc: jest.fn(),
    beginPath: jest.fn(),
    fill: jest.fn(),
    scale: jest.fn()
  });
  jest.spyOn(console, 'error').mockImplementation(() => undefined);
  execute(read('include/common/javascript/jquery/jquery.min.js'));
  execute(`${wizardScript}; window.wizard = wizard;`);
});

describe('Wizard form', () => {
  beforeEach(() => setUp(form));

  it('stays on the step and gives the buttons back when the form has an error', () => {
    respond = () => '{"required":["login"]}';

    window.wizard.submit('process', () => false);

    expect(requests).toEqual(['process']);
    expect(byId('login-error').textContent).toBe('This field is required');
    expect(byId('next').disabled).toBe(false);
  });

  it.each([
    ['<b>PHP Warning</b>', 'cannot be read'],
    [500, 'returned an error (500)'],
    [504, 'may still be working']
  ])('tells what happened when the response is %s', (response, message) => {
    respond = () => response;

    window.wizard.submit('process', () => true);

    expect(byId('wizard-toast').textContent).toContain(message);
    expect(byId('next').disabled).toBe(false);
  });

  it('asks for the same step again when it could not be loaded', () => {
    respond = (url) => (url === 'process' ? '{}' : 502);
    window.wizard.submit('process', () => true);

    expect(byId('next').disabled).toBe(false);

    respond = () => form;
    window.wizard.next();

    expect(requests).toEqual(['process', 'next', 'next']);
  });

  it('refuses a page that is not a step', () => {
    respond = () => '';

    window.wizard.next();

    expect(byId('login')).not.toBeNull();
    expect(byId('wizard-toast').hidden).toBe(false);
  });
});

describe('Upgrade run', () => {
  const answers = {
    list: '{"result":0,"modules":["one","two"]}',
    process_step4: '{"result":"0"}'
  };

  const start = (overrides = {}) => {
    setUp(run);
    respond = (url, data) => {
      const name = data?.action ?? url.match(/(\w+)\.php/)[1];
      const key = data?.id ? `${name} ${data.id}` : name;

      return overrides[key] ?? answers[name] ?? '{"result":0}';
    };
    window.wizard.labels = [
      ['upgrade', '%1 to %2'],
      ['migrations', 'Migrations'],
      ['engineContext', 'Engine'],
      ['module', 'Module %1'],
      ['modules', 'Modules'],
      ['cache', 'Cache']
    ];
    window.wizard.versions = ['26.10.0', '26.10.1'];
    execute(upgradeScript);
  };

  it('ends when each task succeeds', () => {
    start();

    expect(Object.values(states())).toEqual(Array(6).fill('done'));
    expect(byId('next').disabled).toBe(false);
    expect(byId('run_title').textContent).toBe('Done');
  });

  it.each([['{"result":0,"warning":true,"msg":"<b>Kept</b>"}'], [500]])(
    'goes on after a module failure (%s)',
    (response) => {
      start({ 'update one': response });

      expect(states()).toMatchObject({
        cache: 'done',
        'module-one': 'warning',
        'module-two': 'done'
      });
      expect(byId('next').disabled).toBe(false);
    }
  );

  it.each([['{"result":1,"busy":true,"msg":"Busy"}'], [0], [504]])(
    'stops when a module update may still run (%s)',
    (response) => {
      start({ 'update one': response });

      expect(requests).not.toContain('update two');
      expect(requests).not.toContain('clearCache');
      expect(byId('next').disabled).toBe(true);
      expect(byId('refresh').hidden).toBe(false);
    }
  );

  it('runs the other tasks but holds Next back when the engine context fails', () => {
    start({ createEngineContextConfiguration: '{"result":1,"msg":"No"}' });

    expect(states()).toMatchObject({ cache: 'done', engineContext: 'failed' });
    expect(byId('next').disabled).toBe(true);
  });

  it('stops at the first script or migration that fails', () => {
    start({ process_step4: '{"result":"1","msg":"Broken"}' });
    expect(states()).toMatchObject({
      migrations: 'todo',
      'upgrade-26.10.1': 'failed'
    });

    start({ process_migrations: '{"result":1,"msg":"Broken"}' });
    expect(states()).toMatchObject({
      engineContext: 'todo',
      migrations: 'failed'
    });
    expect(byId('next').disabled).toBe(true);
  });
});

describe('Release notes', () => {
  it('gives Next back when the countdown ends during a failed request', () => {
    jest.useFakeTimers();
    setUp(
      html(`<button id="previous"></button>
        <button id="next"><span id="countdown"></span></button>`)
    );
    execute(releaseNotesScript);
    expect(byId('next').disabled).toBe(true);
    respond = () => {
      jest.runAllTimers();
      expect(byId('next').disabled).toBe(true);

      return 502;
    };

    window.wizard.previous();

    expect(byId('previous').disabled).toBe(false);
    expect(byId('next').disabled).toBe(false);
    jest.useRealTimers();
  });
});

describe('Installation run', () => {
  const start = (response) => {
    setUp(run);
    respond = (url) => (url.includes('two') ? response : '{"result":0}');
    window.wizard.tasks = [
      ['one', 'One'],
      ['two', 'Two'],
      ['three', 'Three']
    ];
    execute(installScript);
  };

  it('ends when each task succeeds', () => {
    start('{"result":0}');

    expect(states()).toEqual({ one: 'done', three: 'done', two: 'done' });
    expect(byId('next').disabled).toBe(false);
  });

  it.each([['{"result":1,"msg":"Broken"}'], ['not JSON'], [500], [504]])(
    'stops at the first failure (%s)',
    (response) => {
      start(response);

      expect(states()).toEqual({ one: 'done', three: 'todo', two: 'failed' });
      expect(byId('next').disabled).toBe(true);
      expect(byId('refresh').hidden).toBe(false);
    }
  );
});

describe('Extensions', () => {
  const box = (id) => `
    <label><input type="checkbox" id="${id}" value="${id}" data-type="modules" checked><small></small></label>`;
  const extensions = html(`
    <div class="wz-items">${box('one')}${box('two')}</div>
    <button id="next"><span id="next_label" data-next="Next" data-install="Install" data-installing="Installing"></span></button>`);
  const process = './steps/process/process_step8.php';

  const install = (response) => {
    setUp(extensions);
    execute(extensionsScript);
    respond = (url) => (url === process ? response : extensions);
    window.wizard.next();
  };

  it('offers to retry the extension that failed only', () => {
    install('{"modules":{"one":{"install":true},"two":{"install":false}}}');

    expect(byId('one')).toMatchObject({ checked: true, disabled: true });
    expect(byId('two')).toMatchObject({ checked: false, disabled: false });
    expect(byId('two').closest('label').className).toBe('is-failed');

    window.wizard.next();

    expect(requests).toEqual([
      process,
      './steps/step.php?action=nextStep&from=8'
    ]);
  });

  it.each([[500], ['not JSON']])(
    'reads the list again instead of installing twice (%s)',
    (response) => {
      install(response);

      expect(requests).toEqual([process, 'refresh']);
      expect(byId('wizard-toast').hidden).toBe(false);
    }
  );

  it.each([[0], [504]])(
    'sends nothing more while the server may still work (%s)',
    (response) => {
      install(response);

      expect(requests).toEqual([process]);
      expect(byId('next').disabled).toBe(true);
      expect(byId('wizard-toast').textContent).toContain(
        'may still be running'
      );
    }
  );
});

describe('End of the upgrade', () => {
  it.each([
    ['', null],
    ['not JSON', {}],
    ['{"result":"1","msg":"Broken"}', { msg: 'Broken', result: '1' }]
  ])('tells a success from a failure (%s)', (response, expected) => {
    setUp(form);
    respond = () => response;
    const getError = jest.fn(() => 'Kept on the page');

    window.wizard.finish('process', getError);

    expect(getError).toHaveBeenCalledWith(expected);
  });

  it.each([[404], [504]])(
    'opens Centreon rather than the removed wizard after a %s',
    (status) => {
      setUp(form);
      respond = () => status;

      window.wizard.finish('process', () => null);

      expect(byId('wizard-toast').textContent).toContain('open Centreon');
    }
  );
});
