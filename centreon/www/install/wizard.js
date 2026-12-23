/**
 * Shared by the installation and upgrade wizards.
 *
 * Each step is an HTML fragment loaded into #installationContent. Its root element carries the URLs of the buttons
 * (data-previous, data-refresh, data-next) and its script may set wizard.onNext to validate before moving on.
 */
const wizard = (() => {
  const UNREADABLE = 'The response of the server cannot be read. Check its logs, then reload the page.';
  const STATES = { todo: 'Waiting', running: 'In progress', done: 'Done', warning: 'Done with a warning', failed: 'Failed' };
  const MARKS = { done: 'check', warning: 'warn', failed: 'x' };
  const content = () => document.getElementById('installationContent');
  const byId = (id) => document.getElementById(id);

  /** The server may still be working behind a request that got no answer. */
  const isUnanswered = (status) => [0, 502, 504].includes(status);

  const describe = (status, advice = 'reload the page') => (isUnanswered(status)
    ? `No answer. The server may still be working: wait a little, then ${advice}.`
    : `The server returned an error (${status}). Check its logs, then ${advice}.`);

  /** Hold the buttons back during a request, then give them their state back: Next may already be disabled. */
  const setBusy = (isBusy) => {
    content().querySelectorAll('button').forEach((button) => {
      // A form then the next step make two requests in a row: only the first one sees the real state.
      button.dataset.wasDisabled ??= button.disabled;
      button.disabled = isBusy || button.dataset.wasDisabled === 'true';
      if (! isBusy) {
        delete button.dataset.wasDisabled;
      }
    });
  };

  const alert = (message) => {
    byId('wizard-toast').textContent = message;
    byId('wizard-toast').hidden = ! message;
  };

  /** The page is usable again, with a message. */
  const giveBack = (message) => {
    setBusy(false);
    alert(message);
  };

  const parse = (response) => {
    try {
      return JSON.parse(response);
    } catch (error) {
      // A PHP warning or an HTML error page may replace the response.
      console.error(response);

      return null;
    }
  };

  /** The text of a message that the server formats as HTML. */
  const toText = (html) => new DOMParser().parseFromString(html ?? '', 'text/html').body.textContent.trim();

  const load = (url, message = '') => {
    alert('');
    // A second click would skip a step.
    setBusy(true);
    jQuery.ajax({
      url,
      success: (html) => {
        if (! html.includes('wizard-step')) {
          console.error(html);
          giveBack(UNREADABLE);

          return;
        }
        self.onNext = null;
        jQuery(content()).html(html);
        alert(message);
        drawScenes();
        window.scrollTo(0, 0);
      },
      error: ({ status }) => giveBack(describe(
        status,
        // A reload would run the tasks of the current step again; the first screen has no button yet.
        content().querySelector('button') ? 'select the button again' : undefined
      ))
    });
  };

  const go = (direction, message) => load(content().firstElementChild.dataset[direction], message);

  /**
   * Send the form of the step. The handler gets the response and returns true to go to the next step, or the URL of
   * the step to load; anything else stays on the step.
   */
  const submit = (url, handler) => {
    alert('');
    content().querySelectorAll('.wz-field-error').forEach((error) => { error.textContent = ''; });
    content().querySelectorAll('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
    setBusy(true);
    jQuery.ajax({
      type: 'POST',
      url,
      data: jQuery(content()).find('form').serialize(),
      dataType: 'text',
      success: (response) => {
        const result = parse(response);
        result?.required?.forEach((name) => fieldError(name, 'This field is required'));
        const target = result && handler(result);
        if (target) {
          target === true ? go('next') : load(target);

          return;
        }
        setBusy(false);
        if (! result) {
          alert(UNREADABLE);
        }
        content().querySelector('[aria-invalid]')?.focus();
      },
      error: ({ status }) => giveBack(describe(status))
    });
  };

  const fieldError = (name, message, isHtml = false) => {
    const error = byId(`${name}-error`);
    if (! error || error.textContent) {
      return;
    }
    error[isHtml ? 'innerHTML' : 'textContent'] = message;
    byId(name).setAttribute('aria-invalid', 'true');
  };

  /** Show the errors of the path forms: true when there are none. */
  const checkPaths = (errors) => {
    errors.directory_not_found.forEach((name) => fieldError(name, 'Directory not found'));
    errors.file_not_found.forEach((name) => fieldError(name, 'File not found'));

    return ! (errors.required.length || errors.directory_not_found.length || errors.file_not_found.length);
  };

  /**
   * Last step: close the wizard, with the choice about the statistics if it is asked, then open Centreon.
   *
   * @param {string} url
   * @param {function(?Object): ?string} getError gets null for an empty response, {} for an unreadable one;
   *   returns the message to show, or nothing when the wizard is over
   */
  const finish = (url, getError) => {
    const statistics = byId('send_statistics');
    alert('');
    setBusy(true);
    jQuery.ajax({
      type: 'POST',
      url,
      data: statistics ? { send_statistics: statistics.checked ? 1 : 0 } : {},
      dataType: 'text',
      success: (response) => {
        const error = getError(response.trim() === '' ? null : parse(response) ?? {});
        if (! error) {
          window.location = '../index.html';

          return;
        }
        giveBack(error);
      },
      // The end removes the wizard: without its answer, a new request may find nothing.
      error: ({ status }) => giveBack(isUnanswered(status) || status === 404
        ? 'No answer. The wizard may be closed already: wait a little, then open Centreon.'
        : describe(status))
    });
  };

  /* ---- Task list of the steps that run ---- */

  const task = (key) => [...byId('step_contents').children].find((row) => row.dataset.task === key);

  const countTasks = () => {
    const rows = byId('step_contents').children;
    const done = [...rows].filter((row) => row.matches('.is-done, .is-warning')).length;
    byId('tasks_done').textContent = done;
    byId('tasks_total').textContent = `of ${rows.length}`;
    const scene = content().querySelector('.wz-scene');
    scene.dataset.progress = rows.length ? done / rows.length : 0;
    drawScene(scene);
  };

  const setTask = (key, state, note = '') => {
    const row = task(key);
    row.className = `wz-task is-${state}`;
    row.querySelector('.wz-task-mark').innerHTML = MARKS[state]
      ? `<svg class="wz-icon" aria-hidden="true"><use href="./img/icons.svg#${MARKS[state]}"></use></svg>`
      : '';
    row.querySelector('.wz-hidden').textContent = STATES[state];
    row.querySelector('.wz-task-note').textContent = note;
    row.scrollIntoView({ block: 'nearest' });
    countTasks();
  };

  const addTask = (key, label, before = null) => {
    if (task(key)) {
      return;
    }
    const row = document.createElement('li');
    row.dataset.task = key;
    row.innerHTML = '<span class="wz-task-mark"></span><span><span class="wz-task-label"></span> '
      + '<span class="wz-hidden"></span><span class="wz-task-note"></span></span>';
    row.querySelector('.wz-task-label').textContent = label;
    byId('step_contents').insertBefore(row, before === null ? null : task(before));
    setTask(key, 'todo');
  };

  /** The run is over: with an error to fix, or ready for the next step. */
  const endTasks = (isSuccess) => {
    byId('next').disabled = ! isSuccess;
    ['previous', 'refresh', 'troubleshoot'].forEach((id) => {
      if (byId(id)) {
        byId(id).hidden = isSuccess;
      }
    });
    byId('run_lead').hidden = true;
    byId('run_title').textContent = byId('run_title').dataset[isSuccess ? 'done' : 'failed'];
  };

  const failTask = (key, message) => {
    setTask(key, 'failed', message);
    endTasks(false);
  };

  /** POST for a task: onAnswer gets the parsed response, null if it cannot be read; onError a message and the status. */
  const request = (url, data, onAnswer, onError) => {
    jQuery.ajax({
      type: 'POST',
      url,
      data,
      dataType: 'text',
      success: (response) => onAnswer(parse(response)),
      error: ({ status }) => onError(isUnanswered(status)
        ? 'No answer, the task may still be running: wait, then select Refresh'
        : 'Request failed', status)
    });
  };

  /* ---- Scene: a dot matrix that lights up from left to right with the progress ---- */

  const STOPS = [[0, 181, 92, 247], [0.45, 66, 98, 255], [0.75, 38, 170, 240], [1, 55, 214, 174]];
  // Where the dots are: vertical band and left limit as ratios of the canvas, then grid step and radius in pixels.
  const SCENES = {
    side: { top: 0.44, bottom: 0.9, left: 0, step: 15, radius: 5.2 },
    full: { top: 0.34, bottom: 0.98, left: 0, step: 18, radius: 6.6 },
    banner: { top: -0.1, bottom: 1.1, left: 0.42, step: 18, radius: 6.6 }
  };

  const colorAt = (ratio) => {
    const end = Math.max(1, STOPS.findIndex(([stop]) => ratio <= stop));
    const [from, ...a] = STOPS[end - 1];
    const [to, ...b] = STOPS[end];

    return `rgb(${a.map((channel, index) => Math.round(channel + (b[index] - channel) * ((ratio - from) / (to - from)))).join()})`;
  };

  const drawScene = (canvas) => {
    const { clientWidth: width, clientHeight: height } = canvas;
    const scene = SCENES[canvas.dataset.scene];
    const progress = Number(canvas.dataset.progress);
    const phase = Number(canvas.dataset.phase);
    const scale = window.devicePixelRatio || 1;
    canvas.width = width * scale;
    canvas.height = height * scale;
    const context = canvas.getContext('2d');
    context.scale(scale, scale);
    const top = height * scene.top;
    const bottom = height * scene.bottom;
    const middle = (top + bottom) / 2;
    const half = (bottom - top) / 2;

    for (let x = scene.step / 2; x < width; x += scene.step) {
      const ratio = x / width;
      const isLit = ratio <= progress;
      const crest = middle + half * 0.34 * Math.sin(ratio * 4.2 + phase);
      const trough = middle - half * 0.3 * Math.sin(ratio * 5.3 + phase * 1.3 + 1.1);
      const fade = scene.left ? Math.min(1, Math.max(0, (ratio - scene.left) / 0.15)) : 1;
      context.fillStyle = isLit ? colorAt(ratio) : 'rgb(255 255 255 / 17%)';
      for (let y = top + scene.step / 2; y < bottom; y += scene.step) {
        const density = (Math.exp(-(((y - crest) / (half * (0.2 + 0.26 * ratio))) ** 2))
          + 0.8 * Math.exp(-(((y - trough) / (half * (0.13 + 0.22 * ratio))) ** 2)))
          * (0.62 + 0.38 * Math.sin(x * 0.045 + y * 0.03 + phase * 2));
        const edge = Math.min(1, (y - top) / 60, (bottom - y) / 60) * fade;
        const radius = scene.radius * Math.min(1, Math.max(0, density)) * edge;
        if (radius > 0.55) {
          context.beginPath();
          context.arc(x, y, isLit ? radius : Math.max(0.9, radius * 0.55), 0, 2 * Math.PI);
          context.fill();
        }
      }
    }
  };

  const drawScenes = () => document.querySelectorAll('.wz-scene').forEach(drawScene);
  window.addEventListener('resize', drawScenes);

  // An error is over as soon as its field changes.
  document.addEventListener('input', ({ target }) => {
    const error = byId(`${target.id}-error`);
    if (error) {
      error.textContent = '';
      target.removeAttribute('aria-invalid');
    }
  });

  // The forms have no submit button: Enter means Next.
  document.addEventListener('submit', (event) => {
    event.preventDefault();
    byId('next')?.click();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.target.matches('.wz-field input')) {
      event.preventDefault();
      byId('next')?.click();
    }
  });

  const self = {
    onNext: null,
    load,
    previous: () => go('previous'),
    refresh: (message) => go('refresh', message),
    next: () => (self.onNext ? self.onNext() : go('next')),
    submit,
    finish,
    fieldError,
    checkPaths,
    alert,
    isUnanswered,
    parse,
    toText,
    addTask,
    setTask,
    endTasks,
    failTask,
    request
  };

  return self;
})();
