/* The browser advances one confirmed server operation at a time. A reload only reads state. */
const form = document.getElementById('deployment');
const completedAt = document.getElementById('completed-at');
if (completedAt) {
    const formatter = new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'long',
        timeStyle: 'short'
    });
    completedAt.textContent = formatter.format(new Date(completedAt.dateTime));
}

async function displayProgress() {
    const list = document.getElementById('upgrade-progress');
    if (!list) return;
    try {
        const response = await fetch('deployment.php?status=1');
        if (!response.ok) return;
        const { progress } = await response.json();
        const labels = JSON.parse(list.dataset.labels);
        const statuses = JSON.parse(list.dataset.statuses);
        const rows = Object.entries(progress).map(([name, status]) => {
            const row = document.createElement('li');
            const title = document.createElement('span');
            const value = document.createElement('b');
            const [version, step] = name.split(' / ');
            title.textContent = version + ' / ' + (labels[step] ?? step);
            value.textContent = statuses[status] ?? status;
            row.append(title, value);
            return row;
        });
        list.replaceChildren(...rows);
    } catch {
        // A failed status read never starts an operation.
    }
}

form.addEventListener('submit', async (event) => {
    const action = event.submitter?.value;
    if (!['start', 'run', 'retry'].includes(action)) {
        return;
    }
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') {
        return;
    }
    const endpoint = form.getAttribute('action');
    const data = new FormData(form);
    data.set('action', action);
    const send = async () => {
        const response = await fetch(endpoint, {
            method: 'POST',
            body: data,
            headers: { Accept: 'application/json' }
        });
        if (!response.ok || !response.headers.get('Content-Type')?.includes('application/json')) {
            throw new Error('Unconfirmed operation');
        }
        return response.json();
    };
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('button').forEach(button => { button.disabled = true; });
    const timer = window.setInterval(displayProgress, 2000);
    try {
        if (action === 'start') {
            const started = await send();
            data.set('revision', started.revision);
            const page = await fetch(endpoint);
            const documentCopy = new DOMParser().parseFromString(await page.text(), 'text/html');
            const main = documentCopy.querySelector('main');
            if (!main?.querySelector('[data-operation]')) {
                throw new Error('Missing execution view');
            }
            document.title = documentCopy.title;
            document.querySelector('main').replaceWith(main);
        }
        data.set('action', action === 'retry' ? 'retry' : 'run');
        document.querySelectorAll('#deployment button').forEach(button => { button.disabled = true; });
        let result;
        do {
            const next = Array.from(document.querySelectorAll('[data-operation]')).find(row => !row.classList.contains('good') && row.dataset.complete !== '1');
            if (next) next.textContent = document.documentElement.dataset.running;
            result = await send();
            data.set('action', 'run');
            data.set('revision', result.revision);
            document.querySelectorAll('[data-operation]').forEach(row => {
                if (result.operations[row.dataset.operation] === 'completed') {
                    row.textContent = document.documentElement.dataset.completed;
                    row.classList.add('good');
                }
            });
        } while (result.step === 'execute');
        window.location.replace(endpoint);
    } catch {
        // Fetching the receipt never resubmits the failed or interrupted POST.
        window.location.replace(endpoint);
    } finally {
        clearInterval(timer);
    }
});
